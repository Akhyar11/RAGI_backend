<?php

namespace Tests\Feature;

use App\Models\Siakad\DistribusiMengajar;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\MasterKelas;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\Rps;
use App\Services\Siakad\KelasSumberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SiakadKelasSumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_dosen_rps_tahun_sama_didahulukan_atas_distribusi(): void
    {
        $waktu = ['created_at' => now(), 'updated_at' => now()];
        $fakultas = DB::table('siakad_fakultas')->insertGetId(['kode' => 'FT', 'nama' => 'Teknik', 'is_active' => true] + $waktu);
        $prodi = DB::table('siakad_program_studi')->insertGetId(['fakultas_id' => $fakultas, 'kode_prodi' => 'TI', 'nama' => 'Informatika', 'jenjang' => 'D4', 'is_active' => true] + $waktu);
        $ta = DB::table('siakad_tahun_akademik')->insertGetId(['kode' => '20262', 'nama' => '2026/2027 Genap', 'tahun_mulai' => 2026, 'tahun_selesai' => 2027, 'is_active' => true] + $waktu);
        $kurikulum = DB::table('siakad_kurikulum')->insertGetId(['program_studi_id' => $prodi, 'kode' => 'K26', 'nama' => 'K26', 'tahun_berlaku' => 2026, 'total_sks_lulus' => 144] + $waktu);
        $mk = MataKuliah::create(['kurikulum_id' => $kurikulum, 'kode_mk' => 'TI101', 'nama' => 'Basis Data', 'sks_teori' => 3, 'total_sks' => 3, 'semester_anjuran' => 4]);
        [$a, $b] = collect(['A', 'B'])->map(fn ($n) => Dosen::create(['nama_lengkap' => "Dosen {$n}", 'nidn' => "00{$n}", 'program_studi_id' => $prodi])->id)->all();
        $rombel = MasterKelas::create(['program_studi_id' => $prodi, 'nama_kelas' => '25A', 'tahun_angkatan' => 2025])->id;
        DistribusiMengajar::create([
            'program_studi_id' => $prodi, 'tahun_akademik_id' => $ta, 'mata_kuliah_id' => $mk->id, 'kelas_ids' => [$rombel], 'is_active' => true,
            'dosen_anggota_details' => [['dosen_id' => $a, 'sks' => 3, 'kelas_ids' => [$rombel]]],
        ]);
        $sumber = app(KelasSumberService::class);
        $rps = fn (string $tahun, string $status) => Rps::create(['mata_kuliah_id' => $mk->id, 'kode_rps' => "R-{$tahun}-{$status}", 'tahun_ajaran' => $tahun, 'semester' => 4, 'status' => $status, 'dosen_pengembang_id' => $b]);

        // RPS tahun lain atau masih draft diabaikan.
        $rps('2025/2026', Rps::STATUS_DISETUJUI);
        $rps('2026/2027', 'draft');
        $this->assertSame($a, $sumber->dosenWajib($mk->id, $ta, [$prodi], [$rombel])['dosen_id']);
        $this->assertNull($sumber->daftar($ta, $prodi)[0]['rps']);

        $rps('2026/2027', Rps::STATUS_DISETUJUI);
        $this->assertSame($b, $sumber->dosenWajib($mk->id, $ta, [$prodi], [$rombel])['dosen_id']);
        $this->assertSame('25A', $sumber->daftar($ta, $prodi)[0]['rombel'][0]['nama']);
        $this->assertSame([999], $sumber->rombelDiLuarDistribusi($mk->id, $ta, [$prodi], [$rombel, 999]));
    }
}
