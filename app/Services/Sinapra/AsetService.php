<?php

namespace App\Services\Sinapra;

use App\Models\KategoriAset;
use App\Models\Aset;
use App\Models\Ruangan;
use App\Models\Sinapra\RiwayatPenyusutanAset;
use App\Services\Sikeu\JurnalSikeuService;
use App\Services\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class AsetService
{
    /**
     * Membuat Kategori Aset baru.
     */
    public function createKategoriAset(array $data): KategoriAset
    {
        return DB::transaction(function () use ($data) {
            $kategori = KategoriAset::create($data);

            AuditLogService::record(
                module: 'SINAPRA',
                action: 'create',
                tableName: 'kategori_aset',
                recordId: $kategori->id,
                newValues: $kategori->toArray()
            );

            return $kategori;
        });
    }

    /**
     * Mengubah Kategori Aset.
     */
    public function updateKategoriAset(KategoriAset $kategori, array $data): KategoriAset
    {
        return DB::transaction(function () use ($kategori, $data) {
            $oldValues = $kategori->toArray();
            $kategori->update($data);

            AuditLogService::record(
                module: 'SINAPRA',
                action: 'update',
                tableName: 'kategori_aset',
                recordId: $kategori->id,
                oldValues: $oldValues,
                newValues: $kategori->fresh()->toArray()
            );

            return $kategori->fresh();
        });
    }

    /**
     * Menghapus Kategori Aset.
     */
    public function deleteKategoriAset(KategoriAset $kategori): void
    {
        DB::transaction(function () use ($kategori) {
            $oldValues = $kategori->toArray();
            $kategori->delete();

            AuditLogService::record(
                module: 'SINAPRA',
                action: 'delete',
                tableName: 'kategori_aset',
                recordId: $kategori->id,
                oldValues: $oldValues
            );
        });
    }

    /**
     * Mendapatkan kode institusi kampus untuk nomor inventaris.
     */
    public function getKodeInstitusi(): string
    {
        return (string) config('sinapra.kode_institusi', config('app.institution_code', 'INDO'));
    }

    /**
     * Format kode ruangan standar inventaris.
     * Mengambil nilai asli kolom kode pada tabel sinapra_ruangan (misal: RF023).
     */
    public function formatKodeRuangan(?int $ruanganId, ?string $kodeRuangan = null): string
    {
        if (!empty($kodeRuangan)) {
            $cleaned = strtoupper(trim($kodeRuangan));
            return str_replace('/', '-', $cleaned);
        }

        if (!$ruanganId) {
            return 'RF000';
        }

        $ruangan = Ruangan::find($ruanganId);
        if ($ruangan && !empty($ruangan->kode)) {
            $cleaned = strtoupper(trim($ruangan->kode));
            return str_replace('/', '-', $cleaned);
        }

        return 'RF' . str_pad((string) $ruanganId, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Memformat nomor inventaris baku institusi:
     * {nomor_urut}/{kode_ruangan}/{kode_kategori}/{kode_institusi}/{tahun}
     * Contoh: 4523/RF023/KUR/INDO/2023
     */
    public function formatNomorInventaris(int $nomorUrut, ?int $ruanganId, ?string $kodeKategori, int $tahun, ?string $kodeRuangan = null): string
    {
        $kodeRuanganFormatted = $this->formatKodeRuangan($ruanganId, $kodeRuangan);
        $cleanKategori = strtoupper(trim($kodeKategori ?: 'AST'));
        $cleanKategori = str_replace('/', '-', $cleanKategori);
        $institusi = $this->getKodeInstitusi();

        return "{$nomorUrut}/{$kodeRuanganFormatted}/{$cleanKategori}/{$institusi}/{$tahun}";
    }

    /**
     * Mengambil nomor urut inventaris berikutnya.
     */
    public function getNextNomorUrut(?int $tahun = null): int
    {
        $max = Aset::max('nomor_urut');
        if ($max && $max > 0) {
            return (int) $max + 1;
        }

        return 1;
    }

    /**
     * Menghitung preview nomor inventaris secara real-time.
     */
    public function previewNomorInventaris(?int $ruanganId, ?int $kategoriId, ?int $tahun = null, ?int $customUrut = null, int $jumlah = 1): array
    {
        $tahun = $tahun ?: (int) date('Y');
        $kategori = $kategoriId ? KategoriAset::find($kategoriId) : null;
        $kodeKategori = $kategori ? $kategori->kode : 'AST';

        $startUrut = $customUrut ?: $this->getNextNomorUrut($tahun);
        $jumlah = max(1, min(100, $jumlah));
        $endUrut = $startUrut + $jumlah - 1;

        $sampleStart = $this->formatNomorInventaris($startUrut, $ruanganId, $kodeKategori, $tahun);
        $sampleEnd = $jumlah > 1 ? $this->formatNomorInventaris($endUrut, $ruanganId, $kodeKategori, $tahun) : $sampleStart;
        $institusi = $this->getKodeInstitusi();

        return [
            'nomor_urut_mulai' => $startUrut,
            'nomor_urut_selesai' => $endUrut,
            'jumlah' => $jumlah,
            'kode_ruangan' => $this->formatKodeRuangan($ruanganId),
            'kode_kategori' => $kodeKategori,
            'default_institusi' => $institusi,
            'tahun' => $tahun,
            'preview_nomor' => $sampleStart,
            'preview_rentang' => $jumlah > 1 ? "{$sampleStart} s/d {$sampleEnd}" : $sampleStart,
            'formula' => "{nomor_urut}/{kode_ruangan}/{kode_kategori}/{$institusi}/{tahun}",
        ];
    }

    /**
     * Membuat Aset baru (satuan).
     */
    public function createAset(array $data): Aset
    {
        return DB::transaction(function () use ($data) {
            if (!isset($data['harga_perolehan'])) {
                $data['harga_perolehan'] = 0;
            }
            if (!isset($data['nilai_buku'])) {
                $data['nilai_buku'] = $data['harga_perolehan'];
            }

            if (empty($data['program_studi_id']) && !empty($data['ruangan_id'])) {
                $ruangan = \App\Models\Ruangan::find($data['ruangan_id']);
                if ($ruangan && $ruangan->program_studi_id) {
                    $data['program_studi_id'] = $ruangan->program_studi_id;
                }
            }

            $tahun = !empty($data['tanggal_perolehan'])
                ? (int) Carbon::parse($data['tanggal_perolehan'])->format('Y')
                : (int) date('Y');

            if (empty($data['nomor_urut'])) {
                $data['nomor_urut'] = $this->getNextNomorUrut($tahun);
            }

            if (empty($data['kode_aset'])) {
                $kategori = !empty($data['kategori_id']) ? KategoriAset::find($data['kategori_id']) : null;
                $kodeKategori = $kategori ? $kategori->kode : 'AST';
                $data['kode_aset'] = $this->formatNomorInventaris(
                    (int) $data['nomor_urut'],
                    $data['ruangan_id'] ?? null,
                    $kodeKategori,
                    $tahun
                );
            }

            if (!empty($data['nomor_seri']) && empty($data['serial_number'])) {
                $data['serial_number'] = $data['nomor_seri'];
            }

            $data = $this->syncAsalPengadaanPayload($data);
            $data['jumlah'] = max(1, (int) ($data['jumlah'] ?? $data['jumlah_barang'] ?? 1));

            unset($data['mode'], $data['jumlah_barang'], $data['nomor_seri']);

            $aset = Aset::create($data);

            try {
                AuditLogService::record(
                    module: 'SINAPRA',
                    action: 'create',
                    tableName: 'sinapra_aset',
                    recordId: $aset->id,
                    newValues: $aset->toArray()
                );
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat audit log create aset: ' . $e->getMessage());
            }

            return $aset;
        });
    }

    /**
     * Mendaftarkan banyak barang inventaris sekaligus (bulk/masal) dengan nomor berurutan.
     */
    public function createBulkAset(array $data, int $jumlah): \Illuminate\Support\Collection
    {
        return DB::transaction(function () use ($data, $jumlah) {
            $jumlah = max(1, min(100, $jumlah));

            if (!isset($data['harga_perolehan'])) {
                $data['harga_perolehan'] = 0;
            }
            if (!isset($data['nilai_buku'])) {
                $data['nilai_buku'] = $data['harga_perolehan'];
            }

            if (empty($data['program_studi_id']) && !empty($data['ruangan_id'])) {
                $ruangan = \App\Models\Ruangan::find($data['ruangan_id']);
                if ($ruangan && $ruangan->program_studi_id) {
                    $data['program_studi_id'] = $ruangan->program_studi_id;
                }
            }

            $tahun = !empty($data['tanggal_perolehan'])
                ? (int) Carbon::parse($data['tanggal_perolehan'])->format('Y')
                : (int) date('Y');

            $kategori = !empty($data['kategori_id']) ? KategoriAset::find($data['kategori_id']) : null;
            $kodeKategori = $kategori ? $kategori->kode : 'AST';

            $currentUrut = !empty($data['nomor_urut'])
                ? (int) $data['nomor_urut']
                : $this->getNextNomorUrut($tahun);

            $data = $this->syncAsalPengadaanPayload($data);
            unset($data['mode'], $data['jumlah_barang'], $data['nomor_seri']);
            $data['jumlah'] = 1;

            $createdItems = collect();

            $kodeRuangan = $this->formatKodeRuangan($data['ruangan_id'] ?? null);

            for ($i = 0; $i < $jumlah; $i++) {
                $itemData = $data;
                $itemUrut = $currentUrut + $i;
                $itemData['nomor_urut'] = $itemUrut;
                $itemData['kode_aset'] = $this->formatNomorInventaris(
                    $itemUrut,
                    $itemData['ruangan_id'] ?? null,
                    $kodeKategori,
                    $tahun,
                    $kodeRuangan
                );

                $aset = Aset::create($itemData);

                try {
                    AuditLogService::record(
                        module: 'SINAPRA',
                        action: 'create_bulk',
                        tableName: 'sinapra_aset',
                        recordId: $aset->id,
                        newValues: $aset->toArray()
                    );
                } catch (\Throwable $e) {
                    Log::warning('Gagal mencatat audit log create_bulk aset: ' . $e->getMessage());
                }

                $createdItems->push($aset);
            }

            return $createdItems;
        });
    }

    /**
     * Mengubah Aset.
     */
    public function updateAset(Aset $aset, array $data): Aset
    {
        return DB::transaction(function () use ($aset, $data) {
            if (!empty($data['nomor_seri']) && empty($data['serial_number'])) {
                $data['serial_number'] = $data['nomor_seri'];
            }
            $data = $this->syncAsalPengadaanPayload($data);
            unset($data['mode'], $data['jumlah_barang'], $data['nomor_seri']);

            $oldValues = $aset->toArray();
            $aset->update($data);

            AuditLogService::record(
                module: 'SINAPRA',
                action: 'update',
                tableName: 'aset',
                recordId: $aset->id,
                oldValues: $oldValues,
                newValues: $aset->fresh()->toArray()
            );

            return $aset->fresh();
        });
    }

    /**
     * Sinkronisasi asal_pengadaan_id dan teks asal_pengadaan dengan Master Asal Pengadaan.
     */
    private function syncAsalPengadaanPayload(array $data): array
    {
        if (! empty($data['asal_pengadaan_id'])) {
            $master = \App\Models\Sinapra\MasterAsalPengadaan::find($data['asal_pengadaan_id']);
            if ($master) {
                $data['asal_pengadaan'] = $master->nama;
            }
        } elseif (! empty($data['asal_pengadaan'])) {
            $needle = strtolower(trim((string) $data['asal_pengadaan']));
            $master = \App\Models\Sinapra\MasterAsalPengadaan::whereRaw('LOWER(kode) = ?', [$needle])
                ->orWhereRaw('LOWER(nama) = ?', [$needle])
                ->first();
            if ($master) {
                $data['asal_pengadaan_id'] = $master->id;
                $data['asal_pengadaan'] = $master->nama;
            }
        }

        return $data;
    }

    /**
     * Menghapus Aset.
     */
    public function deleteAset(Aset $aset): void
    {
        DB::transaction(function () use ($aset) {
            $oldValues = $aset->toArray();
            $aset->delete();

            AuditLogService::record(
                module: 'SINAPRA',
                action: 'delete',
                tableName: 'aset',
                recordId: $aset->id,
                oldValues: $oldValues
            );
        });
    }

    /**
     * Hitung estimasi nilai buku (penyusutan) aset berdasarkan umur perolehan.
     */
    public function hitungNilaiBuku(Aset $aset): float
    {
        $aset->loadMissing('kategori');
        $hargaPerolehan = (float) $aset->harga_perolehan;
        $tanggalPerolehan = $aset->tanggal_perolehan ? Carbon::parse($aset->tanggal_perolehan) : null;
        $tarifPenyusutan = $aset->kategori?->tarif_penyusutan_persen ? (float) $aset->kategori->tarif_penyusutan_persen : 0;

        if (!$tanggalPerolehan || $tarifPenyusutan <= 0 || $hargaPerolehan <= 0) {
            return $hargaPerolehan;
        }

        $tahunDipakai = $tanggalPerolehan->startOfDay()->diffInYears(now()->startOfDay());
        $totalPenyusutan = $hargaPerolehan * ($tarifPenyusutan / 100) * $tahunDipakai;
        $nilaiBuku = max(0, $hargaPerolehan - $totalPenyusutan);

        return round($nilaiBuku, 2);
    }

    /**
     * Generate metadata label barcode & QR code untuk satu aset fisik.
     */
    public function generateLabelData(Aset $aset): array
    {
        $aset->loadMissing(['kategori', 'ruangan.gedung']);

        $qrContent = config('app.url') . '/sinapra/aset/' . $aset->id;

        $renderer = new ImageRenderer(
            new RendererStyle(180, 1),
            new SvgImageBackEnd()
        );
        $writer = new Writer($renderer);
        $qrSvg = $writer->writeString($qrContent);

        return [
            'id' => $aset->id,
            'kode_aset' => $aset->kode_aset,
            'nama' => $aset->nama,
            'merk' => $aset->merk,
            'model' => $aset->model,
            'serial_number' => $aset->serial_number,
            'kategori' => $aset->kategori?->nama,
            'ruangan_id' => $aset->ruangan_id,
            'lokasi_ruangan' => $aset->ruangan?->nama,
            'lokasi_gedung' => $aset->ruangan?->gedung?->nama,
            'tanggal_perolehan' => $aset->tanggal_perolehan?->format('Y-m-d'),
            'kondisi' => $aset->kondisi,
            'status' => $aset->status,
            'qr_content' => $qrContent,
            'qr_code_svg' => $qrSvg,
            'instansi' => config('app.name', 'SISTEM SARANA & PRASARANA KAMPUS'),
        ];
    }

    /**
     * Generate metadata label barcode & QR code untuk sekumpulan aset fisik (batch).
     */
    public function generateBatchLabelData(array $asetIds): array
    {
        $asets = Aset::with(['kategori', 'ruangan.gedung'])
            ->whereIn('id', $asetIds)
            ->get();

        return $asets->map(fn (Aset $aset) => $this->generateLabelData($aset))->values()->all();
    }

    /**
     * Memposting jurnal penyusutan aset ke Jurnal Umum SIKEU.
     */
    public function postJurnalPenyusutan(
        Aset $aset,
        int $tahun,
        int $userId,
        ?string $catatan = null
    ): RiwayatPenyusutanAset {
        return DB::transaction(function () use ($aset, $tahun, $userId, $catatan) {
            // 1. Cek apakah sudah pernah diposting untuk periode tahun ini
            $existing = RiwayatPenyusutanAset::where('aset_id', $aset->id)
                ->where('periode_tahun', $tahun)
                ->first();
            if ($existing) {
                throw new \InvalidArgumentException("Aset [{$aset->kode_aset}] {$aset->nama} sudah diposting jurnal penyusutannya untuk periode tahun {$tahun}.");
            }

            // 2. Hitung beban penyusutan
            $aset->loadMissing('kategori');
            $hargaPerolehan = (float) $aset->harga_perolehan;
            $tarifPenyusutan = $aset->kategori?->tarif_penyusutan_persen ? (float) $aset->kategori->tarif_penyusutan_persen : 0;

            if ($tarifPenyusutan <= 0) {
                throw new \InvalidArgumentException("Kategori aset [{$aset->kategori?->nama}] tidak memiliki persentase tarif penyusutan.");
            }

            $bebanPenyusutanTahun = round($hargaPerolehan * ($tarifPenyusutan / 100), 2);
            if ($bebanPenyusutanTahun <= 0) {
                throw new \InvalidArgumentException("Nilai beban penyusutan tahunan bernilai nol.");
            }

            // Hitung akumulasi penyusutan yang sudah ada di database
            $totalSusutSebelumnya = (float) RiwayatPenyusutanAset::where('aset_id', $aset->id)->sum('beban_penyusutan');
            $nilaiBukuSebelum = max(0, $hargaPerolehan - $totalSusutSebelumnya);

            if ($nilaiBukuSebelum <= 0) {
                throw new \InvalidArgumentException("Nilai buku aset [{$aset->kode_aset}] sudah nol (telah disusutkan penuh).");
            }

            // Beban tidak boleh melebihi sisa nilai buku
            $bebanPenyusutan = min($nilaiBukuSebelum, $bebanPenyusutanTahun);
            $nilaiBukuSetelah = max(0, $nilaiBukuSebelum - $bebanPenyusutan);

            // 3. Posting Jurnal ke SIKEU
            $keterangan = "Penyusutan Aset {$aset->kode_aset} - {$aset->nama} (Tahun {$tahun})";
            $jurnal = JurnalSikeuService::jurnalPenyusutanAset($aset->id, $bebanPenyusutan, $keterangan);

            // 4. Catat riwayat penyusutan di SINAPRA
            $riwayat = RiwayatPenyusutanAset::create([
                'aset_id' => $aset->id,
                'jurnal_umum_id' => $jurnal->id,
                'periode_tahun' => $tahun,
                'nilai_perolehan' => $hargaPerolehan,
                'persentase_penyusutan' => $tarifPenyusutan,
                'beban_penyusutan' => $bebanPenyusutan,
                'nilai_buku_setelah' => $nilaiBukuSetelah,
                'tanggal_posting' => now()->toDateString(),
                'catatan' => $catatan,
                'diposting_oleh' => $userId,
            ]);

            // 5. Update estimasi nilai buku pada aset fisik
            $aset->update(['nilai_buku' => $nilaiBukuSetelah]);

            AuditLogService::record(
                module: 'SINAPRA',
                action: 'post_penyusutan',
                tableName: 'sinapra_riwayat_penyusutan_aset',
                recordId: $riwayat->id,
                newValues: $riwayat->toArray()
            );

            return $riwayat->load(['jurnalUmum', 'poster']);
        });
    }

    /**
     * Mengambil daftar riwayat penyusutan untuk aset tertentu.
     */
    public function getRiwayatPenyusutan(Aset $aset)
    {
        return RiwayatPenyusutanAset::where('aset_id', $aset->id)
            ->with(['jurnalUmum', 'poster'])
            ->orderBy('periode_tahun', 'desc')
            ->get();
    }
}
