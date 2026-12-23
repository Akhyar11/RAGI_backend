<?php

namespace App\Services\Spmb;

use App\Models\Spmb\GelombangPenerimaan;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\Spmb\HasilSeleksi;
use App\Models\Spmb\SpmbKuotaProdi;
use App\Models\Spmb\BerkasRequirement;
use App\Models\Spmb\DokumenPendaftaran;
use App\Models\Sikeu\TagihanMahasiswa;
use Illuminate\Support\Facades\DB;
use App\Events\Spmb\MahasiswaDiterima;
use Illuminate\Validation\ValidationException;

use App\Models\Siakad\TahunAkademik;
use App\Models\Spmb\TemplateSuratSpmb;
use App\Models\Arsip\RequestNomorSurat;
use App\Services\Arsip\RequestNomorSuratService;
use App\Services\Arsip\KopSuratService;
use App\Services\Storage\FileStorageService;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\Log;
use Dompdf\Dompdf;
use Dompdf\Options;

class SpmbPendaftaranService
{
    public function __construct(
        private SpmbReferralService $referralService,
        private RequestNomorSuratService $requestNomorService,
        private KopSuratService $kopSuratService,
        private FileStorageService $fileStorage,
        private SpmbSkVerifikasiService $skVerifikasi,
    ) {}

    /**
     * Submit pendaftaran dari draft ke submitted
     */
    public function submitPendaftaran(PendaftaranCalonMhs $pendaftaran): void
    {
        if ($pendaftaran->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => 'Pendaftaran tidak dalam status draft.'
            ]);
        }

        $this->validateBerkasWajib($pendaftaran);
        $this->validateIdentitasPendaftar($pendaftaran);

        $pendaftaran->update(['status' => 'submitted']);
    }

    /**
     * Admin mengubah data pendaftar. Hanya field yang dikirim yang diubah;
     * perubahan dicatat di audit log. Pendaftar yang sudah dikonversi dikunci.
     */
    public function updateByAdmin(PendaftaranCalonMhs $pendaftaran, array $data, ?\Illuminate\Http\Request $request = null): PendaftaranCalonMhs
    {
        if ($pendaftaran->status === PendaftaranCalonMhs::STATUS_MAHASISWA_BARU) {
            throw ValidationException::withMessages([
                'status' => 'Data pendaftar yang sudah dikonversi menjadi mahasiswa tidak dapat diubah.',
            ]);
        }

        $hasEmail = array_key_exists('email', $data);
        $email = $data['email'] ?? null;
        $hasReferrer = array_key_exists('referrer_user_id', $data);
        $referrerId = $data['referrer_user_id'] ?? null;
        $hasThirdParty = array_key_exists('pihak_ketiga_user_ids', $data);
        $thirdPartyIds = array_values($data['pihak_ketiga_user_ids'] ?? []);
        $hasKodeDiskon = array_key_exists('kode_diskon', $data);
        $kodeDiskon = strtoupper(trim((string) ($data['kode_diskon'] ?? '')));
        unset($data['email'], $data['referrer_user_id'], $data['pihak_ketiga_user_ids'], $data['kode_diskon']);

        if (! empty($data['kewarganegaraan_id'])) {
            $data['kewarganegaraan'] = \App\Models\System\MasterReferensi::query()
                ->whereKey($data['kewarganegaraan_id'])->value('nama');
        }
        if (isset($data['kode_negara_kewarganegaraan'])) {
            $data['kode_negara_kewarganegaraan'] = strtoupper($data['kode_negara_kewarganegaraan']);
        }

        // Snapshot nilai lama SEBELUM perubahan (model, akun, dan relasi).
        $oldValues = $pendaftaran->getOriginal();
        $oldExtra = [
            'email' => $pendaftaran->user?->email,
            'referrer_user_id' => $pendaftaran->referrer_user_id,
            'kode_diskon' => $pendaftaran->kode_diskon,
            'pihak_ketiga_user_ids' => $pendaftaran->pihakKetiga()->pluck('user_id')->map(fn ($v) => (int) $v)->all(),
        ];

        $audit = DB::transaction(function () use ($pendaftaran, $data, $kodeDiskon, $hasEmail, $email, $hasReferrer, $referrerId, $hasThirdParty, $thirdPartyIds, $oldValues, $oldExtra, $request, $hasKodeDiskon) {
            $pendaftaran->fill($data);
            app(SpmbGelombangResolver::class)->assertCompatible(
                $pendaftaran->gelombang_id ? GelombangPenerimaan::query()->find($pendaftaran->gelombang_id) : null,
                $pendaftaran->jalur_masuk_id ? (int) $pendaftaran->jalur_masuk_id : null,
                'gelombang_id',
                $pendaftaran->program_studi_id ? (int) $pendaftaran->program_studi_id : null,
            );
            $pendaftaran->save();
            $new = $pendaftaran->getChanges();
            unset($new['updated_at']);
            $old = array_intersect_key($oldValues, $new);

            $user = $pendaftaran->user;
            if ($user) {
                $userChanges = [];
                if ($hasEmail && $email !== $user->email) {
                    $userChanges['email'] = $email;
                }
                if (isset($data['nama_lengkap']) && $data['nama_lengkap'] !== $user->name) {
                    $userChanges['name'] = $data['nama_lengkap'];
                }
                if (array_key_exists('no_hp', $data) && $data['no_hp'] !== $user->phone) {
                    $userChanges['phone'] = $data['no_hp'];
                }
                if ($userChanges !== []) {
                    $user->forceFill($userChanges)->save();
                    if (isset($userChanges['email'])) {
                        $new['email'] = $email;
                        $old['email'] = $oldExtra['email'];
                    }
                }
            }

            $relationChanges = [];
            if ($hasReferrer) {
                $this->syncReferrer($pendaftaran, $referrerId, $relationChanges, (bool) $request?->user()?->hasPermission('spmb.manage'));
            }
            if ($hasThirdParty) {
                $this->syncThirdParties($pendaftaran, $thirdPartyIds, $relationChanges);
            }
            if ($hasKodeDiskon) {
                $this->klaimKodeDiskon($pendaftaran, $kodeDiskon, $relationChanges);
            }
            foreach ($relationChanges as $key => $value) {
                $new[$key] = $value;
                $old[$key] = $oldExtra[$key];
            }

            return ['new' => $new, 'old' => $old];
        });

        if ($audit['new'] !== []) {
            try {
                AuditLogService::record(
                    module: 'SPMB',
                    action: 'pendaftaran_diedit',
                    tableName: $pendaftaran->getTable(),
                    recordId: $pendaftaran->id,
                    oldValues: $audit['old'],
                    newValues: $audit['new'],
                    request: $request,
                );
            } catch (\Throwable $exception) {
                Log::warning('Gagal mencatat audit log edit pendaftaran: '.$exception->getMessage());
            }
        }

        return $pendaftaran->fresh([
            'gelombangPenerimaan.jalurMasuk', 'jalurMasuk', 'programStudi', 'programStudiPilihan2',
            'user:id,username,name,email', 'referrer:id,username,name,referral_code', 'pihakKetiga',
        ]);
    }

    private function syncReferrer(PendaftaranCalonMhs $pendaftaran, ?int $referrerId, array &$changes, bool $olehAdmin): void
    {
        if ((int) $pendaftaran->referrer_user_id === (int) $referrerId) {
            return;
        }

        if (! $referrerId) {
            throw ValidationException::withMessages([
                'referrer_user_id' => 'Kode referral sudah diisi dan tidak dapat dihapus.',
            ]);
        }

        $referrer = \App\Models\User::query()->findOrFail($referrerId);
        $this->referralService->attachToPendaftaran($pendaftaran, $referrer->referral_code, $olehAdmin);
        $changes['referrer_user_id'] = $referrerId;
    }

    private function syncThirdParties(PendaftaranCalonMhs $pendaftaran, array $userIds, array &$changes): void
    {
        $current = $pendaftaran->pihakKetiga()->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        $new = array_map('intval', $userIds);
        if ($current === $new) {
            return;
        }

        $pendaftaran->pihakKetiga()->delete();
        $users = \App\Models\User::query()->whereIn('id', $new)->get(['id', 'name'])->keyBy('id');
        foreach ($new as $index => $userId) {
            if ($user = $users->get($userId)) {
                $pendaftaran->pihakKetiga()->create(['user_id' => $user->id, 'nama' => $user->name, 'urutan' => $index]);
            }
        }
        $changes['pihak_ketiga_user_ids'] = $new;
    }

    private function validateIdentitasPendaftar(PendaftaranCalonMhs $pendaftaran): void
    {
        if (! $pendaftaran->tanggal_lahir || $pendaftaran->tanggal_lahir->isFuture() || $pendaftaran->tanggal_lahir->isToday()) {
            throw ValidationException::withMessages([
                'tanggal_lahir' => 'Tanggal lahir wajib diisi dan harus sebelum hari ini.',
            ]);
        }
        if (mb_strlen(trim((string) $pendaftaran->tempat_lahir)) < 2) {
            throw ValidationException::withMessages([
                'tempat_lahir' => 'Tempat lahir wajib diisi minimal 2 karakter.',
            ]);
        }
        if (! in_array($pendaftaran->status_sipil, ['menikah', 'belum_menikah'], true)) {
            throw ValidationException::withMessages([
                'status_sipil' => 'Status sipil wajib dipilih.',
            ]);
        }

        $reference = $pendaftaran->kewarganegaraan_id
            ? \App\Models\System\MasterReferensi::query()
                ->where('tipe', 'kewarganegaraan')
                ->where('is_active', true)
                ->find($pendaftaran->kewarganegaraan_id)
            : null;
        $nationalityCode = $reference?->kode ?? $pendaftaran->kewarganegaraan ?? 'WNI';

        app(SpmbApplicantIdentityValidator::class)->validate($pendaftaran->toArray(), (string) $nationalityCode);
    }

    /**
     * Pastikan seluruh berkas wajib (sesuai spmb_berkas_requirement untuk jalur
     * masuk calon) sudah diunggah sebelum pendaftaran disubmit.
     */
    private function validateBerkasWajib(PendaftaranCalonMhs $pendaftaran): void
    {
        $jalurMasukId = $pendaftaran->resolveJalurMasukId();

        if (! $jalurMasukId) {
            return;
        }

        $wajib = BerkasRequirement::where('jalur_masuk_id', $jalurMasukId)
            ->where('is_active', true)
            ->where('wajib', true)
            ->get();

        if ($wajib->isEmpty()) {
            return;
        }

        $uploadedJenis = DokumenPendaftaran::where('pendaftaran_id', $pendaftaran->id)
            ->whereNotNull('file_path')
            ->pluck('jenis_dokumen')
            ->filter()
            ->unique()
            ->all();

        $missing = $wajib
            ->filter(fn ($req) => ! in_array($req->jenis_dokumen, $uploadedJenis, true))
            ->pluck('label')
            ->all();

        if (! empty($missing)) {
            throw ValidationException::withMessages([
                'berkas' => 'Berkas wajib belum lengkap: ' . implode(', ', $missing) . '. Silakan unggah terlebih dahulu.',
            ]);
        }
    }

    /**
     * Verifikasi administrasi oleh Admin
     */
    public function verifikasiAdministrasi(PendaftaranCalonMhs $pendaftaran, bool $isLulus, ?string $catatan, int $adminId): void
    {
        if ($pendaftaran->status !== 'submitted') {
            throw ValidationException::withMessages([
                'status' => 'Pendaftaran belum disubmit oleh calon mahasiswa.'
            ]);
        }

        $pendaftaran->update([
            'status' => $isLulus ? 'lulus_administrasi' : 'gagal_administrasi',
            'catatan_verifikasi' => $catatan,
            'diverifikasi_oleh' => $adminId,
            'diverifikasi_at' => now(),
        ]);

        // Sinkronkan status referral: qualified bila lolos, dibatalkan bila gagal.
        if ($isLulus) {
            $this->referralService->qualify($pendaftaran);
        } else {
            $this->referralService->cancel($pendaftaran);
        }
    }

    /**
     * Menetapkan hasil seleksi kelulusan
     */
    public function tetapkanKelulusan(PendaftaranCalonMhs $pendaftaran, array $dataSeleksi): HasilSeleksi
    {
        return DB::transaction(function () use ($pendaftaran, $dataSeleksi): HasilSeleksi {
            // Lock the parent as well: a first result does not yet have a row to lock.
            PendaftaranCalonMhs::query()->whereKey($pendaftaran->id)->lockForUpdate()->firstOrFail();
            $previous = HasilSeleksi::query()->where('pendaftaran_id', $pendaftaran->id)->lockForUpdate()->first();
            $oldProdi = $previous?->status === HasilSeleksi::STATUS_LULUS
                ? $previous->program_studi_diterima_id : null;
            $newProdi = $dataSeleksi['status'] === HasilSeleksi::STATUS_LULUS
                ? ($dataSeleksi['program_studi_diterima_id'] ?? null) : null;

            if ($oldProdi != $newProdi) {
                $tahunId = TahunAkademik::query()->where('is_active', true)->orderByDesc('kode')->value('id');
                $quotas = SpmbKuotaProdi::query()
                    ->where('tahun_akademik_id', $tahunId)
                    ->whereIn('program_studi_id', array_filter([$oldProdi, $newProdi]))
                    ->orderBy('program_studi_id')->lockForUpdate()->get()->keyBy('program_studi_id');
                $target = $newProdi ? $quotas->get($newProdi) : null;
                if ($target && $target->kuota_terisi >= $target->kuota_total) {
                    throw ValidationException::withMessages([
                        'status' => 'Kuota untuk Program Studi ini sudah penuh ('.$target->kuota_total.').',
                    ]);
                }
                $origin = $oldProdi ? $quotas->get($oldProdi) : null;
                if ($origin && $origin->kuota_terisi > 0) {
                    $origin->decrement('kuota_terisi');
                }
                $target?->increment('kuota_terisi');
            }

            return HasilSeleksi::updateOrCreate(
                ['pendaftaran_id' => $pendaftaran->id],
                [
                    'program_studi_diterima_id' => $dataSeleksi['program_studi_diterima_id'] ?? null,
                    'nilai_total' => $dataSeleksi['nilai_total'] ?? $previous?->nilai_total ?? 0,
                    'peringkat' => $dataSeleksi['peringkat'] ?? $previous?->peringkat,
                    'status' => $dataSeleksi['status'],
                    'status_daftar_ulang' => $previous?->status_daftar_ulang ?? HasilSeleksi::STATUS_DAFTAR_ULANG_BELUM,
                    'catatan' => $dataSeleksi['catatan'] ?? $previous?->catatan,
                    'diumumkan_at' => array_key_exists('diumumkan_at', $dataSeleksi)
                        ? $dataSeleksi['diumumkan_at'] : ($previous?->diumumkan_at ?? now()),
                ]
            );
        });
    }

    /**
     * Simpan biodata pendaftaran (draft) beserta kode referral.
     */
    public function saveBiodata(\App\Models\User $user, array $validated): PendaftaranCalonMhs
    {
        return DB::transaction(function () use ($user, $validated) {
            // Kode referral ditangani service (validasi exists + anti self-referral),
            // jangan ikut di-mass-assign agar tidak menyimpan kode tak valid.
            $referralCode = $validated['used_referral_code'] ?? null;
            unset($validated['used_referral_code']);

            $existing = PendaftaranCalonMhs::where('user_id', $user->id)->first();
            $noPendaftaran = ($existing && ! empty($existing->no_pendaftaran))
                ? $existing->no_pendaftaran
                : ('REG-'.date('Ymd').'-'.rand(1000, 9999));

            // Lock the wave after billing or final submission. Auth-created empty
            // drafts may still select a currently open wave in the registration form.
            $hasRegistrationBill = $existing && TagihanMahasiswa::where('calon_mahasiswa_id', $existing->id)
                ->where('source_system', 'SPMB')
                ->where(function ($q) {
                    $q->where('tipe_referensi', 'spmb_pendaftaran')->orWhereNull('tipe_referensi');
                })
                ->exists();
            $locked = $existing && ! empty($existing->gelombang_id) && ($hasRegistrationBill || $existing->status !== 'draft');
            if ($locked) {
                $validated['gelombang_id'] = $existing->gelombang_id;
                $validated['jalur_masuk_id'] = $existing->jalur_masuk_id;
            } else {
                $resolver = app(SpmbGelombangResolver::class);
                // Jalur dipilih lebih dulu; gelombang otomatis bila hanya ada satu yang cocok.
                if (! empty($validated['jalur_masuk_id']) && empty($validated['gelombang_id'])) {
                    $resolved = $resolver->forJalur(
                        (int) $validated['jalur_masuk_id'],
                        true,
                        ! empty($validated['program_studi_id']) ? (int) $validated['program_studi_id'] : null,
                    );
                    if ($resolved['mode'] === SpmbGelombangResolver::MODE_OTOMATIS) {
                        $validated['gelombang_id'] = $resolved['gelombang']->id;
                    }
                }
                // Gelombang yang hanya dipetakan ke satu jalur menentukan jalur bila jalur belum dikirim.
                if (! empty($validated['gelombang_id']) && empty($validated['jalur_masuk_id'])) {
                    $validated['jalur_masuk_id'] = GelombangPenerimaan::query()
                        ->find($validated['gelombang_id'])?->singleJalurId();
                }
            }

            // Prodi pilihan 1 harus diizinkan gelombang, termasuk saat gelombang sudah terkunci.
            if (! empty($validated['program_studi_id'])) {
                $gelombangId = $validated['gelombang_id'] ?? $existing?->gelombang_id;
                app(SpmbGelombangResolver::class)->assertCompatible(
                    $gelombangId ? GelombangPenerimaan::query()->find($gelombangId) : null,
                    null,
                    'program_studi_id',
                    (int) $validated['program_studi_id'],
                );
            }

            // Sanitasi input: jika nik kosong string, jadikan null agar tidak memicu duplikat unique key
            if (array_key_exists('nik', $validated)) {
                if (empty(trim((string) $validated['nik']))) {
                    $nationality = isset($validated['kewarganegaraan_id'])
                        ? \App\Models\System\MasterReferensi::query()->find($validated['kewarganegaraan_id'])
                        : null;
                    $validated['nik'] = strtoupper((string) $nationality?->kode) === 'WNA'
                        ? null
                        : ($existing ? $existing->nik : null);
                }
            }

            // Pastikan nama_lengkap memiliki nilai representatif meskipun pada Step 1 awal
            $namaLengkap = ! empty($validated['nama_lengkap'])
                ? $validated['nama_lengkap']
                : ($existing->nama_lengkap ?? $user->name ?? $user->username ?? 'Calon Mahasiswa');

            $pendaftaran = PendaftaranCalonMhs::updateOrCreate(
                ['user_id' => $user->id],
                array_merge($validated, [
                    'nama_lengkap' => $namaLengkap,
                    'no_pendaftaran' => $noPendaftaran,
                    'kewarganegaraan' => \App\Models\System\MasterReferensi::query()
                        ->where('tipe', 'kewarganegaraan')
                        ->find($validated['kewarganegaraan_id'] ?? null)?->nama
                        ?? $existing->kewarganegaraan
                        ?? 'WNI',
                    'status' => $existing ? $existing->status : 'draft',
                    'status_pembayaran' => $existing ? $existing->status_pembayaran : 'belum_bayar',
                ])
            );

            // Terapkan / perbarui kode referral bila dikirim dari wizard.
            if ($referralCode !== null && trim($referralCode) !== '') {
                $this->referralService->attachToPendaftaran($pendaftaran, $referralCode);
                $pendaftaran->refresh();
            }

            return $pendaftaran;
        });
    }

    /**
     * Admin dapat mengisi, mengganti, atau mengosongkan kode diskon selama tagihan pendaftaran belum terbit.
     * Setelah tagihan terbit dengan potongan, kode dikunci karena nominal tagihan/VA sudah memuat potongan.
     * Kode sisa yang tidak punya penggunaan (mis. kode master sudah diubah/dihapus) selalu boleh dikosongkan.
     *
     * @param  string  $kode  kosong = hapus kode
     * @param  array<string, mixed>  $relationChanges
     */
    private function klaimKodeDiskon(PendaftaranCalonMhs $pendaftaran, string $kode, array &$relationChanges): void
    {
        $existing = strtoupper(trim((string) $pendaftaran->kode_diskon));
        $hasUsage = $pendaftaran->kodeDiskonUsage()->exists();
        if ($existing === $kode) {
            return;
        }

        $service = app(SpmbKodeDiskonService::class);
        if ($hasUsage) {
            $service->releaseFromRegistration($pendaftaran);
        }

        if ($kode === '') {
            $pendaftaran->update(['kode_diskon' => null]);
            $relationChanges['kode_diskon'] = null;

            return;
        }

        $jalurId = $pendaftaran->resolveJalurMasukId();
        if (! $jalurId || ! $pendaftaran->program_studi_id) {
            throw ValidationException::withMessages(['kode_diskon' => 'Lengkapi jalur dan program studi pilihan 1 sebelum mengisi kode diskon.']);
        }

        $details = app(MasterBiayaService::class)->buildDetailTagihan($jalurId, (int) $pendaftaran->program_studi_id, true);
        $service->applyToRegistration($pendaftaran, $kode, $details);
        $pendaftaran->update(['kode_diskon' => $kode]);
        $relationChanges['kode_diskon'] = $kode;
    }

    /**
     * Perbarui status pendaftaran sekaligus sinkronkan status referral.
     */
    public function updateStatusWithReferral(PendaftaranCalonMhs $pendaftaran, array $validated, int $adminId): PendaftaranCalonMhs
    {
        return DB::transaction(function () use ($pendaftaran, $validated, $adminId) {
            $pendaftaran->status = $validated['status'];
            if (isset($validated['catatan_verifikasi'])) {
                $pendaftaran->catatan_verifikasi = $validated['catatan_verifikasi'];
            }
            $pendaftaran->diverifikasi_oleh = $adminId;
            $pendaftaran->diverifikasi_at = now();
            $pendaftaran->save();

            // Sinkronkan status referral mengikuti keputusan verifikasi.
            if ($validated['status'] === PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI) {
                $this->referralService->qualify($pendaftaran);
            } elseif ($validated['status'] === PendaftaranCalonMhs::STATUS_GAGAL_ADMINISTRASI) {
                $this->referralService->cancel($pendaftaran);
            }

            return $pendaftaran->refresh();
        });
    }

    /**
     * Ringkasan pembayaran daftar ulang calon mahasiswa.
     *
     * Tagihan daftar ulang diterbitkan & dibayar di modul SIKEU
     * (sikeu_tagihan_mahasiswa, tipe_referensi spmb_daftar_ulang).
     * Method ini hanya membaca status terkini untuk kebutuhan detail admin SPMB.
     */
    public function daftarUlangSummary(PendaftaranCalonMhs $pendaftaran): array
    {
        $tagihan = TagihanMahasiswa::with(['virtualAccount', 'pembayarans'])
            ->where('calon_mahasiswa_id', $pendaftaran->id)
            ->where('source_system', 'SPMB')
            ->where('tipe_referensi', TagihanMahasiswa::TIPE_SPMB_DAFTAR_ULANG)
            ->latest('id')
            ->first();

        $statusDaftarUlang = $pendaftaran->hasilSeleksi?->status_daftar_ulang;

        if (! $tagihan) {
            return [
                'has_tagihan' => false,
                'status_daftar_ulang' => $statusDaftarUlang,
                'tagihan' => null,
            ];
        }

        $totalBersih = (float) $tagihan->total_tagihan
            + (float) $tagihan->total_denda
            - (float) $tagihan->total_potongan;
        $sudahDibayar = (float) $tagihan->total_bayar;
        $sisaKurang = max(0, $totalBersih - $sudahDibayar);
        $persenTerbayar = $totalBersih > 0
            ? min(100, round(($sudahDibayar / $totalBersih) * 100, 2))
            : 0;

        $virtualAccount = $tagihan->virtualAccount;

        return [
            'has_tagihan' => true,
            'status_daftar_ulang' => $statusDaftarUlang,
            'tagihan' => [
                'id' => $tagihan->id,
                'nomor_tagihan' => $tagihan->nomor_tagihan,
                'status' => $tagihan->status,
                'due_date' => $tagihan->jatuh_tempo?->toDateString(),
                'total_tagihan' => (float) $tagihan->total_tagihan,
                'total_potongan' => (float) $tagihan->total_potongan,
                'total_denda' => (float) $tagihan->total_denda,
                'total_bersih' => $totalBersih,
                'sudah_dibayar' => $sudahDibayar,
                'sisa_kurang' => $sisaKurang,
                'persen_terbayar' => $persenTerbayar,
                'virtual_account' => $virtualAccount ? [
                    'va_number' => $virtualAccount->va_number,
                    'bank_kode' => $virtualAccount->bank_kode,
                    'bank_nama' => $virtualAccount->bank_nama,
                    'nominal' => (float) $virtualAccount->nominal,
                    'status' => $virtualAccount->status,
                    'expired_at' => $virtualAccount->expired_at,
                ] : null,
                'riwayat_pembayaran' => $tagihan->pembayarans
                    ->sortByDesc('waktu_bayar')
                    ->values()
                    ->map(fn ($bayar) => [
                        'id' => $bayar->id,
                        'kode_transaksi' => $bayar->kode_transaksi,
                        'jumlah_bayar' => (float) $bayar->jumlah_bayar,
                        'channel_bayar' => $bayar->channel_bayar,
                        'status' => $bayar->status,
                        'paid_at' => $bayar->waktu_bayar,
                    ])->all(),
            ],
        ];
    }

    /**
     * Cari template surat aktif yang paling spesifik untuk pendaftaran
     */
    public function resolveTemplateSurat(?int $jalurMasukId = null, ?int $gelombangId = null, string $jenisSurat = 'sk_lulus'): ?TemplateSuratSpmb
    {
        // 1. Template spesifik Jalur + Gelombang
        if ($jalurMasukId && $gelombangId) {
            $t = TemplateSuratSpmb::query()
                ->where('jenis_surat', $jenisSurat)
                ->where('is_active', true)
                ->where('jalur_masuk_id', $jalurMasukId)
                ->where('gelombang_id', $gelombangId)
                ->first();
            if ($t) {
                return $t;
            }
        }

        // 2. Template spesifik Jalur
        if ($jalurMasukId) {
            $t = TemplateSuratSpmb::query()
                ->where('jenis_surat', $jenisSurat)
                ->where('is_active', true)
                ->where('jalur_masuk_id', $jalurMasukId)
                ->whereNull('gelombang_id')
                ->first();
            if ($t) {
                return $t;
            }
        }

        // 3. Template spesifik Gelombang
        if ($gelombangId) {
            $t = TemplateSuratSpmb::query()
                ->where('jenis_surat', $jenisSurat)
                ->where('is_active', true)
                ->whereNull('jalur_masuk_id')
                ->where('gelombang_id', $gelombangId)
                ->first();
            if ($t) {
                return $t;
            }
        }

        // 4. Template default (tanpa batasan jalur & gelombang)
        $t = TemplateSuratSpmb::query()
            ->where('jenis_surat', $jenisSurat)
            ->where('is_active', true)
            ->whereNull('jalur_masuk_id')
            ->whereNull('gelombang_id')
            ->first();
        if ($t) {
            return $t;
        }

        // 5. Fallback ke sembarang template aktif jenis ini
        return TemplateSuratSpmb::query()
            ->where('jenis_surat', $jenisSurat)
            ->where('is_active', true)
            ->first();
    }

    /**
     * Konversi angka bulan ke format romawi
     */
    private function getRomawiBulan(int $month): string
    {
        $map = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
            7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'
        ];
        return $map[$month] ?? 'I';
    }

    /**
     * Ganti token/placeholder pada teks
     */
    public function replacePlaceholders(?string $text, array $variables): string
    {
        if (empty($text)) {
            return '';
        }

        $search = [];
        $replace = [];
        foreach ($variables as $key => $val) {
            $search[] = '{' . $key . '}';
            $replace[] = (string) $val;
        }

        return str_replace($search, $replace, $text);
    }

    /**
     * Tahun akademik penerimaan untuk surat SPMB, format `YYYY/YYYY` tanpa Ganjil/Genap.
     * Mahasiswa baru diterima untuk tahun akademik berikutnya, sehingga nilainya = tahun akademik aktif di SIAKAD + 1
     * (aktif 2026/2027 → 2027/2028) dan otomatis maju mengikuti perubahan tahun akademik aktif.
     * Tanpa tahun akademik aktif, dasar dihitung dari tanggal hari ini (tahun akademik mulai Juli).
     */
    public function tahunAkademikPenerimaan(): string
    {
        $aktif = TahunAkademik::query()->where('is_active', true)->orderByDesc('tahun_mulai')->orderByDesc('kode')->first();

        $mulai = $aktif?->tahun_mulai ? (int) $aktif->tahun_mulai : null;
        if (! $mulai && $aktif && preg_match('/(\d{4})\s*\/\s*(\d{4})/', (string) $aktif->nama, $cocok)) {
            $mulai = (int) $cocok[1];
        }
        if (! $mulai) {
            $mulai = now()->month >= 7 ? now()->year : now()->year - 1;
        }

        return ($mulai + 1).'/'.($mulai + 2);
    }

    /**
     * Generate PDF Surat Keterangan Tanda Lulus (SK Tanda Lulus)
     */
    public function generateSkLulusPdf(PendaftaranCalonMhs $pendaftaran, ?TemplateSuratSpmb $template = null): string
    {
        \Carbon\Carbon::setLocale('id');

        $pendaftaran->loadMissing([
            'gelombangPenerimaan.jalurMasuk', 'jalurMasuk',
            'programStudi',
            'programStudiPilihan2',
            'hasilSeleksi.programStudiDiterima',
            'verifikator',
            'user',
        ]);

        $jalurId = $pendaftaran->resolveJalurMasukId();
        $gelombangId = $pendaftaran->gelombang_id;

        if (!$template) {
            $template = $this->resolveTemplateSurat($jalurId, $gelombangId, 'sk_lulus');
        }

        $tahunAkademikNama = $this->tahunAkademikPenerimaan();
        $prodiDiterimaNama = $pendaftaran->hasilSeleksi?->programStudiDiterima?->nama 
            ?? $pendaftaran->programStudi?->nama 
            ?? 'Program Studi Terpilih';
        $jenjangDiterima = $pendaftaran->hasilSeleksi?->programStudiDiterima?->jenjang 
            ?? $pendaftaran->programStudi?->jenjang 
            ?? '';

        $tanggalPenetapan = $pendaftaran->diverifikasi_at 
            ? $pendaftaran->diverifikasi_at->translatedFormat('d F Y') 
            : now()->translatedFormat('d F Y');

        $romawiBulan = $this->getRomawiBulan((int) date('n'));
        $tahun = date('Y');

        $placeholders = [
            'nama' => strtoupper($pendaftaran->nama_lengkap ?? '-'),
            'no_pendaftaran' => $pendaftaran->no_pendaftaran ?? '-',
            'nik' => $pendaftaran->nik ?? '-',
            'nomor_paspor' => $pendaftaran->nomor_paspor ?? '-',
            'kewarganegaraan' => $pendaftaran->kewarganegaraan ?? '-',
            'tempat_lahir' => $pendaftaran->tempat_lahir ?? '-',
            'tanggal_lahir' => $pendaftaran->tanggal_lahir ? $pendaftaran->tanggal_lahir->translatedFormat('d F Y') : '-',
            'asal_sekolah' => $pendaftaran->asal_sekolah ?? $pendaftaran->asal_pt ?? '-',
            'prodi_diterima' => $prodiDiterimaNama,
            'jenjang' => $jenjangDiterima,
            'jalur' => $pendaftaran->resolveJalurMasuk()?->nama ?? config('spmb.label_jalur_default'),
            'gelombang' => $pendaftaran->gelombangPenerimaan?->nama ?? 'Gelombang Utama',
            'tahun_akademik' => $tahunAkademikNama,
            'tanggal_penetapan' => $tanggalPenetapan,
            'tahun' => $tahun,
            'romawi_bulan' => $romawiBulan,
            'kota' => $template?->kota_penetapan ?? 'Surakarta',
        ];

        $tampilkanNomor = $template?->tampilkan_nomor_sk ?? true;
        $nomorSurat = $tampilkanNomor ? trim((string) $pendaftaran->nomor_sk) : '';
        if ($tampilkanNomor && $nomorSurat === '') {
            throw ValidationException::withMessages([
                'nomor_sk' => 'Nomor SK resmi dari Arsip belum tersedia.',
            ]);
        }

        // Kop: utamakan master Kop Surat Arsip (per tahun), fallback ke kop template SPMB.
        $kopArsip = $this->kopSuratService->getKopSuratByTahun((int) date('Y'));
        $kopInstitusi = $kopArsip?->nama_institusi
            ?: ($template?->kop_nama_institusi ?: config('app.institution_name', config('app.name', 'UNIVERSITAS INDONUSA')));
        $kopSub = $template?->kop_nama_sub ?: 'PANITIA PENERIMAAN MAHASISWA BARU (SPMB)';
        $kopKontakArsip = $kopArsip
            ? trim(implode(' • ', array_filter([
                $kopArsip->alamat_institusi,
                $kopArsip->kontak_institusi,
                $kopArsip->website_institusi,
            ])))
            : '';
        $kopKontak = $kopKontakArsip !== ''
            ? $kopKontakArsip
            : $this->replacePlaceholders($template?->kop_alamat_kontak ?: "Sekretariat SPMB Kampus Terpadu • Email: spmb@kampus.ac.id • Website: spmb.kampus.ac.id\nTahun Akademik {tahun_akademik}", $placeholders);

        // Gambar kop surat resmi dari master Arsip (disematkan sebagai data URI untuk Dompdf).
        $kopSuratDataUri = $kopArsip?->file_path
            ? $this->fileStorage->dataUri($kopArsip->file_path, private: true)
            : null;

        // Tinggi gambar kop saat direntang penuh selebar A4 (untuk reserve margin header tiap halaman).
        $kopSuratHeightMm = null;
        if ($kopArsip?->file_path) {
            try {
                $tmpKop = $this->fileStorage->temporaryLocalPath($kopArsip->file_path, private: true);
                $dim = @getimagesize($tmpKop);
                if ($dim && ($dim[0] ?? 0) > 0) {
                    $kopSuratHeightMm = round(210 * $dim[1] / $dim[0], 2);
                }
            } catch (\Throwable $e) {
                $kopSuratHeightMm = null;
            }
        }

        // Judul, Teks, Petunjuk
        $judulSurat = $template?->judul_surat ?: 'SURAT KETERANGAN TANDA LULUS SELEKSI';
        $teksPembuka = $this->replacePlaceholders($template?->teks_pembuka ?: 'Berdasarkan hasil evaluasi verifikasi kelengkapan berkas administrasi dan pemenuhan syarat seleksi penerimaan mahasiswa baru Tahun Akademik {tahun_akademik}, Panitia Penerimaan Mahasiswa Baru menyatakan bahwa:', $placeholders);
        // Logika keputusan Diterima/Ditolak + teks yang dapat diedit penuh.
        $hasil = $template?->hasil ?: TemplateSuratSpmb::HASIL_DITERIMA;
        $teksKeputusanDefault = ($hasil === TemplateSuratSpmb::HASIL_DITOLAK) ? 'DINYATAKAN TIDAK LULUS' : 'DINYATAKAN LULUS / DITERIMA';
        $teksKeputusan = $this->replacePlaceholders($template?->teks_keputusan ?: $teksKeputusanDefault, $placeholders);
        $petunjukDaftarUlang = $this->replacePlaceholders($template?->petunjuk_daftar_ulang ?: "1. Calon mahasiswa yang dinyatakan lulus wajib melakukan Daftar Ulang melalui portal resmi SPMB pada menu Daftar Ulang.\n2. Selesaikan pembayaran biaya registrasi/UKT menggunakan nomor Virtual Account resmi yang tertera pada invoice tagihan Anda sebelum batas waktu yang ditentukan.\n3. Setelah pembayaran daftar ulang terkonfirmasi lunas, sistem akan menerbitkan Nomor Induk Mahasiswa (NIM) resmi dan akun akademik mahasiswa baru.\n4. Surat keterangan ini sah dan dihasilkan secara otomatis oleh Sistem Informasi Penerimaan Mahasiswa Baru terintegrasi.", $placeholders);

        $labelKeputusan = $template?->label_keputusan ?: 'Keputusan Hasil Seleksi:';
        $teksPernyataan = $this->replacePlaceholders($template?->teks_pernyataan ?: 'Sehubungan dengan hasil seleksi penerimaan mahasiswa baru tersebut di atas, dengan ini dinyatakan:', $placeholders);
        $teksProdi = $this->replacePlaceholders($template?->teks_prodi ?: 'Program Studi: {prodi_diterima} ({jenjang})', $placeholders);
        $teksPenutup = $this->replacePlaceholders($template?->teks_penutup ?: 'Demikian surat keterangan ini dibuat untuk dipergunakan sebagaimana mestinya.', $placeholders);
        $judulPetunjuk = $template?->judul_petunjuk ?: 'Petunjuk & Ketentuan Daftar Ulang:';

        // Pejabat & Tanda Tangan
        $kotaPenetapan = $template?->kota_penetapan ?: 'Surakarta';
        // Penandatangan dipilih dari pegawai SIMPEG; teks manual di templat hanya cadangan untuk templat lama.
        $pegawaiTtd = $template?->penandatanganPegawai?->ringkasanPenandatangan();
        $namaPenandatangan = $pegawaiTtd['nama'] ?? ($template?->nama_penandatangan ?: ($pendaftaran->verifikator?->name ?? 'Panitia Seleksi SPMB'));
        $jabatanPenandatangan = ($pegawaiTtd['jabatan'] ?? null) ?: ($template?->jabatan_penandatangan ?: 'Ketua Panitia SPMB / Direktur Admisi');
        $nipPenandatangan = $pegawaiTtd ? $pegawaiTtd['nomor_induk'] : ($template?->nip_penandatangan ?: null);
        $catatanKaki = $this->replacePlaceholders($template?->catatan_kaki ?: 'Dokumen ini merupakan bukti kelulusan seleksi SPMB yang sah. Keabsahan dokumen dapat diverifikasi langsung melalui database induk kampus terintegrasi.', $placeholders);

        $validasiUrl = $this->skVerifikasi->urlUntuk($pendaftaran, [
            'nomor_sk' => $nomorSurat !== '' ? $nomorSurat : null,
            'no_pendaftaran' => $pendaftaran->no_pendaftaran,
            'nama' => $placeholders['nama'],
            'program_studi' => $prodiDiterimaNama,
            'jenjang' => $jenjangDiterima,
            'hasil' => $hasil,
            'jalur' => $placeholders['jalur'],
            'gelombang' => $placeholders['gelombang'],
            'tanggal_penetapan' => $tanggalPenetapan,
            'nama_penandatangan' => $namaPenandatangan,
            'jabatan_penandatangan' => $jabatanPenandatangan,
        ]);

        $html = view('spmb.sk-tanda-lulus', [
            'pendaftaran' => $pendaftaran,
            'tahunAkademik' => $tahunAkademikNama,
            'generatedAt' => now(),
            'template' => $template,
            'nomorSurat' => $nomorSurat,
            'tampilkanNomor' => $tampilkanNomor,
            'jalurNama' => $placeholders['jalur'],
            'kopInstitusi' => $kopInstitusi,
            'kopSub' => $kopSub,
            'kopKontak' => $kopKontak,
            'kopSuratDataUri' => $kopSuratDataUri,
            'kopSuratHeightMm' => $kopSuratHeightMm,
            'judulSurat' => $judulSurat,
            'teksPembuka' => $teksPembuka,
            'teksPernyataan' => $teksPernyataan,
            'teksKeputusan' => $teksKeputusan,
            'labelKeputusan' => $labelKeputusan,
            'teksProdi' => $teksProdi,
            'teksPenutup' => $teksPenutup,
            'hasil' => $hasil,
            'petunjukDaftarUlang' => $petunjukDaftarUlang,
            'judulPetunjuk' => $judulPetunjuk,
            'kotaPenetapan' => $kotaPenetapan,
            'namaPenandatangan' => $namaPenandatangan,
            'jabatanPenandatangan' => $jabatanPenandatangan,
            'nipPenandatangan' => $nipPenandatangan,
            'qrDataUri' => $this->skVerifikasi->qrDataUri($validasiUrl),
            'catatanKaki' => $catatanKaki,
            'prodiDiterimaNama' => $prodiDiterimaNama,
            'jenjangDiterima' => $jenjangDiterima,
            'tanggalPenetapan' => $tanggalPenetapan,
            'lampiranBiaya' => $hasil === TemplateSuratSpmb::HASIL_DITOLAK ? null : $this->susunLampiranBiayaDaftarUlang($pendaftaran),
        ])->render();

        $options = new Options();
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Lampiran 2 SK: rincian biaya daftar ulang per komponen beserta potongan (diskon gelombang, potongan khusus,
     * kode diskon) dengan angka yang sama persis dengan menu Daftar Ulang (SpmbDaftarUlangBiayaService).
     * Pratinjau templat (pendaftaran contoh tanpa data biaya) memakai satu baris placeholder netral agar tata letaknya terlihat.
     *
     * @return array{items: array<int, array<string, mixed>>, total: float, total_potongan: float, total_bayar: float, contoh: bool, jalur: ?string, prodi: ?string}|null
     */
    private function susunLampiranBiayaDaftarUlang(PendaftaranCalonMhs $pendaftaran): ?array
    {
        $contoh = false;
        $hitung = $pendaftaran->exists
            ? app(SpmbDaftarUlangBiayaService::class)->susun($pendaftaran, $pendaftaran->hasilSeleksi, false, true)
            : ['details' => [], 'potongan' => []];

        if ($hitung['details'] === []) {
            if ($pendaftaran->exists) {
                return null; // Master biaya daftar ulang belum dikonfigurasi: lampiran tidak dicetak.
            }
            $contoh = true;
            // Placeholder netral (bukan meniru data master) agar tata letak pratinjau terlihat.
            $rincian = [
                'items' => [[
                    'komponen_biaya_id' => 0, 'nama' => 'Komponen biaya sesuai Master Biaya', 'nominal' => 0.0,
                    'potongan' => 0.0, 'bersih' => 0.0, 'sumber_potongan' => [],
                ]],
                'total_biaya' => 0.0, 'total_potongan' => 0.0, 'total_bayar' => 0.0,
            ];
        } else {
            $rincian = app(SpmbDaftarUlangBiayaService::class)->rincian($hitung['details'], $hitung['potongan']);
        }

        return [
            'items' => $rincian['items'],
            'total' => $rincian['total_biaya'],
            'total_potongan' => $rincian['total_potongan'],
            'total_bayar' => $rincian['total_bayar'],
            'contoh' => $contoh,
            'jalur' => $pendaftaran->resolveJalurMasuk()?->nama,
            'prodi' => $pendaftaran->hasilSeleksi?->programStudiDiterima?->nama ?? $pendaftaran->programStudi?->nama,
        ];
    }

    /**
     * Mengajukan nomor surat SK Tanda Lulus ke modul Arsip.
     * Klasifikasi & unit diambil dinamis dari master KlasifikasiSurat melalui konfigurasi template.
     */
    public function requestNomorSkArsip(PendaftaranCalonMhs $pendaftaran, ?TemplateSuratSpmb $template, int $userId): RequestNomorSurat
    {
        if (! $template) {
            throw ValidationException::withMessages([
                'template' => 'Template SK aktif belum tersedia untuk penerbitan nomor melalui Arsip.',
            ]);
        }

        $template->loadMissing(['module', 'klasifikasiSurat', 'unitSurat']);

        if (strtolower(trim((string) $template->module?->code)) !== RequestNomorSurat::MODULE_ORIGIN_SPMB) {
            throw ValidationException::withMessages([
                'module_id' => 'Asal permohonan template SK harus menggunakan modul SPMB.',
            ]);
        }

        $kodeKlasifikasi = $template->klasifikasiSurat?->kode;
        $kodeUnit = $template->unitSurat?->kode;

        if (! $kodeKlasifikasi || ! $kodeUnit) {
            throw ValidationException::withMessages([
                'template' => 'Template SK harus dikonfigurasi dengan klasifikasi dan unit penerbit dari master Arsip.',
            ]);
        }

        return $this->requestNomorService->createRequest([
            'module_origin' => RequestNomorSurat::MODULE_ORIGIN_SPMB,
            'reference_type' => PendaftaranCalonMhs::class,
            'reference_id' => $pendaftaran->id,
            'perihal' => 'SK Tanda Lulus Seleksi '.($pendaftaran->nama_lengkap ?? '-'),
            'tujuan' => $pendaftaran->nama_lengkap,
            'tanggal_surat' => now()->toDateString(),
            'kode_unit' => $kodeUnit,
            'kode_klasifikasi' => $kodeKlasifikasi,
            'jumlah_nomor' => 1,
            'catatan_pemohon' => 'Penerbitan SK Tanda Lulus SPMB untuk '.$pendaftaran->no_pendaftaran,
        ], $userId);
    }

    /**
     * Apakah SK pendaftar ini memakai nomor resmi Arsip (mengikuti opsi `tampilkan_nomor_sk` templat yang berlaku).
     */
    public function skMemakaiNomor(PendaftaranCalonMhs $pendaftaran): bool
    {
        $template = $this->resolveTemplateSurat($pendaftaran->resolveJalurMasukId(), $pendaftaran->gelombang_id, 'sk_lulus');

        return $template?->tampilkan_nomor_sk ?? true;
    }

    /**
     * Minta nomor ke Arsip, tunggu persetujuan, lalu generate PDF dengan nomor resmi.
     * Templat dengan `tampilkan_nomor_sk` = false melewati Arsip dan langsung membuat PDF tanpa nomor.
     *
     * @return array{status: string, arsip_request_id: ?int, nomor_sk: ?string, sk_file_path: ?string, sk_file_url: ?string}
     */
    public function terbitkanDanArsipkanSk(PendaftaranCalonMhs $pendaftaran, int $userId): array
    {
        $pendaftaran->loadMissing(['gelombangPenerimaan.jalurMasuk', 'jalurMasuk']);

        $jalurId = $pendaftaran->resolveJalurMasukId();
        $template = $this->resolveTemplateSurat($jalurId, $pendaftaran->gelombang_id, 'sk_lulus');

        // Templat tanpa nomor SK: terbitkan PDF langsung, tanpa permohonan nomor ke Arsip.
        if ($template && ! $template->tampilkan_nomor_sk) {
            $oldValues = $pendaftaran->getOriginal();
            $pendaftaran->nomor_sk = null;
            $pdf = $this->generateSkLulusPdf($pendaftaran, $template);
            $path = $this->fileStorage->storeContents($pdf, 'spmb/sk-tanda-lulus', 'pdf', private: true);
            $pendaftaran->forceFill([
                'sk_file_path' => $path,
                'sk_generated_at' => now(),
            ])->save();
            try {
                AuditLogService::record(
                    module: 'SPMB',
                    action: 'update',
                    tableName: $pendaftaran->getTable(),
                    recordId: (int) $pendaftaran->id,
                    oldValues: array_intersect_key($oldValues, ['nomor_sk' => 1, 'sk_file_path' => 1, 'sk_generated_at' => 1]),
                    newValues: $pendaftaran->getChanges(),
                    request: request()
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit penerbitan SK tanpa nomor: '.$e->getMessage());
            }

            return [
                'status' => 'diterbitkan',
                'arsip_request_id' => null,
                'nomor_sk' => null,
                'sk_file_path' => $path,
                'sk_file_url' => $this->fileStorage->url($path),
            ];
        }

        $arsipRequest = $pendaftaran->skArsipRequest()->with('nomorSurat')->first();
        $arsipNumbers = $arsipRequest?->nomorSurat;
        $arsipNumber = $arsipNumbers?->first(
            fn ($nomor) => $nomor->status !== 'dibatalkan'
                && strtoupper(trim((string) $nomor->kode_unit)) === strtoupper(trim((string) $arsipRequest->kode_unit))
        );

        // Permohonan baru atau permohonan yang ditolak dapat diajukan kembali.
        if (! $arsipRequest || $arsipRequest->status === 'ditolak') {
            $request = $this->requestNomorSkArsip($pendaftaran, $template, $userId);
            $pendaftaran->forceFill([
                'sk_arsip_request_id' => $request->id,
                'nomor_sk' => null,
                'sk_file_path' => null,
                'sk_generated_at' => null,
            ])->save();
            $arsipRequest = $request->load('nomorSurat');
            $arsipNumber = null;
        }

        // Jangan membuat permohonan baru otomatis jika Arsip sudah menyetujui
        // tetapi nomor yang diterbitkan tidak sesuai unit INDO atau tidak ditemukan.
        if ($arsipRequest->status === 'disetujui' && ! $arsipNumber) {
            throw ValidationException::withMessages([
                'nomor_sk' => sprintf('Arsip telah menyetujui permohonan, tetapi nomor untuk unit %s tidak ditemukan. Minta Arsip memeriksa atau membatalkan nomor tersebut sebelum mengajukan ulang.', $arsipRequest->kode_unit),
            ]);
        }

        if ($arsipRequest->status === 'menunggu_verifikasi') {
            if ($pendaftaran->nomor_sk || $pendaftaran->sk_file_path) {
                $pendaftaran->forceFill([
                    'nomor_sk' => null,
                    'sk_file_path' => null,
                    'sk_generated_at' => null,
                ])->save();
            }

            return [
                'status' => 'menunggu_verifikasi',
                'arsip_request_id' => $arsipRequest->id,
                'nomor_sk' => null,
                'sk_file_path' => null,
                'sk_file_url' => null,
            ];
        }

        if ($arsipRequest->status !== 'disetujui' || ! $arsipNumber) {
            throw ValidationException::withMessages([
                'nomor_sk' => 'Nomor SK resmi belum diterbitkan oleh Arsip.',
            ]);
        }

        // Gunakan hanya nomor definitif yang terbit pada modul Arsip.
        $pendaftaran->nomor_sk = $arsipNumber->nomor_surat;
        $pendaftaran->save();
        $pendaftaran->refresh();
        $pdf = $this->generateSkLulusPdf($pendaftaran, $template);
        $path = $this->fileStorage->storeContents($pdf, 'spmb/sk-tanda-lulus', 'pdf', private: true);

        $pendaftaran->sk_file_path = $path;
        $pendaftaran->sk_generated_at = now();
        $pendaftaran->save();

        return [
            'status' => 'diterbitkan',
            'arsip_request_id' => $arsipRequest->id,
            'nomor_sk' => $pendaftaran->nomor_sk,
            'sk_file_path' => $path,
            'sk_file_url' => $this->fileStorage->url($path),
        ];
    }

    /**
     * Preview template surat dengan data dummy
     */
    public function previewTemplateSuratPdf(TemplateSuratSpmb $template): string
    {
        $mock = new PendaftaranCalonMhs();
        $mock->id = 9999;
        $mock->no_pendaftaran = 'SPMB-' . date('Y') . '-0001';
        $mock->nomor_sk = 'PREVIEW-ARSIP';
        $mock->nama_lengkap = 'AHMAD FAUZI PRATAMA';
        $mock->nik = '3371012345670001';
        $mock->tempat_lahir = 'Surakarta';
        $mock->tanggal_lahir = now()->subYears(18);
        $mock->asal_sekolah = 'SMA Negeri 1 Surakarta';
        $mock->diverifikasi_at = now();

        return $this->generateSkLulusPdf($mock, $template);
    }

    /**
     * Simpan template surat baru
     */
    public function storeTemplateSurat(array $data): TemplateSuratSpmb
    {
        if (!isset($data['is_active'])) {
            $data['is_active'] = true;
        }

        $template = TemplateSuratSpmb::create($data);
        $template->load(['jalurMasuk', 'gelombang', 'module', 'klasifikasiSurat', 'unitSurat']);

        try {
            AuditLogService::record(
                module: 'SPMB',
                action: 'create',
                tableName: $template->getTable(),
                recordId: (int) $template->id,
                oldValues: null,
                newValues: $template->toArray(),
                request: request()
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log create template surat: ' . $e->getMessage());
        }

        return $template;
    }

    /**
     * Perbarui template surat
     */
    public function updateTemplateSurat(TemplateSuratSpmb $template, array $data): TemplateSuratSpmb
    {
        $oldValues = $this->samarkanTandaTangan($template->getOriginal());
        $template->update($data);
        $template->load(['jalurMasuk', 'gelombang', 'module', 'klasifikasiSurat', 'unitSurat']);
        $newValues = $this->samarkanTandaTangan($template->getChanges());

        try {
            AuditLogService::record(
                module: 'SPMB',
                action: 'update',
                tableName: $template->getTable(),
                recordId: (int) $template->id,
                oldValues: $oldValues,
                newValues: $newValues,
                request: request()
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log update template surat: ' . $e->getMessage());
        }

        return $template;
    }

    /** Audit log tidak menyimpan isi gambar tanda tangan (base64 besar), hanya penanda perubahannya. */
    private function samarkanTandaTangan(array $nilai): array
    {
        if (array_key_exists('tanda_tangan_gambar', $nilai)) {
            $nilai['tanda_tangan_gambar'] = $nilai['tanda_tangan_gambar'] ? '[diubah]' : null;
        }

        return $nilai;
    }

    /**
     * Hapus template surat
     */
    public function deleteTemplateSurat(TemplateSuratSpmb $template): void
    {
        $oldValues = $this->samarkanTandaTangan($template->getOriginal());
        $tableName = $template->getTable();
        $id = (int) $template->id;
        $template->delete();

        try {
            AuditLogService::record(
                module: 'SPMB',
                action: 'delete',
                tableName: $tableName,
                recordId: $id,
                oldValues: $oldValues,
                newValues: null,
                request: request()
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log delete template surat: ' . $e->getMessage());
        }
    }
}
