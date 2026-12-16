<?php

namespace App\Services\Siakad;

use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\ProgramStudi;
use App\Services\AuditLogService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Penomoran NIM: {prefix_nim prodi}{2 digit angkatan}{3 digit urut}, contoh A27001.
 * Prodi tanpa prefix_nim tidak boleh menerbitkan NIM.
 */
class NimService
{
    public const STATUS_BARU = 'baru';
    public const STATUS_GANTI = 'ganti';
    public const STATUS_SESUAI = 'sudah_sesuai';
    public const STATUS_DIPERTAHANKAN = 'dipertahankan';
    public const STATUS_TANPA_PREFIX = 'tanpa_prefix';
    public const STATUS_TANPA_ANGKATAN = 'tanpa_angkatan';

    /** Tabel yang menyimpan salinan NIM sebagai teks. */
    private const SALINAN_NIM = [
        'spmb_pendaftaran_calon_mhs' => 'nim',
        'spmb_konversi_mahasiswa' => 'nim_diterbitkan',
        'sikeu_mahasiswa_tipe_tagihan' => 'nim',
        'sikeu_potongan_mahasiswa' => 'nim',
        'sikeu_mahasiswa_beasiswa' => 'nim',
        'siakad_mahasiswa_registrasi' => 'nim',
    ];

    public function generate(int $angkatan, int $prodiId): string
    {
        return DB::transaction(function () use ($angkatan, $prodiId): string {
            // Kunci baris prodi agar dua proses tidak mengambil nomor urut yang sama.
            $prodi = ProgramStudi::query()->lockForUpdate()->find($prodiId);
            $prefix = $this->prefix($prodi);
            if ($prefix === null) {
                $nama = $prodi?->nama ?? "ID {$prodiId}";
                throw ValidationException::withMessages([
                    'prefix_nim' => "Generate NIM gagal: prodi {$nama} belum memiliki inisial (prefix NIM). Isi di SIAKAD > Master > Fakultas > Prodi.",
                ]);
            }
            $kepala = $prefix . $this->duaDigit($angkatan);

            return $this->susun($kepala, $this->urutTerakhir($kepala) + 1);
        });
    }

    /**
     * Kunci baris prodi sampai transaksi pemanggil selesai, agar nomor urut tidak diambil dua kali.
     *
     * @param  Collection<int, int|null>  $prodiIds
     */
    public function kunciProdi(Collection $prodiIds): void
    {
        ProgramStudi::query()->whereIn('id', $prodiIds->filter()->unique()->sort()->values())
            ->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * Rencana penomoran untuk sekumpulan mahasiswa, tanpa menyimpan apa pun.
     *
     * @param  Collection<int, Mahasiswa>  $mahasiswas  dengan relasi programStudi
     * @return Collection<int, array<string, mixed>>
     */
    public function rencana(Collection $mahasiswas, bool $gantiNimLama): Collection
    {
        $urut = [];

        return $mahasiswas->map(function (Mahasiswa $mhs) use (&$urut, $gantiNimLama): array {
            $prefix = $this->prefix($mhs->programStudi);
            $nimLama = trim((string) $mhs->nim);
            $kepala = $prefix !== null && $mhs->angkatan ? $prefix . $this->duaDigit((int) $mhs->angkatan) : null;
            $nimBaru = null;

            if ($kepala !== null && preg_match('/^' . preg_quote($kepala, '/') . '\d{3,}$/', $nimLama)) {
                $status = self::STATUS_SESUAI;
            } elseif ($nimLama !== '' && ! $gantiNimLama) {
                $status = self::STATUS_DIPERTAHANKAN;
            } elseif ($prefix === null) {
                $status = self::STATUS_TANPA_PREFIX;
            } elseif ($kepala === null) {
                $status = self::STATUS_TANPA_ANGKATAN;
            } else {
                $status = $nimLama === '' ? self::STATUS_BARU : self::STATUS_GANTI;
                $urut[$kepala] = ($urut[$kepala] ?? $this->urutTerakhir($kepala)) + 1;
                $nimBaru = $this->susun($kepala, $urut[$kepala]);
            }

            return [
                'id' => $mhs->id,
                'nama_lengkap' => $mhs->nama_lengkap,
                'program_studi' => $mhs->programStudi?->nama,
                'angkatan' => $mhs->angkatan,
                'nim_lama' => $nimLama !== '' ? $nimLama : null,
                'nim_baru' => $nimBaru,
                'status' => $status,
                'prodi_tanpa_prefix' => $prefix === null,
            ];
        })->values();
    }

    /** Ganti NIM mahasiswa beserta salinannya di modul lain dan username login yang memakai NIM. */
    public function terapkan(Mahasiswa $mhs, string $nimBaru): void
    {
        $nimLama = trim((string) $mhs->nim);

        DB::transaction(function () use ($mhs, $nimLama, $nimBaru): void {
            $akunMemakaiNim = $mhs->user_id && DB::table('core_users')->where('id', $mhs->user_id)->where('username', $nimLama)->exists();
            if ($akunMemakaiNim && $nimLama !== $nimBaru
                && DB::table('core_users')->where('username', $nimBaru)->where('id', '!=', $mhs->user_id)->exists()) {
                throw ValidationException::withMessages([
                    'nim' => "NIM {$nimBaru} sudah dipakai sebagai username akun lain (mahasiswa {$mhs->nama_lengkap}).",
                ]);
            }

            $mhs->update(['nim' => $nimBaru]);

            if ($nimLama === $nimBaru) {
                return;
            }
            $dampak = ['username_diubah' => false, 'salinan' => []];
            if ($nimLama === '') {
                $this->catatAudit((int) $mhs->id, null, $nimBaru, $dampak);

                return;
            }
            foreach (self::SALINAN_NIM as $tabel => $kolom) {
                $dampak['salinan'][$tabel] = DB::table($tabel)->where($kolom, $nimLama)->update([$kolom => $nimBaru]);
            }
            if ($mhs->user_id) {
                $dampak['username_diubah'] = (bool) DB::table('core_users')->where('id', $mhs->user_id)->where('username', $nimLama)
                    ->update(['username' => $nimBaru]);
            }
            $this->catatAudit((int) $mhs->id, $nimLama, $nimBaru, $dampak);
        });
    }

    /** @param  array{username_diubah: bool, salinan: array<string, int>}  $dampak */
    private function catatAudit(int $mahasiswaId, ?string $nimLama, string $nimBaru, array $dampak): void
    {
        DB::afterCommit(function () use ($mahasiswaId, $nimLama, $nimBaru, $dampak): void {
            try {
                AuditLogService::record(
                    module: 'SIAKAD',
                    action: 'generate_nim',
                    tableName: 'siakad_mahasiswa',
                    recordId: $mahasiswaId,
                    oldValues: ['nim' => $nimLama],
                    newValues: ['nim' => $nimBaru] + $dampak
                );
            } catch (\Throwable $e) {
                Log::warning('Audit log generate_nim gagal: ' . $e->getMessage());
            }
        });
    }

    private function prefix(?ProgramStudi $prodi): ?string
    {
        $prefix = strtoupper(trim((string) $prodi?->prefix_nim));

        return $prefix !== '' ? $prefix : null;
    }

    private function duaDigit(int $angkatan): string
    {
        return substr((string) $angkatan, -2);
    }

    private function susun(string $kepala, int $urut): string
    {
        return $kepala . str_pad((string) $urut, 3, '0', STR_PAD_LEFT);
    }

    /** Termasuk mahasiswa terhapus: kolom nim unik, nomornya tidak boleh dipakai ulang. */
    private function urutTerakhir(string $kepala): int
    {
        // Locking read: membaca data ter-commit terbaru walau transaksi sudah punya snapshot (REPEATABLE READ).
        return (int) Mahasiswa::withTrashed()->where('nim', 'like', "{$kepala}%")->lockForUpdate()->pluck('nim')
            ->map(fn ($nim) => preg_match('/^' . preg_quote($kepala, '/') . '(\d{3,})$/i', (string) $nim, $cocok) ? (int) $cocok[1] : 0)
            ->max();
    }
}
