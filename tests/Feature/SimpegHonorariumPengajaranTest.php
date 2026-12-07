<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPengampu;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\KelasGabunganGroup;
use App\Models\Siakad\KelasGabunganItem;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\Pertemuan;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\TahunAkademik;
use App\Models\Simpeg\GajiDetail;
use App\Models\Simpeg\GajiPegawai;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\PresensiPegawai;
use App\Models\Simpeg\PresensiPeriode;
use App\Models\User;
use Database\Seeders\Simpeg\SimpegPayrollFlexibleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * GAP Phase 6 — SIMPEG Beban Mengajar, Pengecualian Tidak Cetak, Honorarium SKS, & Integrasi Payroll.
 */
class SimpegHonorariumPengajaranTest extends TestCase
{
    use RefreshDatabase;

    protected User $userAdmin;
    protected User $userBiasa;
    protected Pegawai $pegawai;
    protected Dosen $dosen;
    protected TahunAkademik $ta;
    protected ProgramStudi $prodi;
    protected PresensiPeriode $periode;
    protected Kelas $kelasPagi;
    protected Kelas $kelasPetang;
    protected Kelas $kelasGabunganB;
    protected Kelas $kelasExcluded;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $this->seed(SimpegPayrollFlexibleSeeder::class);

        $this->userAdmin = User::factory()->create(['username' => 'admin.honor', 'email' => 'admin.honor@test.ac.id']);
        $this->userBiasa = User::factory()->create(['username' => 'staff.biasa', 'email' => 'staff.biasa@test.ac.id']);

        $perms = collect([
            'simpeg.presensi.pengajaran.read',
            'simpeg.presensi.pengajaran.manage',
            'simpeg.presensi.read',
            'simpeg.presensi.manage',
            'simpeg.payroll.read',
            'simpeg.payroll.create',
            'simpeg.payroll.manage',
        ])->map(fn ($slug) => Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'module' => 'simpeg', 'action' => 'update'])->id);

        $roleAdmin = Role::firstOrCreate(['slug' => 'admin_honor'], ['name' => 'Admin Honor']);
        $roleAdmin->permissions()->syncWithoutDetaching($perms->all());
        $this->userAdmin->roles()->attach($roleAdmin->id);

        $this->prodi = ProgramStudi::create(['kode_prodi' => 'IF-G6', 'nama' => 'Informatika G6', 'jenjang' => 'S1']);
        $this->ta = TahunAkademik::create([
            'kode' => '20266', 'nama' => '2026/2027 Ganjil', 'semester' => 'ganjil',
            'tahun_mulai' => 2026, 'tahun_selesai' => 2027, 'is_active' => true, 'is_aktif' => true,
        ]);
        $kurikulum = Kurikulum::create([
            'program_studi_id' => $this->prodi->id, 'kode' => 'KUR-G6',
            'nama' => 'Kurikulum G6', 'tahun_berlaku' => 2026, 'is_active' => true,
        ]);

        // MK Pagi 4 SKS, MK Petang 4 SKS, MK Pkl (akan dikecualikan) 4 SKS
        $mkPagi = MataKuliah::create([
            'kurikulum_id' => $kurikulum->id, 'kode_mk' => 'IF601', 'nama' => 'Pemrograman Pagi',
            'sks_teori' => 4, 'sks_praktik' => 0, 'total_sks' => 4, 'semester_anjuran' => 5, 'is_active' => true,
        ]);
        $mkPetang = MataKuliah::create([
            'kurikulum_id' => $kurikulum->id, 'kode_mk' => 'IF602', 'nama' => 'Arsitektur Petang',
            'sks_teori' => 4, 'sks_praktik' => 0, 'total_sks' => 4, 'semester_anjuran' => 5, 'is_active' => true,
        ]);
        $mkPkl = MataKuliah::create([
            'kurikulum_id' => $kurikulum->id, 'kode_mk' => 'IF699', 'nama' => 'Kerja Praktik (PKL)',
            'sks_teori' => 4, 'sks_praktik' => 0, 'total_sks' => 4, 'semester_anjuran' => 7, 'is_active' => true,
        ]);

        $this->pegawai = Pegawai::create([
            'nip' => '199001012020011006',
            'nama_lengkap' => 'Dr. Dosen Honor',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap',
            'status' => 'aktif',
            'is_active' => true,
        ]);
        $this->dosen = Dosen::create([
            'pegawai_id' => $this->pegawai->id,
            'program_studi_id' => $this->prodi->id,
            'nidn' => '0066006601',
            'nama_lengkap' => 'Dr. Dosen Honor',
            'status_aktif' => 'aktif',
        ]);

        $this->kelasPagi = Kelas::create([
            'program_studi_id' => $this->prodi->id, 'mata_kuliah_id' => $mkPagi->id,
            'tahun_akademik_id' => $this->ta->id, 'kode_kelas' => 'IF-6A', 'nama_kelas' => 'IF 6A',
            'jam_mulai' => '08:00:00', 'jam_selesai' => '11:00:00', 'sesi_waktu' => 'pagi', 'kapasitas' => 40,
        ]);
        $this->kelasGabunganB = Kelas::create([
            'program_studi_id' => $this->prodi->id, 'mata_kuliah_id' => $mkPagi->id,
            'tahun_akademik_id' => $this->ta->id, 'kode_kelas' => 'IF-6B', 'nama_kelas' => 'IF 6B',
            'jam_mulai' => '08:00:00', 'jam_selesai' => '11:00:00', 'sesi_waktu' => 'pagi', 'kapasitas' => 40,
        ]);
        $this->kelasPetang = Kelas::create([
            'program_studi_id' => $this->prodi->id, 'mata_kuliah_id' => $mkPetang->id,
            'tahun_akademik_id' => $this->ta->id, 'kode_kelas' => 'IF-6M', 'nama_kelas' => 'IF 6M',
            'jam_mulai' => '18:30:00', 'jam_selesai' => '21:00:00', 'sesi_waktu' => 'petang', 'kapasitas' => 40,
        ]);
        $this->kelasExcluded = Kelas::create([
            'program_studi_id' => $this->prodi->id, 'mata_kuliah_id' => $mkPkl->id,
            'tahun_akademik_id' => $this->ta->id, 'kode_kelas' => 'IF-PKL', 'nama_kelas' => 'PKL IF',
            'jam_mulai' => '10:00:00', 'jam_selesai' => '12:00:00', 'kapasitas' => 40,
        ]);

        foreach ([$this->kelasPagi, $this->kelasGabunganB, $this->kelasPetang, $this->kelasExcluded] as $k) {
            DosenPengampu::create(['kelas_id' => $k->id, 'dosen_id' => $this->dosen->id, 'peran' => 'pengampu_utama']);
        }

        // Gabungkan kelasPagi + kelasGabunganB
        $group = KelasGabunganGroup::create([
            'tahun_akademik_id' => $this->ta->id,
            'kode_grup' => 'GAB-6',
            'nama_grup' => 'Gabungan IF 6A+6B',
            'created_by' => $this->userAdmin->id,
        ]);
        KelasGabunganItem::create(['group_id' => $group->id, 'kelas_id' => $this->kelasPagi->id, 'is_primary' => true]);
        KelasGabunganItem::create(['group_id' => $group->id, 'kelas_id' => $this->kelasGabunganB->id, 'is_primary' => false]);

        // Periode SIMPEG (26 Sep - 25 Okt 2026)
        $this->periode = PresensiPeriode::create([
            'nama_periode' => 'Oktober 2026',
            'bulan_tahun' => '2026-10',
            'tanggal_awal' => '2026-09-26',
            'tanggal_akhir' => '2026-10-25',
            'is_locked' => false,
        ]);

        PresensiPegawai::create([
            'presensi_periode_id' => $this->periode->id,
            'pegawai_id' => $this->pegawai->id,
            'tanggal' => '2026-10-05',
            'jam_masuk' => '07:50:00',
            'jam_keluar' => '16:10:00',
            'status_kehadiran' => 'hadir',
        ]);

        // Pertemuan selesai pada 2026-10-05: gabungan 6A+6B (1 tanggal, 1 sesi efektif) & kelasPetang (2026-10-06) & kelasExcluded (2026-10-07)
        Pertemuan::create(['kelas_id' => $this->kelasPagi->id, 'pertemuan_ke' => 1, 'tanggal' => '2026-10-05', 'status_pertemuan' => 'selesai']);
        Pertemuan::create(['kelas_id' => $this->kelasGabunganB->id, 'pertemuan_ke' => 1, 'tanggal' => '2026-10-05', 'status_pertemuan' => 'selesai']);
        Pertemuan::create(['kelas_id' => $this->kelasPetang->id, 'pertemuan_ke' => 1, 'tanggal' => '2026-10-06', 'status_pertemuan' => 'selesai']);
        Pertemuan::create(['kelas_id' => $this->kelasExcluded->id, 'pertemuan_ke' => 1, 'tanggal' => '2026-10-07', 'status_pertemuan' => 'selesai']);
    }

    public function test_kalkulasi_honorarium_sks_gabungan_pengecualian_dan_integrasi_payroll(): void
    {
        Passport::actingAs($this->userAdmin);

        // 1. Konfigurasi beban wajib 4 SKS (total diampu: Gabungan(4) + Petang(4) = 8 SKS -> 4 SKS dibayar = 50% ratio)
        // Tarif pagi gabungan: Rp 75.000/SKS -> 4 * 75.000 = Rp 300.000
        // Tarif petang: Rp 50.000/SKS -> 4 * 50.000 = Rp 200.000
        // Gross = Rp 500.000, Ratio bayar (8-4)/8 = 0.5 -> Honor SKS = Rp 250.000
        // 2 hari distinct (2026-10-05, 2026-10-06) * Transport Rp 25.000 = Rp 50.000
        $this->postJson('/api/simpeg/presensi/pengajaran/beban-mengajar', [
            'dosen_id' => $this->dosen->id,
            'beban_sks_wajib' => 4,
            'tarif_sks_pagi' => 40000,
            'tarif_sks_petang' => 50000,
            'tarif_sks_pagi_gabungan' => 75000,
            'tarif_transport_harian' => 25000,
            'tunjangan_tambahan' => 0,
        ])->assertStatus(201);

        // 2. Kecualikan kelas PKL
        $this->postJson('/api/simpeg/presensi/pengajaran/pengecualian-cetak', [
            'tahun_akademik_id' => $this->ta->id,
            'kelas_id' => $this->kelasExcluded->id,
            'keterangan' => 'PKL tidak masuk honor tatap muka',
        ])->assertStatus(201);

        // 3. Cek kalkulasi JSON
        $rekapRes = $this->getJson('/api/simpeg/presensi/pengajaran/honorarium-rekap?tanggal_awal=2026-09-26&tanggal_akhir=2026-10-25')
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.total_sks_diampu', 8)
            ->assertJsonPath('data.0.beban_sks_wajib', 4)
            ->assertJsonPath('data.0.sks_dibayar', 4)
            ->assertJsonPath('data.0.total_pertemuan', 2) // 6A+6B dihitung 1x + Petang 1x; PKL di-skip
            ->assertJsonPath('data.0.pertemuan_gabungan', 1)
            ->assertJsonPath('data.0.pertemuan_petang', 1)
            ->assertJsonPath('data.0.jumlah_hari_mengajar', 2)
            ->assertJsonPath('data.0.excluded_kelas_count', 1);

        $this->assertEquals(250000.0, (float) $rekapRes->json('data.0.total_honor_sks'));
        $this->assertEquals(50000.0, (float) $rekapRes->json('data.0.total_transport'));
        $this->assertEquals(300000.0, (float) $rekapRes->json('data.0.total_honor_bersih'));

        // 4. Jalankan Export XLSX
        $xlsxRes = $this->get('/api/simpeg/presensi/pengajaran/honorarium-export?tanggal_awal=2026-09-26&tanggal_akhir=2026-10-25');
        $xlsxRes->assertStatus(200);
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $xlsxRes->headers->get('Content-Type')
        );

        // 5. Jalankan SIMPEG Payroll Bundle dan pastikan honor SKS + transport masuk ke GajiPegawai & GajiDetail
        $this->postJson("/api/simpeg/presensi/{$this->periode->id}/payroll")
            ->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $gaji = GajiPegawai::where('pegawai_id', $this->pegawai->id)
            ->where('periode_bulan_tahun', '2026-10')
            ->firstOrFail();

        $this->assertEquals(250000.0, (float) $gaji->total_honor_sks);
        $this->assertEquals(8.0, (float) $gaji->total_sks_diampu);
        $this->assertEquals(50000.0, (float) $gaji->total_biaya_transport);

        $this->assertTrue(
            GajiDetail::where('gaji_pegawai_id', $gaji->id)
                ->where('nama_komponen', 'Honorarium Mengajar SKS')
                ->where('nominal', 250000.0)
                ->exists()
        );
        $this->assertTrue(
            GajiDetail::where('gaji_pegawai_id', $gaji->id)
                ->where('nama_komponen', 'Transport & Tunjangan Mengajar')
                ->where('nominal', 50000.0)
                ->exists()
        );
    }

    public function test_rbac_endpoint_beban_mengajar_dan_pengecualian_menolak_user_tanpa_izin(): void
    {
        Passport::actingAs($this->userBiasa);

        $this->getJson('/api/simpeg/presensi/pengajaran/beban-mengajar')->assertStatus(403);
        $this->postJson('/api/simpeg/presensi/pengajaran/beban-mengajar', [
            'dosen_id' => $this->dosen->id,
            'beban_sks_wajib' => 12,
            'tarif_sks_pagi' => 50000,
            'tarif_sks_petang' => 60000,
        ])->assertStatus(403);
        $this->getJson('/api/simpeg/presensi/pengajaran/honorarium-rekap')->assertStatus(403);
    }
}
