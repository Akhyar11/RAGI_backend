<?php

namespace Tests\Feature;

use App\Models\Lms\KelasLmsSetting;
use App\Models\Lms\LmsSetting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\AbsensiMahasiswa;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPengampu;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\Krs;
use App\Models\Siakad\KrsDetail;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\Pertemuan;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\TahunAkademik;
use App\Models\User;
use App\Services\Siakad\LmsModuleSettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * GAP Phase 5 — Filter tanggal + jurnal monitoring + 3 PDF baru + Gate kehadiran Kartu Ujian.
 */
class GapPhase5PdfPresensiGateTest extends TestCase
{
    use RefreshDatabase;

    protected User $userAdmin;
    protected User $userDosen;
    protected User $userMhs;
    protected ProgramStudi $prodi;
    protected TahunAkademik $ta;
    protected Kelas $kelas;
    protected Mahasiswa $mhs;
    protected Pertemuan $p1;
    protected Pertemuan $p2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();
        app(LmsModuleSettingService::class)->flushCache();

        $this->userAdmin = User::factory()->create(['username' => 'admin.g5', 'email' => 'admin.g5@test.ac.id']);
        $this->userDosen = User::factory()->create(['username' => 'dosen.g5', 'email' => 'dosen.g5@test.ac.id']);
        $this->userMhs = User::factory()->create(['username' => 'mhs.g5', 'email' => 'mhs.g5@test.ac.id']);

        $this->prodi = ProgramStudi::create(['kode_prodi' => 'IF-G5', 'nama' => 'Informatika G5', 'jenjang' => 'S1']);
        $this->ta = TahunAkademik::create([
            'kode' => '20265', 'nama' => '2026/2027 Ganjil', 'semester' => 'ganjil',
            'tahun_mulai' => 2026, 'tahun_selesai' => 2027, 'is_active' => true, 'is_aktif' => true,
        ]);
        $kurikulum = Kurikulum::create([
            'program_studi_id' => $this->prodi->id, 'kode' => 'KUR-G5',
            'nama' => 'Kurikulum G5', 'tahun_berlaku' => 2026, 'is_active' => true,
        ]);
        $mk = MataKuliah::create([
            'kurikulum_id' => $kurikulum->id, 'kode_mk' => 'IF501', 'nama' => 'Keamanan Informasi',
            'sks_teori' => 2, 'sks_praktik' => 1, 'total_sks' => 3, 'semester_anjuran' => 5, 'is_active' => true,
        ]);
        $dosen = Dosen::create([
            'user_id' => $this->userDosen->id, 'program_studi_id' => $this->prodi->id,
            'nidn' => '0055005501', 'nama_lengkap' => 'Dosen PA G5', 'status_aktif' => 'aktif',
        ]);
        $this->mhs = Mahasiswa::create([
            'user_id' => $this->userMhs->id, 'program_studi_id' => $this->prodi->id,
            'nim' => '2026005001', 'nama_lengkap' => 'Mahasiswa G5', 'angkatan' => 2026,
            'status' => 'A', 'status_akademik' => 'aktif', 'dosen_wali_id' => $dosen->id,
        ]);

        $this->kelas = Kelas::create([
            'program_studi_id' => $this->prodi->id, 'mata_kuliah_id' => $mk->id,
            'tahun_akademik_id' => $this->ta->id, 'kode_kelas' => 'IF-5A', 'nama_kelas' => 'IF 5A', 'kapasitas' => 35,
        ]);
        DosenPengampu::create(['kelas_id' => $this->kelas->id, 'dosen_id' => $dosen->id, 'peran' => 'pengampu_utama']);
        KelasLmsSetting::create(['kelas_id' => $this->kelas->id, 'total_pertemuan' => 16, 'batas_min_hadir_persen' => 75]);

        $krs = Krs::create(['mahasiswa_id' => $this->mhs->id, 'tahun_akademik_id' => $this->ta->id, 'status' => 'disetujui', 'total_sks' => 3]);
        KrsDetail::create(['krs_id' => $krs->id, 'kelas_id' => $this->kelas->id, 'status' => 'aktif']);

        $this->p1 = Pertemuan::create([
            'kelas_id' => $this->kelas->id,
            'pertemuan_ke' => 1,
            'tanggal' => '2026-10-05',
            'materi' => 'Kriptografi Klasik',
            'jenis_kegiatan' => 'kuliah',
            'mode_presensi' => 'offline',
            'status_pertemuan' => 'selesai',
            'bukti_pembelajaran_path' => 'lms/bukti_pembelajaran/sample.jpg',
            'bukti_pembelajaran_disk' => 'local',
        ]);
        $this->p2 = Pertemuan::create([
            'kelas_id' => $this->kelas->id,
            'pertemuan_ke' => 2,
            'tanggal' => '2026-10-12',
            'materi' => 'AES & RSA',
            'jenis_kegiatan' => 'kuliah',
            'mode_presensi' => 'online',
            'status_pertemuan' => 'selesai',
        ]);

        AbsensiMahasiswa::create(['pertemuan_id' => $this->p1->id, 'mahasiswa_id' => $this->mhs->id, 'status' => 'hadir', 'is_submitted' => true]);
        AbsensiMahasiswa::create(['pertemuan_id' => $this->p2->id, 'mahasiswa_id' => $this->mhs->id, 'status' => 'alfa', 'is_submitted' => true]);

        $perms = collect([
            'siakad.kelas.read',
            'siakad.kelas.manage',
            'siakad.krs.read',
            'lms.presensi.read',
            'lms.presensi.manage',
            'lms.pengaturan.manage',
        ])->map(fn ($slug) => Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'module' => 'lms', 'action' => 'read'])->id);

        $roleAdmin = Role::firstOrCreate(['slug' => 'admin_gap5'], ['name' => 'Admin Gap 5']);
        $roleAdmin->permissions()->syncWithoutDetaching($perms->all());
        $this->userAdmin->roles()->attach($roleAdmin->id);

        $permKrsRead = Permission::where('slug', 'siakad.krs.read')->value('id');
        $roleMhs = Role::firstOrCreate(['slug' => 'mahasiswa'], ['name' => 'Mahasiswa']);
        $roleMhs->permissions()->syncWithoutDetaching([$permKrsRead]);
        $this->userMhs->roles()->attach($roleMhs->id);

        $permKelasManage = Permission::where('slug', 'siakad.kelas.manage')->value('id');
        $roleDosen = Role::firstOrCreate(['slug' => 'dosen_pengajar'], ['name' => 'Dosen Pengajar']);
        $roleDosen->permissions()->syncWithoutDetaching([$permKelasManage]);
        $this->userDosen->roles()->attach($roleDosen->id);
    }

    public function test_jurnal_monitoring_dan_filter_rentang_tanggal(): void
    {
        Passport::actingAs($this->userAdmin);

        // Rentang tanggal hanya mencakup p1
        $res = $this->getJson('/api/v1/lms/admin/presensi/jurnal-monitoring?tanggal_awal=2026-10-01&tanggal_akhir=2026-10-08')
            ->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.pertemuan_ke', 1)
            ->assertJsonPath('data.0.has_bukti', true);

        $this->assertNotEmpty($res->json('data.0.bukti_pembelajaran_url'));

        // Filter has_bukti = 0 -> hanya p2
        $this->getJson('/api/v1/lms/admin/presensi/jurnal-monitoring?has_bukti=0')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.pertemuan_ke', 2)
            ->assertJsonPath('data.0.has_bukti', false);

        // Filter tanggal pada /admin/presensi/rekap
        $this->getJson('/api/v1/lms/admin/presensi/rekap?tanggal_awal=2026-10-10&tanggal_akhir=2026-10-15')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.pertemuan_ke', 2)
            ->assertJsonPath('data.0.status', 'alfa');

        // Mahasiswa -> 403 di admin monitoring
        Passport::actingAs($this->userMhs);
        $this->getJson('/api/v1/lms/admin/presensi/jurnal-monitoring')->assertStatus(403);
    }

    public function test_cetak_3_laporan_pdf_lanjutan_mengembalikan_application_pdf(): void
    {
        Passport::actingAs($this->userDosen);

        $jurnalPdf = $this->get("/api/v1/lms/kelas/{$this->kelas->id}/cetak/jurnal");
        $jurnalPdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $jurnalPdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', (string) $jurnalPdf->getContent());

        $matriksPdf = $this->get("/api/v1/lms/kelas/{$this->kelas->id}/cetak/matriks-kehadiran");
        $matriksPdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $matriksPdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', (string) $matriksPdf->getContent());

        $lintasMkPdf = $this->get("/api/v1/lms/cetak/rekap-lintas-mk?tahun_akademik_id={$this->ta->id}&program_studi_id={$this->prodi->id}&angkatan=2026");
        $lintasMkPdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $lintasMkPdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', (string) $lintasMkPdf->getContent());
    }

    public function test_gate_kehadiran_kartu_ujian_menolak_jika_persentase_di_bawah_syarat(): void
    {
        // Mahasiswa memiliki 1 hadir dari 2 pertemuan = 50% (< 75% syarat kelas)
        // Saat gate default (false) -> berhasil cetak kartu UTS dan menyertakan evaluasi_kehadiran
        Passport::actingAs($this->userMhs);
        $ok = $this->getJson('/api/v1/siakad/perkuliahan/kartu-ujian?tipe_ujian=UTS')
            ->assertStatus(200)
            ->assertJsonPath('data.evaluasi_kehadiran.0.persen_kehadiran', 50)
            ->assertJsonPath('data.evaluasi_kehadiran.0.memenuhi_syarat', false);
        $this->assertNotEmpty($ok->json('data.token'));

        // Aktifkan gate kehadiran via Pengaturan Modul LMS
        Passport::actingAs($this->userAdmin);
        $this->putJson('/api/v1/lms/pengaturan/modul', [
            LmsSetting::KEY_GATE_KARTU_UJIAN_PRESENSI => true,
        ])->assertStatus(200);

        // Saat gate aktif & kehadiran 50% (< 75%) -> ditolak 422 dengan rincian MK
        Passport::actingAs($this->userMhs);
        $this->getJson('/api/v1/siakad/perkuliahan/kartu-ujian?tipe_ujian=UAS')
            ->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['errors' => ['presensi']]);

        // Setelah pertemuan ke-2 diubah hadir (100%) -> berhasil cetak
        $this->p2->absensi()->where('mahasiswa_id', $this->mhs->id)->update(['status' => 'hadir']);
        $this->getJson('/api/v1/siakad/perkuliahan/kartu-ujian?tipe_ujian=UAS')
            ->assertStatus(200)
            ->assertJsonPath('data.evaluasi_kehadiran.0.persen_kehadiran', 100)
            ->assertJsonPath('data.evaluasi_kehadiran.0.memenuhi_syarat', true);
    }
}
