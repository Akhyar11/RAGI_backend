<?php

namespace App\Services\Spmb;

use App\Models\Spmb\PendaftaranCalonMhs;
use App\Models\Spmb\KonversiMahasiswa;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Models\Role;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MahasiswaStatus;
use App\Services\IAM\GoogleWorkspaceService;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class SpmbKonversiService
{
    /**
     * Konversi manual oleh admin: pemeriksaan status dan daftar ulang, konversi, lalu audit log.
     * Dipakai bersama oleh endpoint satu per satu dan keputusan massal.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function konversiManual(PendaftaranCalonMhs $pendaftaran, bool $force, ?int $adminId, ?\Illuminate\Http\Request $request = null): KonversiMahasiswa
    {
        // Guard: hanya bisa dikonversi dari status lulus_administrasi
        if ($pendaftaran->status === PendaftaranCalonMhs::STATUS_MAHASISWA_BARU) {
            throw ValidationException::withMessages([
                'status' => 'Pendaftar ini sudah dikonversi menjadi mahasiswa (NIM: ' . $pendaftaran->nim . ').',
            ]);
        }

        if ($pendaftaran->status !== PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI) {
            throw ValidationException::withMessages([
                'status' => 'Konversi ke mahasiswa hanya dapat dilakukan pada pendaftaran berstatus Lulus Administrasi. Status saat ini: ' . $pendaftaran->status,
            ]);
        }

        // Guard: daftar ulang harus lunas, kecuali admin melakukan override eksplisit.
        // Belum ada hasil seleksi atau tagihan sama sekali juga berarti belum lunas.
        $hasUnpaid = $pendaftaran->hasilSeleksi?->status_daftar_ulang !== 'lunas'
            || app(\App\Services\Spmb\SpmbBillingService::class)->stageQuery($pendaftaran->id, true)
                ->where('status', '!=', 'lunas')->exists();

        if ($hasUnpaid && ! $force) {
            throw ValidationException::withMessages([
                'daftar_ulang' => 'Daftar ulang belum lunas. Konversi memerlukan konfirmasi override.',
            ]);
        }

        // Tangkap data asli sebelum konversi dilakukan (standar audit log)
        $oldValues = $pendaftaran->getOriginal();

        $konversi = $this->prosesKonversi($pendaftaran, $adminId);
        $pendaftaran->refresh();

        try {
            \App\Services\AuditLogService::record(
                module: 'SPMB',
                action: 'konversi_manual',
                tableName: $pendaftaran->getTable(),
                recordId: $pendaftaran->id,
                oldValues: $oldValues,
                newValues: [
                    'status' => $pendaftaran->status,
                    'nim' => $konversi->nim_diterbitkan,
                    'dikonversi_oleh' => $adminId,
                ],
                request: $request,
                actorId: $adminId
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log konversi mahasiswa: ' . $e->getMessage());
        }

        return $konversi;
    }

    /**
     * Konversi pendaftar yang lulus menjadi Mahasiswa (Generate NIM jika belum ada dan update Role).
     */
    public function prosesKonversi(PendaftaranCalonMhs $pendaftaran, ?int $diprosesOlehId = null): KonversiMahasiswa
    {
        // Karena ada call eksternal (Google API), kita pisahkan dari DB Transaction jika tidak ingin transaction menggantung
        // Namun demi konsistensi data internal, DB Transaction dijalankan terlebih dahulu
        $konversi = DB::transaction(function () use ($pendaftaran, $diprosesOlehId, &$userToUpdateEmail, &$nimGenerate) {
            $angkatan = (int) ($pendaftaran->angkatan ?: \App\Models\Siakad\TahunAkademik::angkatanPmb());
            $prodiId = $pendaftaran->hasilSeleksi->program_studi_diterima_id ?? $pendaftaran->program_studi_id ?? 1;

            // 1. Gunakan NIM eksisting atau generate baru hanya jika belum ada
            $nim = $pendaftaran->nim;
            if (empty($nim)) {
                $nim = $this->generateNIM($angkatan, $prodiId);
                $pendaftaran->update(['nim' => $nim, 'status' => PendaftaranCalonMhs::STATUS_MAHASISWA_BARU]);
            }
            $nimGenerate = $nim;

            // 2. Insert / Update ke tabel siakad_mahasiswa
            $mahasiswa = Mahasiswa::where('nim', $nim)
                ->orWhere(function ($q) use ($pendaftaran) {
                    if (!empty($pendaftaran->nik)) {
                        $q->where('nik', $pendaftaran->nik);
                    }
                    if (!empty($pendaftaran->user_id)) {
                        $q->orWhere('user_id', $pendaftaran->user_id);
                    }
                })->first();

            $jalurKelasNama = $pendaftaran->resolveJalurMasuk()?->nama ?? $pendaftaran->jalur_masuk ?? config('spmb.label_jalur_default');
            $kelompokUkt = $pendaftaran->kelompok_ukt ?? 3;
            $kelas = $this->resolveKelas($pendaftaran);

            if (!$mahasiswa) {
                $mahasiswa = Mahasiswa::create([
                    'user_id' => $pendaftaran->user_id,
                    'program_studi_id' => $prodiId,
                    'nim' => $nim,
                    'nama_lengkap' => $pendaftaran->nama_lengkap,
                    'nik' => $pendaftaran->nik,
                    'nomor_paspor' => $pendaftaran->nomor_paspor,
                    'negara_penerbit_paspor' => $pendaftaran->negara_penerbit_paspor,
                    'negara_kewarganegaraan' => $pendaftaran->negara_kewarganegaraan,
                    'kode_negara_kewarganegaraan' => $this->getFeederNationalityCode($pendaftaran),
                    'kewarganegaraan' => $pendaftaran->kewarganegaraan,
                    'negara_domisili' => $pendaftaran->negara_domisili,
                    'tanggal_lahir' => $pendaftaran->tanggal_lahir,
                    'tempat_lahir' => $pendaftaran->tempat_lahir,
                    'jenis_kelamin' => $pendaftaran->jenis_kelamin ?? 'L',
                    'alamat' => $pendaftaran->alamat,
                    'telepon' => $pendaftaran->no_hp,
                    'angkatan' => $angkatan,
                    'tanggal_masuk' => now()->toDateString(),
                    'status' => MahasiswaStatus::AKTIF,
                    'kelompok_ukt' => $kelompokUkt,
                    'jalur_masuk' => $jalurKelasNama,
                    'kelas' => $kelas,
                ] + $this->biodataDariPendaftaran($pendaftaran));
            } else {
                $updateMhs = [];
                if (empty($mahasiswa->nim)) {
                    $updateMhs['nim'] = $nim;
                }
                if (empty($mahasiswa->kelompok_ukt)) {
                    $updateMhs['kelompok_ukt'] = $kelompokUkt;
                }
                if (empty($mahasiswa->jalur_masuk)) {
                    $updateMhs['jalur_masuk'] = $jalurKelasNama;
                }
                if (empty($mahasiswa->kelas) && $kelas !== null) {
                    $updateMhs['kelas'] = $kelas;
                }
                foreach (['nik', 'nomor_paspor', 'negara_penerbit_paspor', 'negara_kewarganegaraan', 'kode_negara_kewarganegaraan', 'kewarganegaraan', 'negara_domisili'] as $identityField) {
                    if (!empty($pendaftaran->{$identityField}) && $mahasiswa->{$identityField} !== $pendaftaran->{$identityField}) {
                        $updateMhs[$identityField] = $pendaftaran->{$identityField};
                    }
                }
                // Biodata keluarga/alamat dari SPMB hanya mengisi kolom yang masih kosong; data Feeder/mahasiswa tidak ditimpa.
                foreach ($this->biodataDariPendaftaran($pendaftaran) as $field => $value) {
                    if ($this->kosong($mahasiswa->{$field})) {
                        $updateMhs[$field] = $value;
                    }
                }
                $feederNationalityCode = $this->getFeederNationalityCode($pendaftaran);
                if ($feederNationalityCode) $updateMhs['kode_negara_kewarganegaraan'] = $feederNationalityCode;
                if (!empty($updateMhs)) {
                    $mahasiswa->update($updateMhs);
                }
            }

            // 3. Catat di tabel konversi_mahasiswa
            $konversiData = KonversiMahasiswa::updateOrCreate(
                ['pendaftaran_id' => $pendaftaran->id],
                [
                    'mahasiswa_id' => $mahasiswa->id,
                    'nim_diterbitkan' => $nim,
                    'diproses_oleh' => $diprosesOlehId,
                ]
            );

            // 3b. Sinkronisasi otomatis ke Modul SIKEU (MahasiswaTipeTagihan)
            \App\Models\Sikeu\MahasiswaTipeTagihan::updateOrCreate(
                ['mahasiswa_id' => $mahasiswa->id],
                [
                    'nim' => $nim,
                    'nama_mahasiswa' => $pendaftaran->nama_lengkap,
                    'tahun_angkatan' => $angkatan,
                    'jalur_kelas' => $jalurKelasNama,
                    'kelompok_ukt' => $kelompokUkt,
                    'status_pendaftaran' => 'SPMB_DITERIMA',
                    'catatan_perubahan' => 'Auto-sync otomatis dari konversi SPMB',
                ]
            );

            // 4. Update Role IAM
            if ($pendaftaran->user_id) {
                $user = User::find($pendaftaran->user_id);
                if ($user) {
                    $mhsRole = Role::where('slug', 'mahasiswa')->first();
                    if ($mhsRole && !$user->roles->contains('id', $mhsRole->id)) {
                        $user->roles()->syncWithoutDetaching([$mhsRole->id]);
                    }

                    // Kita oper object user keluar dari closure untuk dikerjakan API external
                    if (empty($user->email_kampus)) {
                        $userToUpdateEmail = $user;
                    }
                }
            }

            return $konversiData;
        });

        // 5. Eksekusi API External Google Workspace di luar DB Transaction (best-effort).
        //    Kegagalan provisioning email kampus TIDAK boleh menggagalkan konversi.
        if (isset($userToUpdateEmail) && isset($nimGenerate)) {
            try {
                $this->assignGoogleWorkspaceEmail($userToUpdateEmail, $pendaftaran->nama_lengkap, $nimGenerate);
            } catch (\Throwable $e) {
                Log::warning('Gagal provisioning email kampus (Google Workspace): ' . $e->getMessage());
            }
        }

        return $konversi;
    }

    private function getFeederNationalityCode(PendaftaranCalonMhs $pendaftaran): ?string
    {
        $reference = $pendaftaran->kewarganegaraan_id
            ? \App\Models\System\MasterReferensi::query()
                ->where('tipe', 'kewarganegaraan')
                ->find($pendaftaran->kewarganegaraan_id)
            : null;
        $code = strtoupper((string) ($reference?->kode ?? $pendaftaran->kewarganegaraan));

        if ($code === 'WNI' || str_contains($code, 'INDONESIA')) {
            return 'ID';
        }

        return strtoupper(trim((string) $pendaftaran->kode_negara_kewarganegaraan)) ?: null;
    }

    /**
     * Memproses pembuatan Email Kampus menggunakan Google Workspace API
     */
    protected function assignGoogleWorkspaceEmail(User $user, string $namaLengkap, string $nim): void
    {
        $domainKampus = config('services.google_workspace.domain', 'student.campus.ac.id');
        $namaParts = explode(' ', trim($namaLengkap));
        $firstNameRaw = $namaParts[0];
        $lastNameRaw = count($namaParts) > 1 ? end($namaParts) : $firstNameRaw;

        $firstName = strtolower(preg_replace('/[^a-zA-Z]/', '', $firstNameRaw));
        $lastName = preg_replace('/[^a-zA-Z]/', '', $lastNameRaw);

        $emailPrefix = $firstName . '.' . strtolower($nim);

        $googleService = new GoogleWorkspaceService();
        $emailKampus = null;

        $counter = 0;
        $maxRetries = 3;
        $finalPrefix = $emailPrefix;

        // Coba memanggil API, retry dengan angka jika duplicate
        while ($counter < $maxRetries && !$emailKampus) {
            try {
                $emailKampus = $googleService->createUser($firstName, $lastName, $finalPrefix);
                // Jika null (misal karena service di-mock/tidak ada credentials), kita set manual by string saja di lokal.
                if (!$emailKampus && !config('services.google_workspace.credentials_json')) {
                    $emailKampus = $finalPrefix . '@' . $domainKampus;
                }
            } catch (\Exception $e) {
                if ($e->getMessage() === 'EmailAlreadyExists') {
                    $counter++;
                    $finalPrefix = $firstName . $counter . '.' . strtolower($nim);
                } else {
                    Log::error("Failed Google Workspace Assignment: " . $e->getMessage());
                    break;
                }
            }
        }

        if ($emailKampus) {
            $user->update([
                'email_kampus' => $emailKampus,
                'username' => $nim, // username diganti menjadi nim mahasiswa
            ]);
        }
    }

    /**
     * Ambil info kelas mahasiswa dari data pendaftaran bila tersedia.
     * Skema `spmb_pendaftaran_calon_mhs` saat ini TIDAK memiliki kolom
     * kelas/jalur kelas (termasuk relasi hasil seleksi & tipe jalur),
     * sehingga method ini mengembalikan null dan kolom `kelas` mahasiswa
     * dibiarkan null (tidak dikarang). Jika suatu saat kolom `kelas`
     * ditambahkan ke pendaftaran, nilainya dinormalisasi uppercase-trim.
     */
    protected function resolveKelas(PendaftaranCalonMhs $pendaftaran): ?string
    {
        $raw = $pendaftaran->getAttribute('kelas');
        if (is_string($raw) && trim($raw) !== '') {
            return strtoupper(trim($raw));
        }

        return null;
    }

    public function generateNIM(int $angkatan, int $prodiId): string
    {
        return app(\App\Services\Siakad\NimService::class)->generate($angkatan, $prodiId);
    }

    /**
     * Biodata dari pendaftaran SPMB yang relevan untuk profil mahasiswa (data orang tua/wali, alamat, agama).
     * Nilai kosong dibuang. Pekerjaan/penghasilan di SPMB berupa teks bebas dan disimpan apa adanya.
     *
     * @return array<string, mixed>
     */
    private function biodataDariPendaftaran(PendaftaranCalonMhs $pendaftaran): array
    {
        $map = [
            'agama' => $pendaftaran->agama,
            'handphone' => $pendaftaran->no_hp,
            'provinsi' => $pendaftaran->provinsi,
            'kota' => $pendaftaran->kota_kabupaten,
            'kecamatan' => $pendaftaran->kecamatan,
            'kode_pos' => $pendaftaran->kode_pos,
            'nama_ayah' => $pendaftaran->nama_ayah,
            'pekerjaan_ayah' => $pendaftaran->pekerjaan_ayah,
            'penghasilan_ayah' => $pendaftaran->penghasilan_ayah ?? $pendaftaran->penghasilan_ortu,
            'nama_ibu_kandung' => $pendaftaran->nama_ibu,
            'pekerjaan_ibu' => $pendaftaran->pekerjaan_ibu,
            'penghasilan_ibu' => $pendaftaran->penghasilan_ibu ?? $pendaftaran->penghasilan_ortu,
            'nama_wali' => $pendaftaran->nama_wali,
            'pekerjaan_wali' => $pendaftaran->pekerjaan_wali,
            'penghasilan_wali' => $pendaftaran->penghasilan_wali,
        ];

        return array_filter($map, fn ($value): bool => !$this->kosong($value));
    }

    private function kosong(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }
}
