<?php

namespace App\Services\Spmb;

use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\Spmb\GelombangPenerimaan;
use App\Models\Spmb\PendaftaranBuktiPembayaran;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Storage\FileStorageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class SpmbPendaftaranManualService
{
    public function __construct(
        private readonly SpmbReferralService $referralService,
        private readonly FileStorageService $fileStorage,
        private readonly SpmbGelombangResolver $gelombangResolver,
    ) {}

    public function create(array $data, int $adminId, Request $request): array
    {
        $proof = $data['bukti_transfer'] ?? null;
        $referrerId = $data['referrer_user_id'] ?? null;
        $email = $data['email'];
        $kodeDiskon = \Illuminate\Support\Str::upper(trim((string) ($data['kode_diskon'] ?? ''))) ?: null;
        unset($data['kode_diskon']);
        $thirdPartyIds = array_values($data['pihak_ketiga_user_ids'] ?? []);
        unset($data['email'], $data['bukti_transfer'], $data['referrer_user_id'], $data['pihak_ketiga_user_ids']);

        $proofPath = $proof
            ? $this->fileStorage->store($proof, 'spmb/bukti_transfer_manual', null, true)
            : null;

        try {
            return DB::transaction(function () use ($data, $email, $adminId, $request, $referrerId, $thirdPartyIds, $proof, $proofPath, $kodeDiskon) {
                $jalurId = (int) $data['jalur_masuk_id'];
                if (empty($data['gelombang_id'])) {
                    $resolved = $this->gelombangResolver->forJalur($jalurId, false, (int) $data['program_studi_id']);
                    if ($resolved['mode'] !== SpmbGelombangResolver::MODE_OTOMATIS) {
                        throw ValidationException::withMessages([
                            'gelombang_id' => 'Gelombang belum dapat ditentukan otomatis untuk jalur dan program studi ini. Pilih gelombang aktif.',
                        ]);
                    }
                    $data['gelombang_id'] = $resolved['gelombang']->id;
                }

                $gelombang = GelombangPenerimaan::query()->lockForUpdate()->findOrFail($data['gelombang_id']);
                if ($gelombang->status !== 'aktif') {
                    throw ValidationException::withMessages([
                        'gelombang_id' => 'Pendaftaran manual hanya dapat menggunakan gelombang berstatus aktif.',
                    ]);
                }
                $this->gelombangResolver->assertCompatible($gelombang, $jalurId, 'gelombang_id', (int) $data['program_studi_id']);

                $calonRole = Role::where('slug', 'calon_mhs')->first();
                if (! $calonRole) {
                    throw ValidationException::withMessages([
                        'email' => 'Role calon mahasiswa belum tersedia. Jalankan seeder role sebelum membuat akun.',
                    ]);
                }

                $nationality = \App\Models\System\MasterReferensi::query()
                    ->where('tipe', 'kewarganegaraan')
                    ->where('is_active', true)
                    ->findOrFail($data['kewarganegaraan_id']);

                // Password awal akun calon mahasiswa mengikuti konfigurasi SPMB (env SPMB_IMPORT_DEFAULT_PASSWORD),
                // sama dengan akun hasil import; acak hanya bila konfigurasi dikosongkan.
                $temporaryPassword = (string) config('spmb.import.default_password') ?: Str::random(20);
                $user = User::create([
                    'username' => $this->generateUsername($email),
                    'name' => $data['nama_lengkap'],
                    'email' => $email,
                    'password' => Hash::make($temporaryPassword),
                    'phone' => $data['no_hp'],
                    'is_active' => true,
                    'is_verified' => true,
                ]);
                $user->email_verified_at = now();
                $user->save();
                $user->roles()->syncWithoutDetaching([$calonRole->id]);

                $pendaftaran = PendaftaranCalonMhs::create(array_merge($data, [
                    'user_id' => $user->id,
                    'no_pendaftaran' => $this->generateRegistrationNumber(),
                    'kewarganegaraan' => $nationality->nama,
                    'kode_negara_kewarganegaraan' => strtoupper((string) ($data['kode_negara_kewarganegaraan'] ?? '')) ?: null,
                    'status' => PendaftaranCalonMhs::STATUS_SUBMITTED,
                    'status_pembayaran' => PendaftaranCalonMhs::STATUS_PEMBAYARAN_BELUM,
                    'sumber_pendaftaran' => 'manual',
                    'diinput_oleh' => $adminId,
                    'kode_diskon' => $kodeDiskon,
                ]));

                // Input manual tidak menerbitkan tagihan, jadi kode diklaim di sini agar potongannya
                // terbawa ke invoice pendaftaran dan daftar ulang. Kode tidak valid membatalkan semuanya.
                if ($kodeDiskon) {
                    app(SpmbKodeDiskonService::class)->applyToRegistration(
                        $pendaftaran,
                        $kodeDiskon,
                        app(MasterBiayaService::class)->buildDetailTagihan($jalurId, (int) $data['program_studi_id'], true),
                    );
                }

                if ($referrerId) {
                    $referrer = User::query()
                        ->whereKey($referrerId)
                        ->where('is_active', true)
                        ->whereNotNull('referral_code')
                        ->where('referral_code', '!=', '')
                        ->firstOrFail();
                    $this->referralService->attachToPendaftaran($pendaftaran, $referrer->referral_code);
                }

                $thirdPartyUsers = User::query()->whereIn('id', $thirdPartyIds)->get(['id', 'name']);
                foreach ($thirdPartyUsers as $index => $thirdPartyUser) {
                    $pendaftaran->pihakKetiga()->create([
                        'user_id' => $thirdPartyUser->id,
                        'nama' => $thirdPartyUser->name,
                        'urutan' => $index,
                    ]);
                }

                if ($proof && $proofPath) {
                    $originalName = basename(str_replace('\\', '/', $proof->getClientOriginalName()));
                    $originalName = preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName) ?: 'bukti-transfer';

                    $createdProof = $pendaftaran->buktiPembayaranManual()->create([
                        'file_path' => $proofPath,
                        'original_name' => substr($originalName, 0, 255),
                        'nominal' => $data['nominal_bukti_transfer'] ?? null,
                        'status' => PendaftaranBuktiPembayaran::STATUS_MENUNGGU_VERIFIKASI,
                        'diunggah_oleh' => $adminId,
                    ]);
                    // Admin SPMB yang menginput bukti sekaligus menerimanya: dicatat sebagai pembayaran di SIKEU.
                    if (! empty($data['nominal_bukti_transfer'])) {
                        app(SpmbPembayaranManualService::class)->terima($pendaftaran, $createdProof, (float) $data['nominal_bukti_transfer'], $adminId, $request);
                    }
                }

                try {
                    AuditLogService::record(
                        module: 'SPMB',
                        action: 'pendaftaran_manual_dibuat',
                        tableName: $pendaftaran->getTable(),
                        recordId: $pendaftaran->id,
                        newValues: [
                            'no_pendaftaran' => $pendaftaran->no_pendaftaran,
                            'user_id' => $user->id,
                            'sumber_pendaftaran' => 'manual',
                            'status' => $pendaftaran->status,
                            'referrer_user_id' => $referrerId,
                            'jumlah_pihak_ketiga' => count($thirdPartyIds),
                            'bukti_transfer_diunggah' => (bool) $proofPath,
                            'diinput_oleh' => $adminId,
                        ],
                        request: $request,
                    );
                } catch (Throwable $exception) {
                    \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log pendaftaran manual: '.$exception->getMessage());
                }

                $pendaftaran->load([
                    'gelombangPenerimaan.jalurMasuk',
                    'programStudi',
                    'programStudiPilihan2',
                    'user:id,username,name,email',
                    'referrer:id,username,name,referral_code',
                    'pihakKetiga',
                    'buktiPembayaranManual',
                    'kodeDiskonUsage',
                ]);

                return [
                    'pendaftaran' => $pendaftaran,
                    'akun' => [
                        'username' => $user->username,
                        'email' => $user->email,
                        'password_sementara' => $temporaryPassword,
                    ],
                ];
            });
        } catch (Throwable $exception) {
            if ($proofPath) {
                $this->fileStorage->delete($proofPath, null, true);
            }

            throw $exception;
        }
    }

    /** Menambahkan bukti transfer (privat) pada pendaftaran yang sudah ada. */
    public function addProof(PendaftaranCalonMhs $pendaftaran, \Illuminate\Http\UploadedFile $file, int $adminId, Request $request, ?float $nominal = null): PendaftaranBuktiPembayaran
    {
        $path = $this->fileStorage->store($file, 'spmb/bukti_transfer_manual', null, true);
        $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $originalName = preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName) ?: 'bukti-transfer';

        try {
            $proof = DB::transaction(function () use ($pendaftaran, $path, $originalName, $nominal, $adminId, $request): PendaftaranBuktiPembayaran {
                $created = $pendaftaran->buktiPembayaranManual()->create([
                    'file_path' => $path,
                    'original_name' => substr($originalName, 0, 255),
                    'nominal' => $nominal,
                    'status' => PendaftaranBuktiPembayaran::STATUS_MENUNGGU_VERIFIKASI,
                    'diunggah_oleh' => $adminId,
                ]);

                // Diinput admin SPMB: langsung diterima dan dicatat sebagai pembayaran di SIKEU.
                return $nominal !== null
                    ? app(SpmbPembayaranManualService::class)->terima($pendaftaran, $created, $nominal, $adminId, $request)
                    : $created;
            });
        } catch (Throwable $exception) {
            $this->fileStorage->delete($path, null, true);
            throw $exception;
        }

        try {
            AuditLogService::record(
                module: 'SPMB',
                action: 'bukti_transfer_ditambahkan',
                tableName: $proof->getTable(),
                recordId: $proof->id,
                newValues: ['pendaftaran_id' => $pendaftaran->id, 'file_name' => $proof->original_name, 'nominal' => $nominal],
                request: $request,
            );
        } catch (Throwable $exception) {
            \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log bukti transfer: '.$exception->getMessage());
        }

        return $proof;
    }

    public function createThirdPartyAccount(array $data, int $adminId, Request $request): array
    {
        $roleSlug = SystemSetting::get('third_party_registration_role');
        $role = $roleSlug ? Role::query()->where('slug', $roleSlug)->where('is_active', true)->first() : null;

        if (! $role) {
            throw ValidationException::withMessages([
                'role' => 'Role pihak ketiga belum ditentukan atau tidak aktif di Pengaturan Sistem.',
            ]);
        }

        return DB::transaction(function () use ($data, $adminId, $request, $role) {
            $temporaryPassword = Str::random(20);
            $user = User::create([
                'username' => $this->generateUsername($data['email'], 'pt'),
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($temporaryPassword),
                'phone' => $data['phone'] ?? null,
                'is_active' => true,
                'is_verified' => true,
            ]);
            $user->email_verified_at = now();
            $user->save();
            $user->roles()->syncWithoutDetaching([$role->id]);

            try {
                AuditLogService::record(
                    module: 'SPMB',
                    action: 'akun_pihak_ketiga_dibuat',
                    tableName: $user->getTable(),
                    recordId: $user->id,
                    newValues: ['role_id' => $role->id, 'email' => $user->email],
                    request: $request,
                );
            } catch (Throwable $exception) {
                \Illuminate\Support\Facades\Log::warning('Gagal mencatat audit log akun pihak ketiga: '.$exception->getMessage());
            }

            return [
                'id' => $user->id,
                'name' => $user->name,
                'username' => $user->username,
                'email' => $user->email,
                'password_sementara' => $temporaryPassword,
                'role' => $role->name,
            ];
        });
    }

    /**
     * Username mengikuti email yang diinput: bagian sebelum `@`, dibersihkan agar lolos aturan profil
     * (huruf, angka, titik, garis bawah, strip). Email utuh tidak dipakai karena `@` ditolak form ubah profil.
     * Bila sudah dipakai akun lain, ditambah akhiran angka (azis, azis2, azis3, ...).
     * `$prefix` hanya untuk jenis akun khusus (mis. `pt` pihak ketiga).
     */
    public function generateUsername(string $email, string $prefix = ''): string
    {
        $base = Str::slug(Str::before($email, '@'), '_');
        $base = substr($base !== '' ? $base : 'account', 0, 40);
        $base = $prefix !== '' ? $prefix.'_'.$base : $base;

        $username = $base;
        for ($urut = 2; User::withTrashed()->where('username', $username)->exists(); $urut++) {
            $username = $base.$urut;
        }

        return $username;
    }

    private function generateRegistrationNumber(): string
    {
        do {
            $number = 'REG-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (PendaftaranCalonMhs::withTrashed()->where('no_pendaftaran', $number)->exists());

        return $number;
    }
}
