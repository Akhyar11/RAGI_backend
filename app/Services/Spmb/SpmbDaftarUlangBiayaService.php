<?php

namespace App\Services\Spmb;

use App\Models\Spmb\HasilSeleksi;
use App\Models\Spmb\PendaftaranCalonMhs;

/**
 * Komponen dan potongan biaya daftar ulang: diskon gelombang, potongan kustom calon, lalu kode diskon.
 * Satu sumber angka untuk pratinjau, pembuatan tagihan, dan Lampiran 2 SK agar tidak pernah berbeda.
 */
class SpmbDaftarUlangBiayaService
{
    public function __construct(
        private readonly MasterBiayaService $masterBiaya,
        private readonly SpmbPotonganCalonService $potonganCalon,
        private readonly SpmbKodeDiskonService $kodeDiskon,
    ) {}

    /**
     * @param  bool  $wajibTerkonfigurasi  true = lempar 422 bila Master Biaya belum diisi (pembuatan tagihan/pratinjau);
     *                                     false = kembalikan daftar kosong (dokumen SK).
     * @param  bool  $sertakanNominalNol  true = komponen bernominal Rp 0 tetap dimuat (Lampiran 2 SK agar daftar lengkap).
     * @return array{details: array<int, array<string, mixed>>, potongan: array<int, array<string, mixed>>}
     */
    public function susun(PendaftaranCalonMhs $pendaftaran, ?HasilSeleksi $hasil = null, bool $wajibTerkonfigurasi = true, bool $sertakanNominalNol = false): array
    {
        $hasil ??= $pendaftaran->hasilSeleksi;
        $prodiId = $hasil?->program_studi_diterima_id ?? $pendaftaran->program_studi_id;
        $jalurId = $pendaftaran->resolveJalurMasukId();

        $details = $wajibTerkonfigurasi
            ? $this->masterBiaya->buildDetailBebanDaftarUlang($jalurId, $prodiId)
            : $this->masterBiaya->buildDetailTagihan($jalurId, $prodiId ? (int) $prodiId : null, false, $sertakanNominalNol);
        if ($details === []) {
            return ['details' => [], 'potongan' => []];
        }

        $potongan = $this->potonganCalon->buildDaftarUlangPotonganPayload($pendaftaran, $details);
        $potongan = array_merge($potongan, $this->kodeDiskon->daftarUlangPotongan($pendaftaran, $details, $potongan));

        return ['details' => $details, 'potongan' => $potongan];
    }

    /**
     * Rincian per komponen beserta sumber potongan.
     *
     * @return array{items: array<int, array<string, mixed>>, total_biaya: float, total_potongan: float, total_bayar: float}
     */
    public function rincian(array $details, array $potongan): array
    {
        $items = array_map(function (array $detail) use ($potongan): array {
            $nominal = (float) $detail['nominal'];
            $lines = array_values(array_filter(
                $potongan,
                static fn (array $p): bool => (int) ($p['komponen_biaya_id'] ?? 0) === (int) $detail['komponen_biaya_id'],
            ));
            $diskon = round(min($nominal, array_sum(array_column($lines, 'nominal_potongan'))), 2);

            return [
                'komponen_biaya_id' => (int) $detail['komponen_biaya_id'],
                'nama' => $detail['keterangan'],
                'nominal' => $nominal,
                'potongan' => $diskon,
                'bersih' => round($nominal - $diskon, 2),
                'sumber_potongan' => array_map(static fn (array $p): array => [
                    'keterangan' => $p['keterangan'],
                    'nominal' => (float) $p['nominal_potongan'],
                ], $lines),
            ];
        }, $details);

        return [
            'items' => $items,
            'total_biaya' => round(array_sum(array_column($items, 'nominal')), 2),
            'total_potongan' => round(array_sum(array_column($items, 'potongan')), 2),
            'total_bayar' => round(array_sum(array_column($items, 'bersih')), 2),
        ];
    }
}
