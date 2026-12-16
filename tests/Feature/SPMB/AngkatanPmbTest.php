<?php

namespace Tests\Feature\SPMB;

use App\Models\Siakad\TahunAkademik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AngkatanPmbTest extends TestCase
{
    use RefreshDatabase;

    public function test_angkatan_adalah_tahun_akhir_tahun_akademik_aktif(): void
    {
        TahunAkademik::query()->delete();
        TahunAkademik::create([
            'kode' => '20261', 'nama' => '2026/2027 Ganjil', 'semester' => 'ganjil',
            'tahun_mulai' => 2026, 'tahun_selesai' => 2027, 'is_active' => true,
        ]);

        $this->assertSame(2027, TahunAkademik::angkatanPmb());
    }
}
