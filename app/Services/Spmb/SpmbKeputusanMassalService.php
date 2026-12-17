<?php

namespace App\Services\Spmb;

use App\Models\Spmb\HasilSeleksi;
use App\Models\Spmb\KeputusanMassal;
use App\Models\Spmb\PendaftaranCalonMhs;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Keputusan massal atas pendaftar SPMB. Setiap pendaftar diproses lewat jalur kode yang sama
 * dengan keputusan satu per satu, di transaksinya sendiri; hasilnya dilaporkan per pendaftar.
 */
class SpmbKeputusanMassalService
{
    public const AKSI_LULUS_ADMINISTRASI = PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI;
    public const AKSI_GAGAL_ADMINISTRASI = PendaftaranCalonMhs::STATUS_GAGAL_ADMINISTRASI;
    public const AKSI_LULUS_SELEKSI = 'lulus_seleksi';
    public const AKSI_KONVERSI = 'konversi';

    public const AKSI = [
        self::AKSI_LULUS_ADMINISTRASI,
        self::AKSI_GAGAL_ADMINISTRASI,
        self::AKSI_LULUS_SELEKSI,
        self::AKSI_KONVERSI,
    ];

    public const HASIL_BERHASIL = 'berhasil';
    public const HASIL_DILEWATI = 'dilewati';
    public const HASIL_GAGAL = 'gagal';

    public function __construct(
        private SpmbPendaftaranService $pendaftaranService,
        private SpmbKonversiService $konversiService,
    ) {}

    /** Izin yang dibutuhkan untuk menjalankan aksi. */
    public static function izin(string $aksi): string
    {
        return $aksi === self::AKSI_LULUS_SELEKSI ? 'spmb.seleksi.update' : 'spmb.manage';
    }

    /** Alasan pendaftar tidak diproses untuk aksi ini; null berarti boleh diproses. */
    public function alasanDilewati(string $aksi, PendaftaranCalonMhs $pendaftaran): ?string
    {
        if ($pendaftaran->status === PendaftaranCalonMhs::STATUS_MAHASISWA_BARU) {
            return 'Sudah menjadi mahasiswa';
        }
        if ($aksi === self::AKSI_KONVERSI) {
            return $pendaftaran->status === PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI ? null : 'Belum Lulus Administrasi';
        }
        if ($pendaftaran->status === PendaftaranCalonMhs::STATUS_DRAFT) {
            return 'Pendaftaran masih draf';
        }
        if ($aksi === self::AKSI_LULUS_SELEKSI) {
            if ($pendaftaran->status === PendaftaranCalonMhs::STATUS_GAGAL_ADMINISTRASI) {
                return 'Gagal Administrasi';
            }
            if ($pendaftaran->hasilSeleksi?->status === HasilSeleksi::STATUS_LULUS) {
                return 'Sudah lulus seleksi';
            }

            return $pendaftaran->program_studi_id ? null : 'Program studi belum dipilih';
        }

        return $pendaftaran->status === $aksi ? 'Status sudah sama' : null;
    }

    /**
     * Proses satu pendaftar.
     *
     * @return array{id: int, no_pendaftaran: ?string, nama: ?string, hasil: string, pesan: string}
     */
    public function prosesSatu(string $aksi, int $pendaftaranId, ?string $catatan, int $adminId): array
    {
        $item = ['id' => $pendaftaranId, 'no_pendaftaran' => null, 'nama' => null];

        try {
            return DB::transaction(function () use ($aksi, $pendaftaranId, $catatan, $adminId, $item): array {
                // Baca ulang dengan kunci: keputusan lain yang masuk lebih dulu tidak tertimpa.
                $pendaftaran = PendaftaranCalonMhs::query()->lockForUpdate()->find($pendaftaranId);
                if (! $pendaftaran) {
                    return $item + ['hasil' => self::HASIL_GAGAL, 'pesan' => 'Pendaftaran tidak ditemukan'];
                }
                $pendaftaran->load(['hasilSeleksi', 'user', 'programStudi']);
                $item['no_pendaftaran'] = $pendaftaran->no_pendaftaran;
                $item['nama'] = $pendaftaran->nama_lengkap;

                $alasan = $this->alasanDilewati($aksi, $pendaftaran);
                if ($alasan !== null) {
                    return $item + ['hasil' => self::HASIL_DILEWATI, 'pesan' => $alasan];
                }

                $pesan = match ($aksi) {
                    self::AKSI_KONVERSI => $this->konversi($pendaftaran, $adminId),
                    self::AKSI_LULUS_SELEKSI => $this->lulusSeleksi($pendaftaran, $adminId),
                    default => $this->keputusanAdministrasi($pendaftaran, $aksi, $catatan, $adminId),
                };

                return $item + ['hasil' => self::HASIL_BERHASIL, 'pesan' => $pesan];
            });
        } catch (ValidationException $e) {
            return $item + ['hasil' => self::HASIL_GAGAL, 'pesan' => implode(' ', collect($e->errors())->flatten()->all())];
        } catch (\Throwable $e) {
            Log::error("Keputusan massal SPMB gagal (pendaftaran {$pendaftaranId}): {$e->getMessage()}");

            return $item + ['hasil' => self::HASIL_GAGAL, 'pesan' => 'Gagal diproses, periksa log server.'];
        }
    }

    private function keputusanAdministrasi(PendaftaranCalonMhs $pendaftaran, string $status, ?string $catatan, int $adminId): string
    {
        $lama = $pendaftaran->getOriginal();
        $baru = $this->pendaftaranService->updateStatusWithReferral($pendaftaran, [
            'status' => $status,
            'catatan_verifikasi' => $catatan,
        ], $adminId);
        try {
            AuditLogService::record(
                module: 'SPMB',
                action: 'update',
                tableName: $baru->getTable(),
                recordId: $baru->id,
                oldValues: $lama,
                // Model di-refresh oleh service sehingga getChanges() kosong; bandingkan atribut lama dan baru.
                newValues: array_filter($baru->getAttributes(), fn ($nilai, $kolom): bool => ($lama[$kolom] ?? null) != $nilai, ARRAY_FILTER_USE_BOTH),
                actorId: $adminId
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log keputusan administrasi massal: ' . $e->getMessage());
        }

        return $status === self::AKSI_LULUS_ADMINISTRASI ? 'Lulus Administrasi' : 'Gagal Administrasi';
    }

    private function lulusSeleksi(PendaftaranCalonMhs $pendaftaran, int $adminId): string
    {
        $lama = $pendaftaran->hasilSeleksi?->getOriginal();
        $hasil = $this->pendaftaranService->tetapkanKelulusan($pendaftaran, [
            'status' => HasilSeleksi::STATUS_LULUS,
            'program_studi_diterima_id' => $pendaftaran->program_studi_id,
        ]);
        try {
            AuditLogService::record(
                module: 'SPMB',
                action: 'update',
                tableName: $hasil->getTable(),
                recordId: $hasil->id,
                oldValues: $lama,
                newValues: $hasil->wasRecentlyCreated ? $hasil->getAttributes() : $hasil->getChanges(),
                actorId: $adminId
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log penetapan hasil seleksi massal: ' . $e->getMessage());
        }

        return 'Lulus Seleksi';
    }

    private function konversi(PendaftaranCalonMhs $pendaftaran, int $adminId): string
    {
        $konversi = $this->konversiService->konversiManual($pendaftaran, false, $adminId);

        return 'Menjadi mahasiswa, NIM ' . $konversi->nim_diterbitkan;
    }

    /** Jalankan seluruh paket; dipanggil job antrean. */
    public function jalankan(KeputusanMassal $paket): void
    {
        $statusLama = $paket->status;
        $paket->update(['status' => KeputusanMassal::STATUS_BERJALAN, 'hasil' => []]);

        $hasil = [];
        $hitung = [self::HASIL_BERHASIL => 0, self::HASIL_DILEWATI => 0, self::HASIL_GAGAL => 0];
        // Berurutan: kuota prodi dan nomor urut NIM tidak boleh diperebutkan.
        foreach ($paket->pendaftaran_ids as $id) {
            $item = $this->prosesSatu($paket->aksi, (int) $id, $paket->catatan, (int) $paket->user_id);
            $hasil[] = $item;
            $hitung[$item['hasil']]++;
            $paket->update([
                'diproses' => count($hasil),
                'berhasil' => $hitung[self::HASIL_BERHASIL],
                'dilewati' => $hitung[self::HASIL_DILEWATI],
                'gagal' => $hitung[self::HASIL_GAGAL],
                'hasil' => $hasil,
            ]);
        }

        $paket->update(['status' => KeputusanMassal::STATUS_SELESAI, 'selesai_at' => now()]);
        try {
            AuditLogService::record(
                module: 'SPMB',
                action: 'keputusan_massal',
                tableName: $paket->getTable(),
                recordId: $paket->id,
                oldValues: ['status' => $statusLama],
                newValues: ['status' => $paket->status, 'aksi' => $paket->aksi, 'total' => $paket->total] + $hitung,
                actorId: (int) $paket->user_id
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log keputusan massal: ' . $e->getMessage());
        }
    }
}
