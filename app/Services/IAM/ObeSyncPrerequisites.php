<?php

namespace App\Services\IAM;

use App\Models\IamApiIntegration;
use App\Models\Siakad\BahanKajian;
use App\Models\Siakad\Cpl;
use App\Models\Siakad\CpmkProdi;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\JenisCpl;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\ProfilLulusan;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\RpsReferensi;

/**
 * Aturan prasyarat sync master OBE. "Terpenuhi" dinilai dari data di tabel tujuan (bukan riwayat sync),
 * sehingga data yang diisi manual juga dihitung. Prasyarat wajib memblokir sync; anjuran hanya diberitahukan.
 */
class ObeSyncPrerequisites
{
    /** key integrasi prasyarat => model data tujuannya (atau [model, tipe]). */
    private const SOURCES = [
        'siakad_program_studi' => ProgramStudi::class,
        'siakad_kurikulum' => Kurikulum::class,
        'siakad_mata_kuliah' => MataKuliah::class,
        'siakad_dosen' => Dosen::class,
        'siakad_obe_jenis_cpl' => JenisCpl::class,
        'siakad_obe_profil_lulusan' => ProfilLulusan::class,
        'siakad_obe_cpl' => Cpl::class,
        'siakad_obe_bahan_kajian' => BahanKajian::class,
        'siakad_obe_cpmk' => CpmkProdi::class,
        // Referensi RPS berbagi satu tabel; jumlahnya disaring per tipe.
        'siakad_obe_rps_bentuk' => [RpsReferensi::class, 'bentuk'],
        'siakad_obe_rps_metode' => [RpsReferensi::class, 'metode'],
        'siakad_obe_rps_komponen' => [RpsReferensi::class, 'komponen'],
    ];

    /** sync_handler => [key prasyarat => wajib?]. */
    private const RULES = [
        'syncRumpunMk' => ['siakad_program_studi' => false, 'siakad_dosen' => false],
        'syncJenisCpl' => ['siakad_program_studi' => false],
        'syncProfilLulusan' => ['siakad_program_studi' => true, 'siakad_kurikulum' => false],
        'syncProfesiKarir' => ['siakad_program_studi' => false],
        'syncCpl' => ['siakad_program_studi' => true, 'siakad_kurikulum' => false, 'siakad_obe_jenis_cpl' => false],
        'syncPemetaanCplPl' => ['siakad_obe_profil_lulusan' => true, 'siakad_obe_cpl' => true],
        'syncBahanKajian' => ['siakad_program_studi' => true, 'siakad_kurikulum' => false, 'siakad_dosen' => false],
        'syncPemetaanCplBk' => ['siakad_obe_cpl' => true, 'siakad_obe_bahan_kajian' => true],
        'syncPemetaanBkMk' => ['siakad_obe_bahan_kajian' => true, 'siakad_mata_kuliah' => true],
        'syncPemetaanCplMk' => ['siakad_obe_cpl' => true, 'siakad_mata_kuliah' => true],
        'syncCpmkProdi' => ['siakad_obe_cpl' => true, 'siakad_kurikulum' => true],
        'syncPemetaanCpmkMk' => ['siakad_obe_cpmk' => true, 'siakad_mata_kuliah' => true],
        'syncRpsDokumen' => ['siakad_mata_kuliah' => true, 'siakad_obe_cpl' => false, 'siakad_dosen' => false, 'siakad_obe_rps_bentuk' => false, 'siakad_obe_rps_metode' => false, 'siakad_obe_rps_komponen' => false],
        'syncRpsJenisPembelajaran' => ['siakad_program_studi' => false],
        'syncRpsBentuk' => ['siakad_program_studi' => false],
        'syncRpsMetode' => ['siakad_program_studi' => false],
        'syncRpsKriteria' => ['siakad_program_studi' => false],
        'syncRpsKomponen' => ['siakad_program_studi' => false],
    ];

    /** Apakah handler sudah menyatakan prasyaratnya (array kosong = dinyatakan tanpa prasyarat). */
    public static function declares(string $handler): bool
    {
        return array_key_exists($handler, self::RULES);
    }

    /** @return list<string> seluruh key prasyarat yang dirujuk aturan */
    public static function referencedKeys(): array
    {
        return array_values(array_unique(array_merge(...array_values(array_map('array_keys', self::RULES)))));
    }

    /**
     * @return list<array{key: string, name: string, required: bool, ready: bool, running: bool, data_count: int, last_status: ?string, last_synced_at: ?string}>
     */
    public function check(IamApiIntegration $integration): array
    {
        $rules = self::RULES[(string) $integration->sync_handler] ?? [];
        if ($rules === []) {
            return [];
        }
        $sources = IamApiIntegration::query()->whereIn('key', array_keys($rules))->get()->keyBy('key');
        $result = [];
        foreach ($rules as $key => $required) {
            $source = $sources->get($key);
            $target = self::SOURCES[$key];
            $count = is_array($target)
                ? $target[0]::query()->where('tipe', $target[1])->count()
                : $target::query()->count();
            // Status "processing" lebih lama dari masa lock dianggap macet, tidak memblokir.
            $running = $source?->last_status === 'processing'
                && $source->last_synced_at !== null
                && now()->subHour()->lt($source->last_synced_at);
            $result[] = [
                'key' => $key,
                'name' => $source?->name ?? $key,
                'required' => $required,
                'ready' => $count > 0 && !$running,
                'running' => $running,
                'data_count' => $count,
                'last_status' => $source?->last_status,
                'last_synced_at' => $source?->last_synced_at ? \Illuminate\Support\Carbon::parse($source->last_synced_at)->toISOString() : null,
            ];
        }

        return $result;
    }

    /** Tolak bila ada prasyarat wajib yang belum terpenuhi. */
    public function assertMet(IamApiIntegration $integration): void
    {
        $missing = array_filter($this->check($integration), static fn (array $p): bool => $p['required'] && !$p['ready']);
        if ($missing === []) {
            return;
        }
        $names = implode(', ', array_map(
            static fn (array $p): string => $p['name'] . ($p['running'] ? ' (sedang berjalan)' : ' (data masih kosong)'),
            $missing
        ));

        throw new ApiIntegrationSyncException("Sinkronisasi belum bisa dijalankan. Selesaikan dulu: {$names}.", 422);
    }
}
