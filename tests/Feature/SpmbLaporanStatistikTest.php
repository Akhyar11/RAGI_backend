<?php

namespace Tests\Feature;

use App\Http\Controllers\API\Spmb\LaporanSpmbController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class SpmbLaporanStatistikTest extends TestCase
{
    use RefreshDatabase;

    public function test_statistik_mengembalikan_agregat_grafik(): void
    {
        $user = new class
        {
            public function hasPermission(string $slug): bool
            {
                return $slug === 'spmb.laporan.read';
            }
        };
        $request = Request::create('/api/spmb/laporan/statistik');
        $request->setUserResolver(fn () => $user);

        $data = app(LaporanSpmbController::class)->statistik($request)->getData(true)['data'];

        foreach (['funnel_data', 'per_kode_diskon', 'tren_harian', 'waktu_daftar', 'peminat_prodi', 'per_jalur', 'per_pembayaran', 'per_jenis_kelamin', 'per_sumber_info', 'per_asal_sekolah'] as $key) {
            $this->assertArrayHasKey($key, $data);
        }
    }
}
