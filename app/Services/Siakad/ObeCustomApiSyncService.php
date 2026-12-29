<?php

namespace App\Services\Siakad;

use App\Models\Siakad\BahanKajian;
use App\Models\Siakad\Cpl;
use App\Models\Siakad\Cpmk;
use App\Models\Siakad\CpmkProdi;
use App\Models\Siakad\JenisCpl;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\ObeRubrik;
use App\Models\Siakad\ObeRubrikKriteria;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\ProfesiKarir;
use App\Models\Siakad\ProfilLulusan;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\Rps;
use App\Models\Siakad\RpsMingguan;
use App\Models\Siakad\RpsReferensi;
use App\Models\Siakad\SubCpmk;
use App\Models\Siakad\RumpunMataKuliah;
use App\Services\Siakad\Concerns\FetchesLegacySiakadApi;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sinkronisasi master OBE dari custom API. Kontrak payload ditetapkan oleh sistem ini
 * (lihat docs/api/IAM/IamApiIntegrationController.md); sistem sumber menyesuaikan.
 *
 * Setiap handler publik menerima opsi: url, token, auth_scheme, preview, per_page, max_pages.
 */
class ObeCustomApiSyncService
{
    use FetchesLegacySiakadApi;

    public const AUDIT_MODULE = 'SIAKAD';

    /** Rumpun MK: identitas dari source_id (stabil) atau kode_rumpun (unik global). */
    public function syncRumpunMk(array $options = []): array
    {
        return $this->runSync($options, 'rumpun mata kuliah (OBE)', 'rumpun MK', 'source_id', 'kode_rumpun',
            fn (mixed $item, array &$summary, bool $preview) => $this->persistRumpunMk($item, $summary, $preview));
    }

    /** Jenis CPL (aspek SN-Dikti): identitas dari source_id (stabil) atau kode_jenis (unik global). */
    public function syncJenisCpl(array $options = []): array
    {
        return $this->runSync($options, 'jenis CPL (OBE)', 'jenis CPL', 'source_id', 'kode_jenis',
            fn (mixed $item, array &$summary, bool $preview) => $this->persistJenisCpl($item, $summary, $preview));
    }

    /** Profil Lulusan: prodi wajib; identitas source_id (stabil) atau kode_pl (unik per prodi). */
    public function syncProfilLulusan(array $options = []): array
    {
        return $this->runSync($options, 'profil lulusan (OBE)', 'profil lulusan', 'source_id', 'kode_pl',
            fn (mixed $item, array &$summary, bool $preview) => $this->persistProfilLulusan($item, $summary, $preview));
    }

    /** Profesi / Prospek Karir: tanpa kode; identitas source_id (stabil) atau nama dalam prodi yang sama. */
    public function syncProfesiKarir(array $options = []): array
    {
        return $this->runSync($options, 'profesi/prospek karir (OBE)', 'profesi karir', 'source_id', 'nama',
            fn (mixed $item, array &$summary, bool $preview) => $this->persistProfesiKarir($item, $summary, $preview));
    }

    /** CPL: prodi wajib; identitas source_id (stabil) atau kode_cpl (unik per prodi). */
    public function syncCpl(array $options = []): array
    {
        return $this->runSync($options, 'perumusan CPL (OBE)', 'CPL', 'source_id', 'kode_cpl',
            fn (mixed $item, array &$summary, bool $preview) => $this->persistCpl($item, $summary, $preview));
    }

    public function syncBahanKajian(array $options = []): array
    {
        return $this->runSync($options, 'perumusan Bahan Kajian (OBE)', 'Bahan Kajian', 'source_id', 'kode_bk',
            fn (mixed $item, array &$summary, bool $preview) => $this->persistBahanKajian($item, $summary, $preview));
    }

    /** Pemetaan CPL-Bahan Kajian: satu baris = satu tautan (pivot). Hanya menambah, tidak pernah melepas tautan. */
    public function syncPemetaanCplBk(array $options = []): array
    {
        return $this->runSync($options, 'pemetaan CPL-Bahan Kajian (OBE)', 'Pemetaan CPL-BK', 'bk_source_id', 'kode_bk',
            fn (mixed $item, array &$summary, bool $preview) => $this->persistPemetaanCplBk($item, $summary, $preview));
    }

    /** Pemetaan BK-Mata Kuliah: satu baris = satu tautan (pivot). Hanya menambah, tidak pernah melepas tautan. */
    public function syncPemetaanBkMk(array $options = []): array
    {
        return $this->runSync($options, 'pemetaan BK-Mata Kuliah (OBE)', 'Pemetaan BK-MK', 'bk_source_id', 'kode_bk',
            fn (mixed $item, array &$summary, bool $preview) => $this->persistPemetaanBkMk($item, $summary, $preview));
    }

    /** Pemetaan CPL-Mata Kuliah: satu baris = satu tautan (pivot). Hanya menambah, tidak pernah melepas tautan. */
    public function syncPemetaanCplMk(array $options = []): array
    {
        return $this->runSync($options, 'pemetaan CPL-Mata Kuliah (OBE)', 'Pemetaan CPL-MK', 'cpl_source_id', 'kode_cpl',
            fn (mixed $item, array &$summary, bool $preview) => $this->persistPemetaanCplMk($item, $summary, $preview));
    }

    /** Rumusan CPMK program studi: terikat satu kurikulum dan satu CPL. */
    public function syncCpmkProdi(array $options = []): array
    {
        // CPMK yang sudah diproses pada run ini => CPL-nya, untuk menolak CPMK yang dikirim dengan dua CPL.
        $seen = [];

        return $this->runSync($options, 'rumusan CPMK (OBE)', 'CPMK', 'source_id', 'kode_cpmk',
            function (mixed $item, array &$summary, bool $preview) use (&$seen): void {
                $this->persistCpmkProdi($item, $summary, $preview, $seen);
            });
    }

    /** Pemetaan CPL-CPMK-MK: tautan CPMK ke Mata Kuliah (CPL melekat pada CPMK). Hanya menambah. */
    public function syncPemetaanCpmkMk(array $options = []): array
    {
        return $this->runSync($options, 'pemetaan CPL-CPMK-MK (OBE)', 'pemetaan CPMK-MK', 'cpmk_source_id', 'kode_cpmk',
            fn (mixed $item, array &$summary, bool $preview) => $this->persistPemetaanCpmkMk($item, $summary, $preview));
    }

    public function syncRpsJenisPembelajaran(array $options = []): array
    {
        return $this->syncRpsReferensi('jenis_pembelajaran', 'Jenis Pembelajaran RPS', $options);
    }

    public function syncRpsBentuk(array $options = []): array
    {
        return $this->syncRpsReferensi('bentuk', 'Bentuk Pembelajaran RPS', $options);
    }

    public function syncRpsMetode(array $options = []): array
    {
        return $this->syncRpsReferensi('metode', 'Metode Pembelajaran RPS', $options);
    }

    public function syncRpsKriteria(array $options = []): array
    {
        return $this->syncRpsReferensi('kriteria', 'Kriteria Penilaian RPS', $options);
    }

    public function syncRpsKomponen(array $options = []): array
    {
        return $this->syncRpsReferensi('komponen', 'Komponen Evaluasi RPS', $options);
    }

    /** Referensi RPS: satu tabel, dibedakan kolom `tipe`. Tanpa prodi berarti berlaku untuk semua prodi. */
    private function syncRpsReferensi(string $tipe, string $label, array $options): array
    {
        return $this->runSync($options, "{$label} (OBE)", $label, 'source_id', 'kode',
            fn (mixed $item, array &$summary, bool $preview) => $this->persistRpsReferensi($tipe, $item, $summary, $preview));
    }

    /** Kelola Dokumen RPS: dokumen per mata kuliah beserta rencana pertemuan mingguannya. */
    public function syncRpsDokumen(array $options = []): array
    {
        return $this->runSync($options, 'dokumen RPS (OBE)', 'RPS', 'source_id', 'kode_rps',
            function (mixed $item, array &$summary, bool $preview): void {
                // Isi RPS saling merujuk (CPMK -> Sub-CPMK -> minggu), jadi pratinjau menulis lalu membatalkannya.
                if (!$preview) {
                    $this->persistRpsDokumen($item, $summary);
                    return;
                }
                DB::beginTransaction();
                try {
                    $this->persistRpsDokumen($item, $summary);
                } finally {
                    DB::rollBack();
                }
            });
    }

    /** Pemetaan CPL-Profil Lulusan: satu baris = satu tautan (pivot). Hanya menambah, tidak pernah melepas tautan. */
    public function syncPemetaanCplPl(array $options = []): array
    {
        return $this->runSync($options, 'pemetaan CPL-Profil Lulusan (OBE)', 'pemetaan CPL-PL', 'pl_source_id', 'kode_pl',
            fn (mixed $item, array &$summary, bool $preview) => $this->persistPemetaanCplPl($item, $summary, $preview));
    }

    /**
     * Kerangka bersama: tarik halaman, jalankan $persist per baris dalam savepoint
     * (satu baris gagal tidak membatalkan baris lain).
     */
    private function runSync(array $options, string $errorContext, string $logLabel, string $sourceKey, string $kodeKey, callable $persist): array
    {
        $preview = filter_var($options['preview'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $summary = $this->initSummary((string) ($options['url'] ?? ''), $preview);

        $pageInfo = $this->fetchPaginatedFromLegacyApi($options, $errorContext, function (array $items) use (&$summary, $preview, $persist, $logLabel, $sourceKey, $kodeKey): void {
            foreach ($items as $index => $item) {
                $ref = is_array($item) ? ($item[$sourceKey] ?? $item[$kodeKey] ?? "#{$index}") : "#{$index}";
                try {
                    DB::transaction(function () use ($persist, $item, &$summary, $preview): void {
                        $persist($item, $summary, $preview);
                    });
                } catch (\Throwable $e) {
                    $summary['failed']++;
                    $summary['skip_reasons']['row_failed'] = ($summary['skip_reasons']['row_failed'] ?? 0) + 1;
                    Log::warning("Sync {$logLabel}: baris gagal", ['ref' => (string) $ref, 'error_class' => $e::class]);
                }
            }
            // Laporan progres per halaman (dipakai job queue); tanpa callback tidak ada efek.
            if (isset($options['on_progress']) && is_callable($options['on_progress'])) {
                ($options['on_progress'])($summary);
            }
        });

        $summary['fetched'] = $pageInfo['fetched'];
        $summary['pages'] = $pageInfo['pages'];

        return $summary;
    }

    private function persistRumpunMk(mixed $item, array &$summary, bool $preview): void
    {
        $identity = $this->validateIdentity($item, 'nama_rumpun', 'kode_rumpun', $summary);
        if ($identity === null) {
            return;
        }
        [$sourceId, $kode, $nama, $ref] = $identity;

        $prodi = $this->resolveProdiFromRow($item, $summary, $ref);
        if ($prodi === false) {
            return;
        }

        $found = $this->findLocalModel(RumpunMataKuliah::class, 'kode_rumpun', 'Rumpun', $sourceId, $kode, $summary, $ref);
        if ($found === false) {
            return;
        }

        $attributes = ['nama_rumpun' => $nama, 'program_studi_id' => $prodi];
        $this->applyCommonAttributes($attributes, $item, $sourceId, 'kode_rumpun', $kode);

        // Koordinator via NIDN: tidak ketemu = diabaikan + peringatan (baris tetap disimpan).
        $nidn = $this->cleanString($item['nidn_koordinator'] ?? null);
        if ($nidn !== null) {
            $dosenId = $this->resolveDosenByNomor($nidn);
            // NIDN tidak dikenal: koordinator yang sudah ada dibiarkan, hanya diberi peringatan.
            if ($dosenId === null) {
                $summary['skip_reasons']['peringatan_koordinator_tidak_ditemukan'] = ($summary['skip_reasons']['peringatan_koordinator_tidak_ditemukan'] ?? 0) + 1;
            } else {
                $attributes['dosen_koordinator_id'] = $dosenId;
            }
        } elseif (array_key_exists('nidn_koordinator', $item)) {
            $attributes['dosen_koordinator_id'] = null;
        }

        $this->upsert(RumpunMataKuliah::class, $found, $attributes, $kode, 'kode_rumpun', 'rumpun', $summary, $preview, $ref);
    }

    private function persistJenisCpl(mixed $item, array &$summary, bool $preview): void
    {
        $identity = $this->validateIdentity($item, 'nama_jenis', 'kode_jenis', $summary);
        if ($identity === null) {
            return;
        }
        [$sourceId, $kode, $nama, $ref] = $identity;

        // urutan: bilangan bulat >= 0 bila dikirim; selain itu baris dilewati (tidak ditebak).
        $urutan = $this->parseUrutan($item, $summary, $ref);
        if ($urutan === false) {
            return;
        }

        $prodi = $this->resolveProdiFromRow($item, $summary, $ref);
        if ($prodi === false) {
            return;
        }

        $found = $this->findLocalModel(JenisCpl::class, 'kode_jenis', 'Jenis CPL', $sourceId, $kode, $summary, $ref);
        if ($found === false) {
            return;
        }

        $attributes = ['nama_jenis' => $nama, 'program_studi_id' => $prodi];
        if ($urutan !== null) {
            $attributes['urutan'] = $urutan;
        }
        $this->applyCommonAttributes($attributes, $item, $sourceId, 'kode_jenis', $kode);

        $this->upsert(JenisCpl::class, $found, $attributes, $kode, 'kode_jenis', 'jenis CPL', $summary, $preview, $ref);
    }

    private function persistProfilLulusan(mixed $item, array &$summary, bool $preview): void
    {
        $identity = $this->validateIdentity($item, 'nama', 'kode_pl', $summary, 255);
        if ($identity === null) {
            return;
        }
        [$sourceId, $kode, $nama, $ref] = $identity;

        $urutan = $this->parseUrutan($item, $summary, $ref);
        if ($urutan === false) {
            return;
        }

        // Prodi wajib untuk Profil Lulusan (kolom tidak boleh null).
        $prodi = $this->resolveProdiFromRow($item, $summary, $ref);
        if ($prodi === false) {
            return;
        }
        if ($prodi === null) {
            $this->recordSkip($summary, 'prodi_kosong', 'kode_prodi atau id_feeder_prodi wajib diisi untuk profil lulusan.', $ref);
            return;
        }

        // Kurikulum opsional: dicari berdasarkan kode di dalam prodi yang sama; terisi tapi tidak ketemu = dilewati.
        $kurikulumId = $this->resolveKurikulumFromRow($item, $prodi, $summary, $ref);
        if ($kurikulumId === false) {
            return;
        }

        $found = $this->findLocalModel(ProfilLulusan::class, 'kode_pl', 'Profil Lulusan', $sourceId, $kode, $summary, $ref, ['program_studi_id' => $prodi]);
        if ($found === false) {
            return;
        }

        $attributes = ['nama' => $nama, 'program_studi_id' => $prodi];
        if ($sourceId !== null) {
            $attributes['source_id'] = $sourceId;
        }
        if ($kode !== null) {
            $attributes['kode_pl'] = $kode;
        }
        if ($urutan !== null) {
            $attributes['urutan'] = $urutan;
        }
        if ($this->kurikulumKeySent($item)) {
            $attributes['kurikulum_id'] = $kurikulumId;
        }
        // Kolom deskripsi NOT NULL: kosong disimpan sebagai string kosong.
        if (array_key_exists('deskripsi', $item)) {
            $attributes['deskripsi'] = $this->cleanString($item['deskripsi']) ?? '';
        } elseif ($found === null) {
            $attributes['deskripsi'] = '';
        }

        $this->upsert(ProfilLulusan::class, $found, $attributes, $kode, 'kode_pl', 'profil lulusan', $summary, $preview, $ref, false);
    }

    private function persistProfesiKarir(mixed $item, array &$summary, bool $preview): void
    {
        if (!is_array($item)) {
            $this->recordSkip($summary, 'invalid_row', 'Item bukan object.');
            return;
        }
        $sourceId = $this->cleanString($item['source_id'] ?? null);
        $nama = $this->cleanString($item['nama'] ?? null);
        $ref = $sourceId ?? $nama;

        if ($nama === null) {
            $this->recordSkip($summary, 'nama_kosong', 'nama wajib diisi.', $ref);
            return;
        }
        $sumber = array_key_exists('sumber', $item) ? $this->cleanString($item['sumber']) : null;
        if (mb_strlen($nama) > 255 || ($sourceId !== null && mb_strlen($sourceId) > 100) || ($sumber !== null && mb_strlen($sumber) > 255)) {
            $this->recordSkip($summary, 'terlalu_panjang', 'Panjang field melebihi batas (nama 255, sumber 255, source_id 100).', $ref);
            return;
        }

        $prodi = $this->resolveProdiFromRow($item, $summary, $ref);
        if ($prodi === false) {
            return;
        }

        // Cari: source_id dulu; tanpa itu, cocokkan nama (tanpa beda huruf besar/kecil) pada prodi yang sama.
        $model = $sourceId !== null ? ProfesiKarir::withTrashed()->where('source_id', $sourceId)->first() : null;
        if ($model === null) {
            $candidates = ProfesiKarir::withTrashed()
                ->where('program_studi_id', $prodi)
                ->whereRaw('LOWER(nama) = ?', [mb_strtolower($nama)])
                ->get();
            if ($candidates->count() > 1) {
                $this->recordSkip($summary, 'nama_ambigu', 'Lebih dari satu profesi bernama sama pada prodi ini; tidak ditebak.', $ref);
                return;
            }
            $model = $candidates->first();
            if ($model !== null && $model->source_id !== null && $sourceId !== null && $model->source_id !== $sourceId) {
                $this->recordSkip($summary, 'nama_bentrok', 'Nama sudah dipakai profesi lain dari sumber berbeda.', $ref);
                return;
            }
        }
        if ($model !== null && $model->trashed()) {
            $this->recordSkip($summary, 'dihapus_lokal', 'Profesi sudah dihapus di sistem ini; tidak dipulihkan otomatis.', $ref);
            return;
        }

        $attributes = ['nama' => $nama, 'program_studi_id' => $prodi];
        if ($sourceId !== null) {
            $attributes['source_id'] = $sourceId;
        }
        if (array_key_exists('sumber', $item)) {
            $attributes['sumber'] = $sumber;
        }
        if (array_key_exists('is_active', $item) && $item['is_active'] !== null) {
            $attributes['is_active'] = filter_var($item['is_active'], FILTER_VALIDATE_BOOLEAN);
        }

        // Kunci kode tidak ada: kirim nama sebagai "kode" agar jalur create tidak ditolak.
        $this->upsert(ProfesiKarir::class, $model, $attributes, $nama, 'nama', 'profesi karir', $summary, $preview, $ref);
    }

    private function persistCpl(mixed $item, array &$summary, bool $preview): void
    {
        if (!is_array($item)) {
            $this->recordSkip($summary, 'invalid_row', 'Item bukan object.');
            return;
        }
        $sourceId = $this->cleanString($item['source_id'] ?? null);
        $kode = $this->cleanString($item['kode_cpl'] ?? null);
        $ref = $sourceId ?? $kode;

        if ($sourceId === null && $kode === null) {
            $this->recordSkip($summary, 'identitas_kosong', 'source_id atau kode_cpl wajib diisi.');
            return;
        }
        if (($kode !== null && mb_strlen($kode) > 50) || ($sourceId !== null && mb_strlen($sourceId) > 100)) {
            $this->recordSkip($summary, 'terlalu_panjang', 'Panjang field melebihi batas (kode 50, source_id 100).', $ref);
            return;
        }

        // Prodi wajib (kolom tidak boleh null).
        $prodi = $this->resolveProdiFromRow($item, $summary, $ref);
        if ($prodi === false) {
            return;
        }
        if ($prodi === null) {
            $this->recordSkip($summary, 'prodi_kosong', 'kode_prodi atau id_feeder_prodi wajib diisi untuk CPL.', $ref);
            return;
        }

        $kurikulumId = $this->resolveKurikulumFromRow($item, $prodi, $summary, $ref);
        if ($kurikulumId === false) {
            return;
        }

        // kategori: nilai harus terdaftar di master referensi kategori_cpl (Zero Hardcode).
        $kategori = null;
        if (array_key_exists('kategori', $item)) {
            $kategori = $this->cleanString($item['kategori']);
            $valid = $kategori !== null && DB::table('spmb_master_referensi')
                ->where('modul', 'siakad')->where('tipe', 'kategori_cpl')->where('kode', $kategori)->where('is_active', true)->exists();
            if (!$valid) {
                $this->recordSkip($summary, 'kategori_tidak_valid', 'kategori tidak terdaftar di master referensi kategori_cpl.', $ref);
                return;
            }
        }

        // Jenis CPL via kode_jenis (master Jenis CPL harus sudah ada); terisi tapi tidak ketemu = dilewati.
        $jenisId = null;
        $jenisSent = array_key_exists('kode_jenis', $item);
        $kodeJenis = $this->cleanString($item['kode_jenis'] ?? null);
        if ($kodeJenis !== null) {
            $jenisId = JenisCpl::query()->where('kode_jenis', $kodeJenis)->value('id');
            if ($jenisId === null) {
                $this->recordSkip($summary, 'jenis_cpl_tidak_ditemukan', 'kode_jenis tidak ditemukan di master Jenis CPL (sinkronkan Jenis CPL lebih dulu).', $ref);
                return;
            }
        }

        // jenis_list: array string maks 50 karakter.
        $jenisList = null;
        $jenisListSent = array_key_exists('jenis_list', $item);
        if ($jenisListSent && $item['jenis_list'] !== null) {
            $list = $item['jenis_list'];
            if (!is_array($list) || !array_is_list($list) || collect($list)->contains(fn ($v) => !is_string($v) || mb_strlen($v) > 50)) {
                $this->recordSkip($summary, 'jenis_list_tidak_valid', 'jenis_list harus array string (maks 50 karakter per item).', $ref);
                return;
            }
            $jenisList = array_values($list);
        }

        $deskripsi = array_key_exists('deskripsi', $item) ? $this->cleanString($item['deskripsi']) : null;
        if (array_key_exists('deskripsi', $item) && $deskripsi === null) {
            $this->recordSkip($summary, 'deskripsi_kosong', 'deskripsi tidak boleh kosong.', $ref);
            return;
        }

        $found = $this->findLocalModel(Cpl::class, 'kode_cpl', 'CPL', $sourceId, $kode, $summary, $ref, ['program_studi_id' => $prodi]);
        if ($found === false) {
            return;
        }
        if ($found === null && ($kategori === null || $deskripsi === null)) {
            $this->recordSkip($summary, $kategori === null ? 'kategori_kosong' : 'deskripsi_kosong', 'kategori dan deskripsi wajib untuk CPL baru.', $ref);
            return;
        }

        $attributes = ['program_studi_id' => $prodi];
        if ($sourceId !== null) {
            $attributes['source_id'] = $sourceId;
        }
        if ($kode !== null) {
            $attributes['kode_cpl'] = $kode;
        }
        if ($kategori !== null) {
            $attributes['kategori'] = $kategori;
        }
        if ($deskripsi !== null) {
            $attributes['deskripsi'] = $deskripsi;
        }
        if ($this->kurikulumKeySent($item)) {
            $attributes['kurikulum_id'] = $kurikulumId;
        }
        if ($jenisSent) {
            $attributes['jenis_cpl_id'] = $jenisId;
        }
        if ($jenisListSent) {
            $attributes['jenis_list'] = $jenisList;
        }
        if (array_key_exists('is_active', $item) && $item['is_active'] !== null) {
            $attributes['is_active'] = filter_var($item['is_active'], FILTER_VALIDATE_BOOLEAN);
        }

        $this->upsert(Cpl::class, $found, $attributes, $kode, 'kode_cpl', 'CPL', $summary, $preview, $ref);
    }

    private function persistBahanKajian(mixed $item, array &$summary, bool $preview): void
    {
        $identity = $this->validateIdentity($item, 'nama_bk', 'kode_bk', $summary, 255);
        if ($identity === null) {
            return;
        }
        [$sourceId, $kode, $nama, $ref] = $identity;

        // Prodi wajib (kolom tidak boleh null).
        $prodi = $this->resolveProdiFromRow($item, $summary, $ref);
        if ($prodi === false) {
            return;
        }
        if ($prodi === null) {
            $this->recordSkip($summary, 'prodi_kosong', 'kode_prodi atau id_feeder_prodi wajib diisi untuk bahan kajian.', $ref);
            return;
        }

        $kurikulumId = $this->resolveKurikulumFromRow($item, $prodi, $summary, $ref);
        if ($kurikulumId === false) {
            return;
        }

        $found = $this->findLocalModel(BahanKajian::class, 'kode_bk', 'Bahan Kajian', $sourceId, $kode, $summary, $ref, ['program_studi_id' => $prodi]);
        if ($found === false) {
            return;
        }

        $attributes = ['program_studi_id' => $prodi, 'nama_bk' => $nama];
        if ($sourceId !== null) {
            $attributes['source_id'] = $sourceId;
        }
        if ($kode !== null) {
            $attributes['kode_bk'] = $kode;
        }
        if ($this->kurikulumKeySent($item)) {
            $attributes['kurikulum_id'] = $kurikulumId;
        }
        if (array_key_exists('deskripsi', $item)) {
            $attributes['deskripsi'] = $this->cleanString($item['deskripsi']);
        }

        // Koordinator via NIDN: tidak ketemu = diabaikan + peringatan (baris tetap disimpan).
        $nidn = $this->cleanString($item['nidn_koordinator'] ?? null);
        if ($nidn !== null) {
            $dosenId = $this->resolveDosenByNomor($nidn);
            // NIDN tidak dikenal: koordinator yang sudah ada dibiarkan, hanya diberi peringatan.
            if ($dosenId === null) {
                $summary['skip_reasons']['peringatan_koordinator_tidak_ditemukan'] = ($summary['skip_reasons']['peringatan_koordinator_tidak_ditemukan'] ?? 0) + 1;
            } else {
                $attributes['koordinator_id'] = $dosenId;
            }
        } elseif (array_key_exists('nidn_koordinator', $item)) {
            $attributes['koordinator_id'] = null;
        }

        $this->upsert(BahanKajian::class, $found, $attributes, $kode, 'kode_bk', 'bahan kajian', $summary, $preview, $ref, false);
    }

    private function persistPemetaanCplPl(mixed $item, array &$summary, bool $preview): void
    {
        if (!is_array($item)) {
            $this->recordSkip($summary, 'invalid_row', 'Item bukan object.');
            return;
        }
        $plSource = $this->cleanString($item['pl_source_id'] ?? null);
        $kodePl = $this->cleanString($item['kode_pl'] ?? null);
        $cplSource = $this->cleanString($item['cpl_source_id'] ?? null);
        $kodeCpl = $this->cleanString($item['kode_cpl'] ?? null);
        $ref = ($plSource ?? $kodePl ?? '?') . ' -> ' . ($cplSource ?? $kodeCpl ?? '?');

        if ($plSource === null && $kodePl === null) {
            $this->recordSkip($summary, 'pl_identitas_kosong', 'pl_source_id atau kode_pl wajib diisi.', $ref);
            return;
        }
        if ($cplSource === null && $kodeCpl === null) {
            $this->recordSkip($summary, 'cpl_identitas_kosong', 'cpl_source_id atau kode_cpl wajib diisi.', $ref);
            return;
        }

        // Prodi: dipakai untuk membatasi pencarian berdasarkan kode; wajib bila salah satu sisi hanya punya kode.
        $prodi = $this->resolveProdiFromRow($item, $summary, $ref);
        if ($prodi === false) {
            return;
        }
        if ($prodi === null && ($plSource === null || $cplSource === null)) {
            $this->recordSkip($summary, 'prodi_kosong', 'kode_prodi atau id_feeder_prodi wajib diisi bila PL/CPL diidentifikasi lewat kode.', $ref);
            return;
        }

        $pl = $this->findActiveBySourceOrKode(ProfilLulusan::class, 'kode_pl', $plSource, $kodePl, $prodi);
        if ($pl === null) {
            $this->recordSkip($summary, 'pl_tidak_ditemukan', 'Profil Lulusan tidak ditemukan (sinkronkan Profil Lulusan lebih dulu).', $ref);
            return;
        }
        $cpl = $this->findActiveBySourceOrKode(Cpl::class, 'kode_cpl', $cplSource, $kodeCpl, $prodi);
        if ($cpl === null) {
            $this->recordSkip($summary, 'cpl_tidak_ditemukan', 'CPL tidak ditemukan (sinkronkan CPL lebih dulu).', $ref);
            return;
        }
        if ((int) $pl->program_studi_id !== (int) $cpl->program_studi_id) {
            $this->recordSkip($summary, 'beda_prodi', 'Profil Lulusan dan CPL berasal dari program studi berbeda.', $ref);
            return;
        }

        $exists = DB::table('siakad_profil_lulusan_cpl')->where('profil_lulusan_id', $pl->id)->where('cpl_id', $cpl->id)->exists();
        if ($exists) {
            $this->recordSkip($summary, 'tidak_berubah', 'Tautan sudah ada.', $ref);
            return;
        }
        if (!$preview) {
            DB::table('siakad_profil_lulusan_cpl')->insert([
                'profil_lulusan_id' => $pl->id,
                'cpl_id' => $cpl->id,
                'created_at' => now(),
            ]);
        }
        $summary['created']++;
    }

    private function persistPemetaanCplBk(mixed $item, array &$summary, bool $preview): void
    {
        if (!is_array($item)) {
            $this->recordSkip($summary, 'invalid_row', 'Item bukan object.');
            return;
        }
        $bkSource = $this->cleanString($item['bk_source_id'] ?? null);
        $kodeBk = $this->cleanString($item['kode_bk'] ?? null);
        $cplSource = $this->cleanString($item['cpl_source_id'] ?? null);
        $kodeCpl = $this->cleanString($item['kode_cpl'] ?? null);
        $ref = ($bkSource ?? $kodeBk ?? '?') . ' -> ' . ($cplSource ?? $kodeCpl ?? '?');

        if ($bkSource === null && $kodeBk === null) {
            $this->recordSkip($summary, 'bk_identitas_kosong', 'bk_source_id atau kode_bk wajib diisi.', $ref);
            return;
        }
        if ($cplSource === null && $kodeCpl === null) {
            $this->recordSkip($summary, 'cpl_identitas_kosong', 'cpl_source_id atau kode_cpl wajib diisi.', $ref);
            return;
        }

        // Prodi: dipakai untuk membatasi pencarian berdasarkan kode; wajib bila salah satu sisi hanya punya kode.
        $prodi = $this->resolveProdiFromRow($item, $summary, $ref);
        if ($prodi === false) {
            return;
        }
        if ($prodi === null && ($bkSource === null || $cplSource === null)) {
            $this->recordSkip($summary, 'prodi_kosong', 'kode_prodi atau id_feeder_prodi wajib diisi bila BK/CPL diidentifikasi lewat kode.', $ref);
            return;
        }

        $bk = $this->findActiveBySourceOrKode(BahanKajian::class, 'kode_bk', $bkSource, $kodeBk, $prodi);
        if ($bk === null) {
            $this->recordSkip($summary, 'bk_tidak_ditemukan', 'Bahan Kajian tidak ditemukan (sinkronkan Bahan Kajian lebih dulu).', $ref);
            return;
        }
        $cpl = $this->findActiveBySourceOrKode(Cpl::class, 'kode_cpl', $cplSource, $kodeCpl, $prodi);
        if ($cpl === null) {
            $this->recordSkip($summary, 'cpl_tidak_ditemukan', 'CPL tidak ditemukan (sinkronkan CPL lebih dulu).', $ref);
            return;
        }
        if ((int) $bk->program_studi_id !== (int) $cpl->program_studi_id) {
            $this->recordSkip($summary, 'beda_prodi', 'Bahan Kajian dan CPL berasal dari program studi berbeda.', $ref);
            return;
        }

        $exists = DB::table('siakad_cpl_bahan_kajian')->where('bahan_kajian_id', $bk->id)->where('cpl_id', $cpl->id)->exists();
        if ($exists) {
            $this->recordSkip($summary, 'tidak_berubah', 'Tautan sudah ada.', $ref);
            return;
        }
        if (!$preview) {
            DB::table('siakad_cpl_bahan_kajian')->insert([
                'bahan_kajian_id' => $bk->id,
                'cpl_id' => $cpl->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $summary['created']++;
    }

    /**
     * MK dikenali lewat id_feeder_mk (UUID Feeder); tanpa itu lewat kode_mk di dalam satu kurikulum
     * (kurikulum dari baris, atau kurikulum milik BK), karena kode_mk berulang antar kurikulum.
     */
    private function persistPemetaanBkMk(mixed $item, array &$summary, bool $preview): void
    {
        if (!is_array($item)) {
            $this->recordSkip($summary, 'invalid_row', 'Item bukan object.');
            return;
        }
        $bkSource = $this->cleanString($item['bk_source_id'] ?? null);
        $kodeBk = $this->cleanString($item['kode_bk'] ?? null);
        $feederMk = $this->cleanString($item['id_feeder_mk'] ?? null);
        $kodeMk = $this->cleanString($item['kode_mk'] ?? null);
        $ref = ($bkSource ?? $kodeBk ?? '?') . ' -> ' . ($feederMk ?? $kodeMk ?? '?');

        if ($bkSource === null && $kodeBk === null) {
            $this->recordSkip($summary, 'bk_identitas_kosong', 'bk_source_id atau kode_bk wajib diisi.', $ref);
            return;
        }
        if ($feederMk === null && $kodeMk === null) {
            $this->recordSkip($summary, 'mk_identitas_kosong', 'id_feeder_mk atau kode_mk wajib diisi.', $ref);
            return;
        }

        $prodi = $this->resolveProdiFromRow($item, $summary, $ref);
        if ($prodi === false) {
            return;
        }
        if ($prodi === null && $bkSource === null) {
            $this->recordSkip($summary, 'prodi_kosong', 'kode_prodi atau id_feeder_prodi wajib diisi bila BK diidentifikasi lewat kode.', $ref);
            return;
        }

        $bk = $this->findActiveBySourceOrKode(BahanKajian::class, 'kode_bk', $bkSource, $kodeBk, $prodi);
        if ($bk === null) {
            $this->recordSkip($summary, 'bk_tidak_ditemukan', 'Bahan Kajian tidak ditemukan (sinkronkan Bahan Kajian lebih dulu).', $ref);
            return;
        }

        $mk = $this->resolveMkFromRow($item, $feederMk, $kodeMk, (int) $bk->program_studi_id, $bk->kurikulum_id, 'Bahan Kajian', $summary, $ref);
        if ($mk === null) {
            return;
        }

        if (DB::table('siakad_mata_kuliah_bahan_kajian')->where('mata_kuliah_id', $mk->id)->where('bahan_kajian_id', $bk->id)->exists()) {
            $this->recordSkip($summary, 'tidak_berubah', 'Tautan sudah ada.', $ref);
            return;
        }
        if (!$preview) {
            DB::table('siakad_mata_kuliah_bahan_kajian')->insert([
                'mata_kuliah_id' => $mk->id,
                'bahan_kajian_id' => $bk->id,
                'created_at' => now(),
            ]);
        }
        $summary['created']++;
    }

    private function persistPemetaanCplMk(mixed $item, array &$summary, bool $preview): void
    {
        if (!is_array($item)) {
            $this->recordSkip($summary, 'invalid_row', 'Item bukan object.');
            return;
        }
        $cplSource = $this->cleanString($item['cpl_source_id'] ?? null);
        $kodeCpl = $this->cleanString($item['kode_cpl'] ?? null);
        $feederMk = $this->cleanString($item['id_feeder_mk'] ?? null);
        $kodeMk = $this->cleanString($item['kode_mk'] ?? null);
        $ref = ($cplSource ?? $kodeCpl ?? '?') . ' -> ' . ($feederMk ?? $kodeMk ?? '?');

        if ($cplSource === null && $kodeCpl === null) {
            $this->recordSkip($summary, 'cpl_identitas_kosong', 'cpl_source_id atau kode_cpl wajib diisi.', $ref);
            return;
        }
        if ($feederMk === null && $kodeMk === null) {
            $this->recordSkip($summary, 'mk_identitas_kosong', 'id_feeder_mk atau kode_mk wajib diisi.', $ref);
            return;
        }

        $prodi = $this->resolveProdiFromRow($item, $summary, $ref);
        if ($prodi === false) {
            return;
        }
        if ($prodi === null && $cplSource === null) {
            $this->recordSkip($summary, 'prodi_kosong', 'kode_prodi atau id_feeder_prodi wajib diisi bila CPL diidentifikasi lewat kode.', $ref);
            return;
        }

        $cpl = $this->findActiveBySourceOrKode(Cpl::class, 'kode_cpl', $cplSource, $kodeCpl, $prodi);
        if ($cpl === null) {
            $this->recordSkip($summary, 'cpl_tidak_ditemukan', 'CPL tidak ditemukan (sinkronkan CPL lebih dulu).', $ref);
            return;
        }
        $mk = $this->resolveMkFromRow($item, $feederMk, $kodeMk, (int) $cpl->program_studi_id, $cpl->kurikulum_id, 'CPL', $summary, $ref);
        if ($mk === null) {
            return;
        }

        if (DB::table('siakad_mata_kuliah_cpl')->where('mata_kuliah_id', $mk->id)->where('cpl_id', $cpl->id)->exists()) {
            $this->recordSkip($summary, 'tidak_berubah', 'Tautan sudah ada.', $ref);
            return;
        }
        if (!$preview) {
            DB::table('siakad_mata_kuliah_cpl')->insert([
                'mata_kuliah_id' => $mk->id,
                'cpl_id' => $cpl->id,
                'created_at' => now(),
            ]);
        }
        $summary['created']++;
    }

    /**
     * MK untuk tautan pemetaan: id_feeder_mk (UUID Feeder), tanpa itu kode_mk di dalam satu kurikulum
     * (kurikulum dari baris, atau milik induk tautan). Prodi & kurikulum harus sama dengan induk.
     * Mengembalikan null bila baris dilewati (alasan sudah dicatat).
     */
    private function resolveMkFromRow(array $item, ?string $feederMk, ?string $kodeMk, int $prodiId, ?int $kurikulumInduk, string $induk, array &$summary, ?string $ref): ?MataKuliah
    {
        if ($feederMk !== null) {
            $mk = MataKuliah::query()->where('id_feeder', $feederMk)->first();
        } else {
            $kurikulumId = $this->resolveKurikulumFromRow($item, $prodiId, $summary, $ref);
            if ($kurikulumId === false) {
                return null;
            }
            $kurikulumId ??= $kurikulumInduk;
            if ($kurikulumId === null) {
                $this->recordSkip($summary, 'kurikulum_kosong', 'Kurikulum wajib diketahui bila MK diidentifikasi lewat kode_mk.', $ref);
                return null;
            }
            $mk = MataKuliah::query()->where('kurikulum_id', $kurikulumId)->where('kode_mk', $kodeMk)->first();
        }
        if ($mk === null) {
            $this->recordSkip($summary, 'mk_tidak_ditemukan', 'Mata Kuliah tidak ditemukan (sinkronkan Mata Kuliah dari PDDikti lebih dulu).', $ref);
            return null;
        }
        if ((int) Kurikulum::query()->whereKey($mk->kurikulum_id)->value('program_studi_id') !== $prodiId) {
            $this->recordSkip($summary, 'beda_prodi', "{$induk} dan Mata Kuliah berasal dari program studi berbeda.", $ref);
            return null;
        }
        if ($kurikulumInduk !== null && (int) $mk->kurikulum_id !== (int) $kurikulumInduk) {
            $this->recordSkip($summary, 'beda_kurikulum', "Mata Kuliah berada di kurikulum yang berbeda dari {$induk}.", $ref);
            return null;
        }

        return $mk;
    }

    private function persistCpmkProdi(mixed $item, array &$summary, bool $preview, array &$seen): void
    {
        if (!is_array($item)) {
            $this->recordSkip($summary, 'invalid_row', 'Item bukan object.');
            return;
        }
        $sourceId = $this->cleanString($item['source_id'] ?? null);
        $kode = $this->cleanString($item['kode_cpmk'] ?? null);
        $cplSource = $this->cleanString($item['cpl_source_id'] ?? null);
        $kodeCpl = $this->cleanString($item['kode_cpl'] ?? null);
        $ref = $sourceId ?? $kode;

        if ($sourceId === null && $kode === null) {
            $this->recordSkip($summary, 'identitas_kosong', 'source_id atau kode_cpmk wajib diisi.');
            return;
        }
        if (($kode !== null && mb_strlen($kode) > 50) || ($sourceId !== null && mb_strlen($sourceId) > 100)) {
            $this->recordSkip($summary, 'terlalu_panjang', 'Panjang field melebihi batas (kode 50, source_id 100).', $ref);
            return;
        }
        if ($cplSource === null && $kodeCpl === null) {
            $this->recordSkip($summary, 'cpl_identitas_kosong', 'cpl_source_id atau kode_cpl wajib diisi.', $ref);
            return;
        }

        $prodi = $this->resolveProdiFromRow($item, $summary, $ref);
        if ($prodi === false) {
            return;
        }
        if ($prodi === null && $cplSource === null) {
            $this->recordSkip($summary, 'prodi_kosong', 'kode_prodi atau id_feeder_prodi wajib diisi bila CPL diidentifikasi lewat kode.', $ref);
            return;
        }
        $cpl = $this->findActiveBySourceOrKode(Cpl::class, 'kode_cpl', $cplSource, $kodeCpl, $prodi);
        if ($cpl === null) {
            $this->recordSkip($summary, 'cpl_tidak_ditemukan', 'CPL tidak ditemukan (sinkronkan CPL lebih dulu).', $ref);
            return;
        }

        // Kurikulum: dari baris, atau milik CPL. Kolom wajib diisi dan tidak boleh bertentangan dengan CPL.
        $kurikulumId = $this->resolveKurikulumFromRow($item, (int) $cpl->program_studi_id, $summary, $ref);
        if ($kurikulumId === false) {
            return;
        }
        $kurikulumId ??= $cpl->kurikulum_id;
        if ($kurikulumId === null) {
            $this->recordSkip($summary, 'kurikulum_kosong', 'Kurikulum wajib diisi (CPL tidak terikat kurikulum).', $ref);
            return;
        }
        if ($cpl->kurikulum_id !== null && (int) $cpl->kurikulum_id !== (int) $kurikulumId) {
            $this->recordSkip($summary, 'beda_kurikulum', 'CPL berada di kurikulum yang berbeda.', $ref);
            return;
        }

        $seenKey = $sourceId !== null ? "s:{$sourceId}" : "k:{$kurikulumId}:{$kode}";
        if (isset($seen[$seenKey]) && $seen[$seenKey] !== (int) $cpl->id) {
            $this->recordSkip($summary, 'cpl_ganda', 'CPMK yang sama dikirim dengan CPL berbeda; hanya baris pertama yang dipakai.', $ref);
            return;
        }
        $seen[$seenKey] = (int) $cpl->id;

        $deskripsi = array_key_exists('deskripsi', $item) ? $this->cleanString($item['deskripsi']) : null;
        if (array_key_exists('deskripsi', $item) && $deskripsi === null) {
            $this->recordSkip($summary, 'deskripsi_kosong', 'deskripsi tidak boleh kosong.', $ref);
            return;
        }

        $found = $this->findLocalModel(CpmkProdi::class, 'kode_cpmk', 'CPMK', $sourceId, $kode, $summary, $ref, ['kurikulum_id' => $kurikulumId]);
        if ($found === false) {
            return;
        }
        if ($found !== null && (int) $found->kurikulum_id !== (int) $kurikulumId) {
            $this->recordSkip($summary, 'kurikulum_berubah', 'Kurikulum CPMK bersifat tetap dan tidak dipindahkan.', $ref);
            return;
        }
        if ($found === null && $deskripsi === null) {
            $this->recordSkip($summary, 'deskripsi_kosong', 'deskripsi wajib untuk CPMK baru.', $ref);
            return;
        }

        $attributes = ['kurikulum_id' => (int) $kurikulumId, 'cpl_id' => (int) $cpl->id];
        if ($sourceId !== null) {
            $attributes['source_id'] = $sourceId;
        }
        if ($kode !== null) {
            $attributes['kode_cpmk'] = $kode;
        }
        if ($deskripsi !== null) {
            $attributes['deskripsi'] = $deskripsi;
        }

        $this->upsert(CpmkProdi::class, $found, $attributes, $kode, 'kode_cpmk', 'CPMK', $summary, $preview, $ref, false);
    }

    private function persistPemetaanCpmkMk(mixed $item, array &$summary, bool $preview): void
    {
        if (!is_array($item)) {
            $this->recordSkip($summary, 'invalid_row', 'Item bukan object.');
            return;
        }
        $cpmkSource = $this->cleanString($item['cpmk_source_id'] ?? null);
        $kodeCpmk = $this->cleanString($item['kode_cpmk'] ?? null);
        $cplSource = $this->cleanString($item['cpl_source_id'] ?? null);
        $feederMk = $this->cleanString($item['id_feeder_mk'] ?? null);
        $kodeMk = $this->cleanString($item['kode_mk'] ?? null);
        $ref = ($cpmkSource ?? $kodeCpmk ?? '?') . ' -> ' . ($feederMk ?? $kodeMk ?? '?');

        if ($cpmkSource === null && $kodeCpmk === null) {
            $this->recordSkip($summary, 'cpmk_identitas_kosong', 'cpmk_source_id atau kode_cpmk wajib diisi.', $ref);
            return;
        }
        if ($feederMk === null && $kodeMk === null) {
            $this->recordSkip($summary, 'mk_identitas_kosong', 'id_feeder_mk atau kode_mk wajib diisi.', $ref);
            return;
        }

        $prodi = $this->resolveProdiFromRow($item, $summary, $ref);
        if ($prodi === false) {
            return;
        }
        if ($prodi === null && $cpmkSource === null) {
            $this->recordSkip($summary, 'prodi_kosong', 'kode_prodi atau id_feeder_prodi wajib diisi bila CPMK diidentifikasi lewat kode.', $ref);
            return;
        }

        $query = CpmkProdi::query()->with(['kurikulum', 'cpl']);
        if ($cpmkSource !== null) {
            $query->where('source_id', $cpmkSource);
        } else {
            $kurikulumId = $this->resolveKurikulumFromRow($item, $prodi, $summary, $ref);
            if ($kurikulumId === false) {
                return;
            }
            $query->where('kode_cpmk', $kodeCpmk)
                ->whereHas('kurikulum', fn ($q) => $q->where('program_studi_id', $prodi))
                ->when($kurikulumId !== null, fn ($q) => $q->where('kurikulum_id', $kurikulumId));
        }
        $matches = $query->limit(2)->get();
        $cpmk = $matches->first();
        if ($matches->count() !== 1 || $cpmk->kurikulum === null) {
            $this->recordSkip($summary, 'cpmk_tidak_ditemukan', 'CPMK tidak ditemukan atau kodenya ambigu (sinkronkan Rumusan CPMK lebih dulu).', $ref);
            return;
        }
        if ($prodi !== null && (int) $cpmk->kurikulum->program_studi_id !== $prodi) {
            $this->recordSkip($summary, 'beda_prodi', 'CPMK milik program studi lain.', $ref);
            return;
        }
        if ($cplSource !== null && $cpmk->cpl?->source_id !== $cplSource) {
            $this->recordSkip($summary, 'cpl_tidak_sesuai', 'cpl_source_id berbeda dengan CPL milik CPMK ini.', $ref);
            return;
        }

        $mk = $this->resolveMkFromRow($item, $feederMk, $kodeMk, (int) $cpmk->kurikulum->program_studi_id, $cpmk->kurikulum_id, 'CPMK', $summary, $ref);
        if ($mk === null) {
            return;
        }

        if ($cpmk->mataKuliahs()->whereKey($mk->id)->exists()) {
            $this->recordSkip($summary, 'tidak_berubah', 'Tautan sudah ada.', $ref);
            return;
        }
        if (!$preview) {
            $cpmk->mataKuliahs()->attach($mk->id);
        }
        $summary['created']++;
    }

    private function persistRpsReferensi(string $tipe, mixed $item, array &$summary, bool $preview): void
    {
        if (!is_array($item)) {
            $this->recordSkip($summary, 'invalid_row', 'Item bukan object.');
            return;
        }
        $sourceId = $this->cleanString($item['source_id'] ?? null);
        $kode = $this->cleanString($item['kode'] ?? null);
        $nama = $this->cleanString($item['nama'] ?? null);
        $ref = $sourceId ?? $kode ?? $nama;

        if ($ref === null) {
            $this->recordSkip($summary, 'identitas_kosong', 'source_id, kode, atau nama wajib diisi.');
            return;
        }
        if (($sourceId !== null && mb_strlen($sourceId) > 100) || ($kode !== null && mb_strlen($kode) > 50) || ($nama !== null && mb_strlen($nama) > 255)) {
            $this->recordSkip($summary, 'terlalu_panjang', 'Panjang field melebihi batas (source_id 100, kode 50, nama 255).', $ref);
            return;
        }
        $prodi = $this->resolveProdiFromRow($item, $summary, $ref);
        if ($prodi === false) {
            return;
        }

        $found = $sourceId !== null
            ? RpsReferensi::withTrashed()->where('tipe', $tipe)->where('source_id', $sourceId)->first()
            : null;
        // Kode lebih spesifik daripada nama: baris manual diadopsi lewat kode. Lewat nama hanya bila
        // salah satu sisi belum berkode. Selalu di dalam tipe dan prodi yang sama.
        foreach (['kode' => $kode, 'nama' => $nama] as $column => $value) {
            if ($found !== null || $value === null) {
                continue;
            }
            $matches = RpsReferensi::withTrashed()->where('tipe', $tipe)->where('program_studi_id', $prodi)->where($column, $value)
                ->when($column === 'nama' && $kode !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('kode')->orWhere('kode', '')))
                ->limit(2)->get();
            if ($matches->count() > 1) {
                $this->recordSkip($summary, 'ambigu', "Lebih dari satu data lokal dengan {$column} yang sama.", $ref);
                return;
            }
            $found = $matches->first();
            if ($found !== null && $sourceId !== null && $found->source_id !== null && $found->source_id !== $sourceId) {
                $this->recordSkip($summary, "{$column}_bentrok", "{$column} sudah dipakai data lain dari sumber berbeda.", $ref);
                return;
            }
        }
        if ($found !== null && $found->trashed()) {
            $this->recordSkip($summary, 'dihapus_lokal', 'Data sudah dihapus di sistem ini; tidak dipulihkan otomatis.', $ref);
            return;
        }
        if ($nama === null && ($found === null || array_key_exists('nama', $item))) {
            $this->recordSkip($summary, 'nama_kosong', 'nama wajib diisi.', $ref);
            return;
        }

        $attributes = ['tipe' => $tipe];
        foreach (['source_id' => $sourceId, 'kode' => $kode, 'nama' => $nama] as $column => $value) {
            if ($value !== null) {
                $attributes[$column] = $value;
            }
        }
        if (array_key_exists('deskripsi', $item)) {
            $attributes['deskripsi'] = $this->cleanString($item['deskripsi']);
        }
        if (array_key_exists('is_active', $item) && $item['is_active'] !== null) {
            $attributes['is_active'] = filter_var($item['is_active'], FILTER_VALIDATE_BOOLEAN);
        }

        if ($found === null) {
            // Data yang sudah nonaktif di sumber dan belum pernah ada di sini tidak diimpor.
            if (($attributes['is_active'] ?? true) === false) {
                $this->recordSkip($summary, 'nonaktif_baru', 'Data nonaktif di sumber dan belum ada di sistem ini.', $ref);
                return;
            }
            if (!$preview) {
                RpsReferensi::create($attributes + ['program_studi_id' => $prodi, 'is_active' => true]);
            }
            $summary['created']++;
            return;
        }
        // Prodi hanya diubah bila sumber mengirimnya.
        if ($prodi !== null) {
            $attributes['program_studi_id'] = $prodi;
        }
        $found->fill($attributes);
        if (!$found->isDirty()) {
            $this->recordSkip($summary, 'tidak_berubah', 'Tidak ada perubahan.', $ref);
            return;
        }
        if (!$preview) {
            $found->save();
        }
        $summary['updated']++;
    }

    private function persistRpsDokumen(mixed $item, array &$summary): void
    {
        if (!is_array($item)) {
            $this->recordSkip($summary, 'invalid_row', 'Item bukan object.');
            return;
        }
        $sourceId = $this->cleanString($item['source_id'] ?? null);
        if ($sourceId === null) {
            $this->recordSkip($summary, 'identitas_kosong', 'source_id wajib diisi.');
            return;
        }
        $ref = $sourceId;

        $attributes = [];
        $limits = [
            'kode_rps' => 100, 'tahun_ajaran' => 20, 'mata_kuliah_syarat' => 255, 'jenis_pembelajaran' => 100,
            'deskripsi_singkat' => null, 'bahan_kajian_mk' => null, 'pustaka_utama' => null, 'pustaka_pendukung' => null,
            'media_pembelajaran_software' => null, 'media_pembelajaran_hardware' => null, 'catatan_revisi' => null,
        ];
        foreach ($limits as $field => $max) {
            if (!array_key_exists($field, $item)) {
                continue;
            }
            $value = $this->cleanString($item[$field]);
            if ($max !== null && $value !== null && mb_strlen($value) > $max) {
                $this->recordSkip($summary, 'terlalu_panjang', "{$field} melebihi {$max} karakter.", $ref);
                return;
            }
            // Kolom wajib di database tidak boleh dikosongkan.
            if ($value !== null || !in_array($field, ['tahun_ajaran', 'mata_kuliah_syarat'], true)) {
                $attributes[$field] = $value;
            }
        }
        if (mb_strlen($sourceId) > 100) {
            $this->recordSkip($summary, 'terlalu_panjang', 'source_id melebihi 100 karakter.', $ref);
            return;
        }
        if (isset($attributes['tahun_ajaran']) && !preg_match('/^\d{4}\/\d{4}$/', $attributes['tahun_ajaran'])) {
            $this->recordSkip($summary, 'tahun_ajaran_tidak_valid', 'tahun_ajaran harus berformat 2026/2027.', $ref);
            return;
        }
        $semester = $item['semester'] ?? null;
        if ($semester !== null && $semester !== '') {
            $semester = filter_var($semester, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 14]]);
            if ($semester === false) {
                $this->recordSkip($summary, 'semester_tidak_valid', 'semester harus bilangan 1 sampai 14.', $ref);
                return;
            }
            $attributes['semester'] = $semester;
        }
        $tanggal = $this->cleanString($item['tanggal_penyusunan'] ?? null);
        if ($tanggal !== null) {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal);
            if ($parsed === false || $parsed->format('Y-m-d') !== $tanggal) {
                $this->recordSkip($summary, 'tanggal_tidak_valid', 'tanggal_penyusunan harus berformat YYYY-MM-DD.', $ref);
                return;
            }
            $attributes['tanggal_penyusunan'] = $tanggal;
        }
        $status = $this->cleanString($item['status'] ?? null);
        if ($status !== null && !in_array($status, ['draft', 'diajukan', 'disetujui', 'revisi'], true)) {
            $this->recordSkip($summary, 'status_tidak_valid', 'status harus draft, diajukan, disetujui, atau revisi.', $ref);
            return;
        }

        $feederMk = $this->cleanString($item['id_feeder_mk'] ?? null);
        $kodeMk = $this->cleanString($item['kode_mk'] ?? null);
        if ($feederMk === null && $kodeMk === null) {
            $this->recordSkip($summary, 'mk_identitas_kosong', 'id_feeder_mk atau kode_mk wajib diisi.', $ref);
            return;
        }
        $prodi = $this->resolveProdiFromRow($item, $summary, $ref);
        if ($prodi === false) {
            return;
        }
        if ($prodi === null) {
            $this->recordSkip($summary, 'prodi_kosong', 'kode_prodi atau id_feeder_prodi wajib diisi.', $ref);
            return;
        }
        $mk = $this->resolveMkFromRow($item, $feederMk, $kodeMk, $prodi, null, 'RPS', $summary, $ref);
        if ($mk === null) {
            return;
        }
        $attributes['mata_kuliah_id'] = (int) $mk->id;

        // Jenis pembelajaran dirujuk lewat kode referensi; nama hanya cadangan bila kode tidak dikirim/dikenal.
        $kodeJenis = $this->cleanString($item['kode_jenis_pembelajaran'] ?? null);
        if ($kodeJenis !== null) {
            $jenis = $this->findRpsReferensiByKode('jenis_pembelajaran', $kodeJenis, $prodi);
            if ($jenis !== null) {
                $attributes['jenis_pembelajaran'] = mb_substr($jenis->nama, 0, 100);
            } else {
                $summary['skip_reasons']['peringatan_jenis_pembelajaran_tidak_ditemukan'] = ($summary['skip_reasons']['peringatan_jenis_pembelajaran_tidak_ditemukan'] ?? 0) + 1;
            }
        }

        // NIDN tidak dikenal diabaikan dengan peringatan; null eksplisit mengosongkan.
        $warn = function () use (&$summary): void {
            $summary['skip_reasons']['peringatan_dosen_tidak_ditemukan'] = ($summary['skip_reasons']['peringatan_dosen_tidak_ditemukan'] ?? 0) + 1;
        };
        foreach (['nidn_pengembang' => 'dosen_pengembang_id', 'nidn_koordinator_rmk' => 'koordinator_rmk_id', 'nidn_kaprodi' => 'kaprodi_id'] as $field => $column) {
            if (!array_key_exists($field, $item)) {
                continue;
            }
            $nidn = $this->cleanString($item[$field]);
            if ($nidn === null) {
                $attributes[$column] = null;
            } elseif (($dosenId = $this->resolveDosenByNomor($nidn)) !== null) {
                $attributes[$column] = $dosenId;
            } else {
                $warn();
            }
        }
        // Anggota digabung dari NIDN dan NUPTK (dosen tanpa NIDN hanya punya NUPTK).
        $ids = [];
        $dikirim = false;
        $adaNilai = false;
        foreach (['nidn_anggota' => 'nidn', 'nuptk_anggota' => 'nuptk'] as $field => $kolom) {
            if (!isset($item[$field]) || !is_array($item[$field])) {
                continue;
            }
            $dikirim = true;
            foreach ($item[$field] as $value) {
                $nomor = $this->cleanString($value);
                if ($nomor === null) {
                    continue;
                }
                $adaNilai = true;
                $dosenId = $kolom === 'nidn'
                    ? $this->resolveDosenByNomor($nomor)
                    : $this->resolveSingleId(Dosen::query()->where('nuptk', $nomor));
                $dosenId === null ? $warn() : $ids[] = (int) $dosenId;
            }
        }
        // Bila tidak satu pun nomor dikenal, anggota yang sudah ada dibiarkan; array kosong mengosongkan.
        if ($dikirim && ($ids !== [] || !$adaNilai)) {
            $attributes['dosen_anggota_ids'] = array_values(array_unique($ids));
        }

        $found = Rps::withTrashed()->where('source_id', $sourceId)->first();
        if ($found === null && isset($attributes['tahun_ajaran'])) {
            // RPS manual pada mata kuliah dan tahun ajaran yang sama diadopsi, bukan diduplikasi.
            $found = Rps::withTrashed()->where('mata_kuliah_id', $mk->id)->where('tahun_ajaran', $attributes['tahun_ajaran'])->first();
            if ($found !== null && $found->source_id !== null) {
                $this->recordSkip($summary, 'rps_ganda', 'Mata kuliah ini sudah punya RPS lain dari sumber pada tahun ajaran tersebut.', $ref);
                return;
            }
        }
        if ($found !== null && $found->trashed()) {
            $this->recordSkip($summary, 'dihapus_lokal', 'RPS sudah dihapus di sistem ini; tidak dipulihkan otomatis.', $ref);
            return;
        }

        if ($found === null) {
            if (!isset($attributes['tahun_ajaran'])) {
                $this->recordSkip($summary, 'tahun_ajaran_kosong', 'tahun_ajaran wajib untuk RPS baru.', $ref);
                return;
            }
            $attributes += ['semester' => (int) ($mk->semester_anjuran ?: 1)];
            $attributes['status'] = $status ?? 'draft';
            $attributes['disetujui_at'] = $status === Rps::STATUS_DISETUJUI ? now() : null;
            $rps = (new Rps())->fill($attributes)->forceFill(['source_id' => $sourceId]);
            $rps->save();
            $this->persistRpsIsi($item, $mk, $prodi, $summary);
            $this->persistRpsMingguan($rps, $item, $prodi, $summary);
            $summary['created']++;
            return;
        }

        // RPS yang sudah disetujui tidak diubah. Status RPS lama hanya boleh naik ke disetujui, tidak pernah turun.
        if ($found->status === Rps::STATUS_DISETUJUI) {
            $this->recordSkip($summary, 'sudah_disetujui', 'RPS sudah disetujui; tidak diubah oleh sinkronisasi.', $ref);
            return;
        }
        $found->fill($attributes)->forceFill(['source_id' => $sourceId]);
        if ($status === Rps::STATUS_DISETUJUI) {
            $found->fill(['status' => $status, 'disetujui_at' => now(), 'catatan_revisi' => null]);
        }
        $headerChanged = $found->isDirty();
        if ($headerChanged) {
            $found->save();
        }
        $isiChanged = $this->persistRpsIsi($item, $mk, $prodi, $summary);
        $weeksChanged = $this->persistRpsMingguan($found, $item, $prodi, $summary);
        if (!$headerChanged && !$isiChanged && !$weeksChanged) {
            $this->recordSkip($summary, 'tidak_berubah', 'Tidak ada perubahan.', $ref);
            return;
        }
        $summary['updated']++;
    }

    /**
     * Isi yang dibawa dokumen RPS: referensi yang belum ada, CPMK mata kuliah beserta Sub-CPMK, dan rubrik.
     * Mata Kuliah, dosen, prodi, dan CPL tetap berasal dari sync masternya. Tidak ada yang dihapus.
     */
    private function persistRpsIsi(array $item, MataKuliah $mk, int $prodi, array &$summary): bool
    {
        $changed = false;
        $list = static fn (mixed $v): array => is_array($v) ? array_values(array_filter($v, 'is_array')) : [];

        // Referensi hanya dibuat bila kodenya belum ada; pembaruan tetap lewat integrasi referensi.
        foreach ($list($item['referensi'] ?? null) as $row) {
            $tipe = $this->cleanString($row['tipe'] ?? null);
            $kode = $this->cleanString($row['kode'] ?? null);
            $nama = $this->cleanString($row['nama'] ?? null);
            if (!in_array($tipe, ['jenis_pembelajaran', 'bentuk', 'metode', 'kriteria', 'komponen'], true)
                || $kode === null || $nama === null || mb_strlen($kode) > 50 || mb_strlen($nama) > 255) {
                $this->warnRps($summary, 'peringatan_referensi_tidak_valid');
                continue;
            }
            if ($this->findRpsReferensiByKode($tipe, $kode, $prodi) !== null) {
                continue;
            }
            RpsReferensi::create(['tipe' => $tipe, 'kode' => $kode, 'nama' => $nama, 'program_studi_id' => $prodi, 'is_active' => true]);
            $this->countRps($summary, 'referensi_created');
            $changed = true;
        }

        foreach ($list($item['cpmk'] ?? null) as $row) {
            $cplSource = $this->cleanString($row['cpl_source_id'] ?? null);
            $kodeCpl = $this->cleanString($row['kode_cpl'] ?? null);
            $extra = [];
            if ($cplSource !== null || $kodeCpl !== null) {
                $cpl = $this->findActiveBySourceOrKode(Cpl::class, 'kode_cpl', $cplSource, $kodeCpl, $prodi);
                $cpl === null || (int) $cpl->program_studi_id !== $prodi
                    ? $this->warnRps($summary, 'peringatan_cpl_tidak_ditemukan')
                    : $extra['cpl_id'] = (int) $cpl->id;
            }
            $cpmk = $this->upsertRpsChild(Cpmk::class, ['mata_kuliah_id' => (int) $mk->id], 'kode_cpmk', $row,
                ['deskripsi' => null, 'bobot_persentase' => 'angka'], $extra, ['deskripsi'], 'cpmk', $summary, $changed);
            if ($cpmk === null) {
                continue;
            }
            foreach ($list($row['sub_cpmk'] ?? null) as $sub) {
                $this->upsertRpsChild(SubCpmk::class, ['cpmk_id' => (int) $cpmk->id], 'kode_sub_cpmk', $sub,
                    ['deskripsi' => null, 'indikator' => null, 'bobot_persentase' => 'angka'], [], ['deskripsi'], 'sub_cpmk', $summary, $changed);
            }
        }

        foreach ($list($item['rubrik'] ?? null) as $row) {
            $kode = $this->cleanString($row['kode_rubrik'] ?? null);
            // kode_rubrik unik se-institusi: milik prodi lain tidak disentuh.
            if ($kode !== null && ObeRubrik::withTrashed()->where('kode_rubrik', $kode)->where(fn ($q) => $q->where('program_studi_id', '!=', $prodi))->exists()) {
                $this->warnRps($summary, 'peringatan_rubrik_bentrok');
                continue;
            }
            $extra = [];
            $kodeCpmk = $this->cleanString($row['kode_cpmk'] ?? null);
            if ($kodeCpmk !== null) {
                $cpmkId = Cpmk::query()->where('mata_kuliah_id', $mk->id)->where('kode_cpmk', $kodeCpmk)->value('id');
                $cpmkId === null ? $this->warnRps($summary, 'peringatan_cpmk_tidak_ditemukan') : $extra['cpmk_id'] = (int) $cpmkId;
            }
            $rubrik = $this->upsertRpsChild(ObeRubrik::class, ['program_studi_id' => $prodi], 'kode_rubrik', $row,
                ['nama_rubrik' => null, 'tipe_rubrik' => null, 'deskripsi' => null], $extra, ['nama_rubrik'], 'rubrik', $summary, $changed);
            if ($rubrik === null) {
                continue;
            }
            foreach ($list($row['kriteria'] ?? null) as $kriteria) {
                $this->upsertRpsChild(ObeRubrikKriteria::class, ['rubrik_id' => (int) $rubrik->id], 'nama_kriteria', $kriteria,
                    ['skor_min' => 'angka', 'skor_max' => 'angka', 'bobot_persen' => 'angka', 'urutan' => 'angka', 'deskripsi' => null,
                        'deskripsi_sangat_baik' => null, 'deskripsi_baik' => null, 'deskripsi_cukup' => null, 'deskripsi_kurang' => null],
                    [], [], 'rubrik_kriteria', $summary, $changed);
            }
        }

        return $changed;
    }

    /**
     * Upsert satu anak dokumen RPS menurut kodenya di dalam induk. Null bila dilewati (peringatan dicatat).
     *
     * @param class-string<Model> $modelClass
     * @param array<string, string|null> $fields kolom => 'angka' untuk numerik
     * @param list<string> $requiredNew
     */
    private function upsertRpsChild(string $modelClass, array $parent, string $keyColumn, array $row, array $fields, array $extra, array $requiredNew, string $label, array &$summary, bool &$changed): ?Model
    {
        $kode = $this->cleanString($row[$keyColumn] ?? null);
        if ($kode === null || mb_strlen($kode) > ($keyColumn === 'nama_kriteria' ? 255 : 50)) {
            $this->warnRps($summary, "peringatan_{$label}_tidak_valid");
            return null;
        }
        $attributes = $extra;
        foreach ($fields as $column => $type) {
            if (!array_key_exists($column, $row)) {
                continue;
            }
            $value = $type === 'angka' ? (is_numeric($row[$column]) ? $row[$column] + 0 : null) : $this->cleanString($row[$column]);
            if ($value !== null) {
                $attributes[$column] = $value;
            }
        }

        $query = in_array(SoftDeletes::class, class_uses_recursive($modelClass), true) ? $modelClass::withTrashed() : $modelClass::query();
        // Rubrik dicari lewat kode saja karena unik se-institusi.
        $model = $query->where($modelClass === ObeRubrik::class ? [] : $parent)->where($keyColumn, $kode)->first();
        if ($model !== null && method_exists($model, 'trashed') && $model->trashed()) {
            $this->warnRps($summary, "peringatan_{$label}_dihapus_lokal");
            return null;
        }
        if ($model === null) {
            foreach ($requiredNew as $column) {
                if (!isset($attributes[$column])) {
                    $this->warnRps($summary, "peringatan_{$label}_tidak_lengkap");
                    return null;
                }
            }
            $model = $modelClass::create($parent + [$keyColumn => $kode] + $attributes);
            $this->countRps($summary, "{$label}_created");
            $changed = true;

            return $model;
        }
        $model->fill($attributes);
        if ($model->isDirty()) {
            $model->save();
            $this->countRps($summary, "{$label}_updated");
            $changed = true;
        }

        return $model;
    }

    private function warnRps(array &$summary, string $reason): void
    {
        $summary['skip_reasons'][$reason] = ($summary['skip_reasons'][$reason] ?? 0) + 1;
    }

    private function countRps(array &$summary, string $key): void
    {
        $summary['rincian'][$key] = ($summary['rincian'][$key] ?? 0) + 1;
    }

    /**
     * Rencana pertemuan mingguan, dicocokkan per minggu_ke. Referensi dirujuk lewat kode. Field yang tidak
     * dikirim tidak diubah; minggu yang tidak dikirim tidak dihapus. Mengembalikan true bila ada perubahan.
     */
    private function persistRpsMingguan(Rps $rps, array $item, int $prodi, array &$summary): bool
    {
        if (!isset($item['mingguan']) || !is_array($item['mingguan'])) {
            return false;
        }
        $warn = function (string $reason) use (&$summary): void {
            $summary['skip_reasons'][$reason] = ($summary['skip_reasons'][$reason] ?? 0) + 1;
        };
        $seen = [];
        $changed = false;
        foreach ($item['mingguan'] as $week) {
            $minggu = is_array($week)
                ? filter_var($week['minggu_ke'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 16]])
                : false;
            if ($minggu === false) {
                $warn('peringatan_minggu_tidak_valid');
                continue;
            }
            if (isset($seen[$minggu])) {
                $warn('peringatan_minggu_ganda');
                continue;
            }
            $seen[$minggu] = true;

            $existing = RpsMingguan::where('rps_id', $rps->id)->where('minggu_ke', $minggu)->limit(2)->get();
            if ($existing->count() > 1) {
                $warn('peringatan_minggu_ganda');
                continue;
            }
            $model = $existing->first() ?? new RpsMingguan();
            $attributes = $this->rpsMingguanAttributes($week, $rps, $prodi, $warn);
            if (!$model->exists) {
                // Kolom wajib di database: diisi penanda netral, bukan teks karangan.
                $attributes += ['kemampuan_akhir' => '-', 'bahan_kajian' => '-', 'bentuk_metode' => '-', 'estimasi_waktu' => '-', 'bobot_penilaian' => 0];
            }
            $model->fill($attributes + ['minggu_ke' => $minggu]);
            if ($model->exists && !$model->isDirty()) {
                continue;
            }
            $changed = true;
            $summary[$model->exists ? 'mingguan_updated' : 'mingguan_created'] = ($summary[$model->exists ? 'mingguan_updated' : 'mingguan_created'] ?? 0) + 1;
            $model->rps_id = $rps->id;
            $model->save();
        }

        return $changed;
    }

    private function rpsMingguanAttributes(array $week, Rps $rps, int $prodi, \Closure $warn): array
    {
        $attributes = [];
        $texts = ['kemampuan_akhir', 'bahan_kajian', 'topik_materi', 'sub_topik_materi', 'estimasi_waktu', 'pengalaman_belajar',
            'penugasan_mahasiswa', 'indikator_penilaian', 'teknik_penilaian', 'bentuk_luring', 'bentuk_daring'];
        foreach ($texts as $field) {
            if (!array_key_exists($field, $week)) {
                continue;
            }
            $value = \App\Support\HtmlEntityDecoder::decodePlainText($this->cleanString($week[$field]));
            $required = in_array($field, ['kemampuan_akhir', 'bahan_kajian', 'estimasi_waktu'], true);
            if ($value !== null && $value !== '' || !$required) {
                $normalized = $value === '' ? null : $value;
                $attributes[$field] = $field === 'estimasi_waktu' && $normalized !== null
                    ? mb_substr($normalized, 0, 255)
                    : $normalized;
            }
        }
        // Form sesi memakai kriteria_teknik sebagai cermin teknik_penilaian.
        if (array_key_exists('teknik_penilaian', $attributes)) {
            $attributes['kriteria_teknik'] = $attributes['teknik_penilaian'];
        }
        if (isset($week['bobot_penilaian']) && $week['bobot_penilaian'] !== '') {
            if (is_numeric($week['bobot_penilaian']) && $week['bobot_penilaian'] >= 0 && $week['bobot_penilaian'] <= 100) {
                $attributes['bobot_penilaian'] = number_format((float) $week['bobot_penilaian'], 2, '.', '');
            } else {
                $warn('peringatan_bobot_tidak_valid');
            }
        }

        foreach (['kode_komponen' => ['komponen', 'komponen_evaluasi_id'], 'kode_kriteria' => ['kriteria', 'kriteria_penilaian_id']] as $field => [$tipe, $column]) {
            if (!array_key_exists($field, $week)) {
                continue;
            }
            $kode = $this->cleanString($week[$field]);
            if ($kode === null) {
                $attributes[$column] = null;
            } elseif (($referensi = $this->findRpsReferensiByKode($tipe, $kode, $prodi)) !== null) {
                $attributes[$column] = $referensi->id;
            } else {
                $warn("peringatan_{$tipe}_tidak_ditemukan");
            }
        }

        $jenis = $this->cleanString($week['kode_jenis_pertemuan'] ?? null);
        if ($jenis !== null) {
            if (in_array(strtolower($jenis), ['uts', 'uas'], true)) {
                $attributes['jenis_pertemuan'] = strtolower($jenis);
            } elseif (($referensi = $this->findRpsReferensiByKode('jenis_pembelajaran', $jenis, $prodi)) !== null) {
                $attributes['jenis_pertemuan'] = (string) $referensi->id;
            } else {
                $warn('peringatan_jenis_pembelajaran_tidak_ditemukan');
            }
        }

        if (array_key_exists('kode_rubrik', $week)) {
            $kode = $this->cleanString($week['kode_rubrik']);
            $rubrikId = $kode === null ? null : DB::table('siakad_obe_rubrik')->whereNull('deleted_at')
                ->where('program_studi_id', $prodi)->where('kode_rubrik', $kode)->value('id');
            if ($kode !== null && $rubrikId === null) {
                $warn('peringatan_rubrik_tidak_ditemukan');
            } else {
                $attributes['rubrik_id'] = $rubrikId;
            }
        }

        if (isset($week['pustaka_ids']) && is_array($week['pustaka_ids'])) {
            // Penunjuk baris pustaka dokumen, format yang sama dengan form sesi.
            $pustaka = array_values(array_filter($week['pustaka_ids'], static fn ($v) => is_string($v) && preg_match('/^(utama|pendukung)_[1-9]\d*$/', $v)));
            if (count($pustaka) !== count($week['pustaka_ids'])) {
                $warn('peringatan_pustaka_tidak_valid');
            }
            $attributes['pustaka_ids'] = $pustaka;
        }

        if (isset($week['kode_sub_cpmk']) && is_array($week['kode_sub_cpmk'])) {
            $ids = [];
            foreach ($week['kode_sub_cpmk'] as $value) {
                $kode = $this->cleanString($value);
                if ($kode === null) {
                    continue;
                }
                $matches = DB::table('siakad_sub_cpmk as s')->join('siakad_cpmk as c', 'c.id', '=', 's.cpmk_id')
                    ->where('c.mata_kuliah_id', $rps->mata_kuliah_id)->where('s.kode_sub_cpmk', $kode)
                    ->whereNull('s.deleted_at')->whereNull('c.deleted_at')->limit(2)->pluck('s.id');
                $matches->count() === 1 ? $ids[] = (int) $matches->first() : $warn('peringatan_sub_cpmk_tidak_ditemukan');
            }
            if ($ids !== []) {
                $attributes['sub_cpmk_ids'] = array_values(array_unique($ids));
                $attributes['sub_cpmk_id'] = $ids[0];
            }
        }

        $summaryNames = [];
        foreach (['luring', 'daring'] as $mode) {
            if (!isset($week["aktivitas_{$mode}"]) || !is_array($week["aktivitas_{$mode}"])) {
                continue;
            }
            $items = [];
            $parts = [];
            foreach ($week["aktivitas_{$mode}"] as $aktivitas) {
                if (!is_array($aktivitas)) {
                    continue;
                }
                $row = ['id' => $mode . '_' . (count($items) + 1), 'bentuk' => '', 'metode' => '', 'waktu_menit' => max(0, (int) ($aktivitas['waktu_menit'] ?? 0))];
                $label = [];
                foreach (['bentuk', 'metode'] as $tipe) {
                    $kode = $this->cleanString($aktivitas["kode_{$tipe}"] ?? null);
                    if ($kode === null) {
                        continue;
                    }
                    $referensi = $this->findRpsReferensiByKode($tipe, $kode, $prodi);
                    if ($referensi === null) {
                        $warn("peringatan_{$tipe}_tidak_ditemukan");
                        continue;
                    }
                    $row[$tipe] = (string) $referensi->id;
                    $label[] = ucfirst($tipe) . ": {$referensi->nama}";
                    $summaryNames[] = $referensi->nama;
                }
                if ($row['bentuk'] !== '' || $row['metode'] !== '') {
                    $items[] = $row;
                    $parts[] = implode(', ', $label) . " ({$row['waktu_menit']} mnt)";
                }
            }
            // Semua kode tidak dikenal: isi yang sudah ada dibiarkan.
            if ($items === [] && $week["aktivitas_{$mode}"] !== []) {
                continue;
            }
            $attributes["aktivitas_{$mode}"] = $items;
            $attributes["bentuk_{$mode}"] = $parts === [] ? null : implode('; ', $parts);
        }
        if ($summaryNames !== []) {
            $attributes['bentuk_metode'] = mb_substr(implode(', ', array_unique($summaryNames)), 0, 255);
        }

        return $attributes;
    }

    /** Referensi berkode milik prodi diutamakan, lalu yang berlaku umum. */
    private function findRpsReferensiByKode(string $tipe, string $kode, int $prodi): ?RpsReferensi
    {
        return RpsReferensi::query()->where('tipe', $tipe)->where('kode', $kode)
            ->where(fn ($q) => $q->where('program_studi_id', $prodi)->orWhereNull('program_studi_id'))
            ->orderByDesc('program_studi_id')->first();
    }

    /** Cari baris aktif (tidak dihapus): source_id dulu; selain itu kode dalam prodi. */
    private function findActiveBySourceOrKode(string $modelClass, string $kodeColumn, ?string $sourceId, ?string $kode, ?int $prodi): ?Model
    {
        if ($sourceId !== null) {
            return $modelClass::query()->where('source_id', $sourceId)->first();
        }

        return $prodi !== null ? $modelClass::query()->where('program_studi_id', $prodi)->where($kodeColumn, $kode)->first() : null;
    }

    private function kurikulumKeySent(array $item): bool
    {
        return array_key_exists('kode_kurikulum', $item) || array_key_exists('id_feeder_kurikulum', $item);
    }

    /**
     * Kurikulum (opsional) dalam prodi yang sama: kode_kurikulum dulu, fallback id_feeder_kurikulum (UUID Feeder).
     * Mengembalikan id, null (tidak dikirim/kosong), atau false (terisi tapi tidak ditemukan/ambigu = baris dilewati).
     */
    private function resolveKurikulumFromRow(array $item, int $prodiId, array &$summary, ?string $ref): int|false|null
    {
        $kode = $this->cleanString($item['kode_kurikulum'] ?? null);
        $feeder = $this->cleanString($item['id_feeder_kurikulum'] ?? null);
        if ($kode === null && $feeder === null) {
            return null;
        }

        $id = null;
        if ($kode !== null) {
            $rows = Kurikulum::query()->where('program_studi_id', $prodiId)->where('kode', $kode)->pluck('id');
            $id = $rows->count() === 1 ? $rows->first() : null;
        }
        if ($id === null && $feeder !== null) {
            $rows = Kurikulum::query()->where('program_studi_id', $prodiId)->where('id_feeder', $feeder)->pluck('id');
            $id = $rows->count() === 1 ? $rows->first() : null;
        }
        if ($id === null) {
            $this->recordSkip($summary, 'kurikulum_tidak_ditemukan', 'Kurikulum tidak ditemukan pada program studi tersebut (kode_kurikulum / id_feeder_kurikulum).', $ref);
            return false;
        }

        return (int) $id;
    }

    /** urutan: null bila tidak dikirim, int bila valid, false (baris dilewati) bila bukan bilangan bulat >= 0. */
    private function parseUrutan(array $item, array &$summary, ?string $ref): int|false|null
    {
        if (!array_key_exists('urutan', $item) || $item['urutan'] === null || $item['urutan'] === '') {
            return null;
        }
        if (!is_numeric($item['urutan']) || (int) $item['urutan'] < 0 || (int) $item['urutan'] != $item['urutan']) {
            $this->recordSkip($summary, 'urutan_tidak_valid', 'urutan harus bilangan bulat >= 0.', $ref);
            return false;
        }

        return (int) $item['urutan'];
    }

    /**
     * Validasi identitas & panjang field. Mengembalikan [sourceId, kode, nama, ref] atau null (baris dilewati).
     *
     * @return array{0: ?string, 1: ?string, 2: string, 3: ?string}|null
     */
    private function validateIdentity(mixed $item, string $namaKey, string $kodeKey, array &$summary, int $maxNama = 150): ?array
    {
        if (!is_array($item)) {
            $this->recordSkip($summary, 'invalid_row', 'Item bukan object.');
            return null;
        }

        $sourceId = $this->cleanString($item['source_id'] ?? null);
        $kode = $this->cleanString($item[$kodeKey] ?? null);
        $nama = $this->cleanString($item[$namaKey] ?? null);
        $ref = $sourceId ?? $kode;

        if ($nama === null) {
            $this->recordSkip($summary, 'nama_kosong', "{$namaKey} wajib diisi.", $ref);
            return null;
        }
        if ($sourceId === null && $kode === null) {
            $this->recordSkip($summary, 'identitas_kosong', "source_id atau {$kodeKey} wajib diisi.");
            return null;
        }
        if (mb_strlen($nama) > $maxNama || ($kode !== null && mb_strlen($kode) > 50) || ($sourceId !== null && mb_strlen($sourceId) > 100)) {
            $this->recordSkip($summary, 'terlalu_panjang', 'Panjang field melebihi batas (nama {$maxNama}, kode 50, source_id 100).', $ref);
            return null;
        }

        return [$sourceId, $kode, $nama, $ref];
    }

    /**
     * Prodi: kode_prodi dulu; bila tidak ditemukan/ambigu, fallback ke id_feeder_prodi (UUID Feeder).
     * Keduanya kosong = baris global (null); salah satu terisi tapi tidak ada yang cocok = dilewati (false), tidak ditebak.
     */
    private function resolveProdiFromRow(array $item, array &$summary, ?string $ref): int|false|null
    {
        $kodeProdi = $this->cleanString($item['kode_prodi'] ?? null);
        $feederProdi = $this->cleanString($item['id_feeder_prodi'] ?? null);
        if ($kodeProdi === null && $feederProdi === null) {
            return null;
        }

        $prodiId = $kodeProdi !== null ? $this->resolveProdiId(null, $kodeProdi) : null;
        if ($prodiId === null && $feederProdi !== null) {
            $prodiId = $this->resolveProdiId($feederProdi, null);
        }
        if ($prodiId === null) {
            $this->recordSkip($summary, 'prodi_tidak_ditemukan', 'Program studi tidak ditemukan atau ambigu (kode_prodi / id_feeder_prodi).', $ref);
            return false;
        }

        return $prodiId;
    }

    /**
     * Cari baris lokal: source_id dulu, lalu kode (baris manual berkode sama diadopsi).
     * Mengembalikan model, null (belum ada), atau false (baris dilewati: bentrok/dihapus lokal).
     *
     * @param class-string<Model> $modelClass
     */
    private function findLocalModel(string $modelClass, string $kodeColumn, string $label, ?string $sourceId, ?string $kode, array &$summary, ?string $ref, array $scope = []): Model|false|null
    {
        $model = null;
        if ($sourceId !== null) {
            $model = $modelClass::withTrashed()->where('source_id', $sourceId)->first();
        }
        if ($model === null && $kode !== null) {
            $byKode = $modelClass::withTrashed()->where($scope)->where($kodeColumn, $kode)->first();
            if ($byKode !== null) {
                if ($byKode->source_id !== null && $sourceId !== null && $byKode->source_id !== $sourceId) {
                    $this->recordSkip($summary, 'kode_bentrok', "{$kodeColumn} '{$kode}' sudah dipakai {$label} lain dari sumber berbeda.", $ref);
                    return false;
                }
                $model = $byKode;
            }
        }
        if ($model !== null && $model->trashed()) {
            $this->recordSkip($summary, 'dihapus_lokal', "{$label} sudah dihapus di sistem ini; tidak dipulihkan otomatis.", $ref);
            return false;
        }

        return $model;
    }

    /** Atribut umum: identitas, deskripsi dan is_active hanya bila key dikirim. */
    private function applyCommonAttributes(array &$attributes, array $item, ?string $sourceId, string $kodeColumn, ?string $kode): void
    {
        if ($sourceId !== null) {
            $attributes['source_id'] = $sourceId;
        }
        if ($kode !== null) {
            $attributes[$kodeColumn] = $kode;
        }
        if (array_key_exists('deskripsi', $item)) {
            $attributes['deskripsi'] = $this->cleanString($item['deskripsi']);
        }
        if (array_key_exists('is_active', $item) && $item['is_active'] !== null) {
            $attributes['is_active'] = filter_var($item['is_active'], FILTER_VALIDATE_BOOLEAN);
        }
    }

    /** @param class-string<Model> $modelClass */
    private function upsert(string $modelClass, ?Model $model, array $attributes, ?string $kode, string $kodeColumn, string $label, array &$summary, bool $preview, ?string $ref, bool $hasIsActive = true): void
    {
        if ($model === null) {
            if ($kode === null) {
                $this->recordSkip($summary, 'kode_kosong', "{$kodeColumn} wajib diisi untuk {$label} baru.", $ref);
                return;
            }
            if (!$preview) {
                $modelClass::create($hasIsActive ? $attributes + ['is_active' => true] : $attributes);
            }
            $summary['created']++;
            return;
        }

        $model->fill($attributes);
        if ($model->isDirty()) {
            if (!$preview) {
                $model->save();
            }
            $summary['updated']++;
        } else {
            $this->recordSkip($summary, 'tidak_berubah', 'Tidak ada perubahan.', $ref);
        }
    }

    /**
     * Field nidn_* boleh berisi NUPTK: NIDN dicek lebih dulu, lalu NUPTK sebagai cadangan.
     */
    private function resolveDosenByNomor(string $nomor): ?int
    {
        return $this->resolveDosenId(['nidn' => $nomor])
            ?? $this->resolveSingleId(Dosen::query()->where('nuptk', $nomor));
    }
}
