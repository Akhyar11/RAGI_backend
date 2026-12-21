<?php

namespace Tests\Feature;

use App\Models\Lms\ForumPost;
use App\Models\Lms\ForumTopik;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\DosenPengampu;
use App\Models\Siakad\Kelas;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\Pertemuan;
use App\Models\Siakad\ProgramStudi;
use App\Models\Siakad\Rps;
use App\Models\Siakad\TahunAkademik;
use App\Models\Simpeg\BebanMengajarDosen;
use App\Models\User;
use App\Services\Simpeg\HonorariumPengajaranService;
use App\Services\Simpeg\PresensiPengajaranService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Passport\Passport;
use Tests\TestCase;

class LmsFeedbackImprovementsTest extends TestCase
{
    use RefreshDatabase;

    protected User $userDosen;
    protected Kelas $kelas;
    protected MataKuliah $mk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $this->userDosen = User::factory()->create([
            'username' => 'dosen.feedback',
            'email' => 'dosen.feedback@test.ac.id',
        ]);

        $prodi = ProgramStudi::create(['kode_prodi' => 'IF-FB', 'nama' => 'Informatika Feedback', 'jenjang' => 'S1']);
        $ta = TahunAkademik::create([
            'kode' => '20261', 'nama' => '2026/2027 Ganjil', 'semester' => 'ganjil',
            'tahun_mulai' => 2026, 'tahun_selesai' => 2027, 'is_aktif' => true,
        ]);
        $kurikulum = Kurikulum::create([
            'program_studi_id' => $prodi->id, 'kode' => 'KUR-FB',
            'nama' => 'Kurikulum Feedback', 'tahun_berlaku' => 2026, 'is_active' => true,
        ]);
        $this->mk = MataKuliah::create([
            'kurikulum_id' => $kurikulum->id, 'kode_mk' => 'IF901', 'nama' => 'MK Feedback',
            'sks_teori' => 2, 'sks_praktik' => 0, 'total_sks' => 2, 'semester_anjuran' => 2, 'is_active' => true,
        ]);
        $dosen = Dosen::create([
            'user_id' => $this->userDosen->id, 'program_studi_id' => $prodi->id,
            'nidn' => '0099887766', 'nama_lengkap' => 'Dosen Feedback', 'status_aktif' => 'aktif',
        ]);
        $this->kelas = Kelas::create([
            'program_studi_id' => $prodi->id, 'mata_kuliah_id' => $this->mk->id,
            'tahun_akademik_id' => $ta->id, 'kode_kelas' => 'IF-FB-A',
            'nama_kelas' => 'Kelas Feedback A', 'kapasitas' => 30,
        ]);
        DosenPengampu::create(['kelas_id' => $this->kelas->id, 'dosen_id' => $dosen->id, 'peran' => 'pengampu_utama']);

        $role = Role::firstOrCreate(['slug' => 'dosen_pengajar'], ['name' => 'Dosen Pengajar']);
        foreach ([
            'siakad.nilai.manage' => 'update',
            'siakad.kelas.read' => 'read',
            'lms.forum.read' => 'read',
            'lms.forum.create' => 'create',
        ] as $slug => $action) {
            $perm = Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'module' => 'siakad', 'action' => $action]);
            $role->permissions()->syncWithoutDetaching([$perm->id]);
        }
        $this->userDosen->roles()->attach($role->id);
    }

    public function test_bank_soal_bisa_dibuat_tanpa_rps_dan_kategori_duplikat_ditolak(): void
    {
        Passport::actingAs($this->userDosen);

        $kat1 = $this->postJson('/api/v1/siakad/obe/soal-kategori', ['nama' => 'Latihan Mandiri'])
            ->assertStatus(201);
        $kategoriId = $kat1->json('data.id');

        // Duplikat case-insensitive ditolak dengan 422 yang jelas
        $this->postJson('/api/v1/siakad/obe/soal-kategori', ['nama' => 'latihan mandiri'])
            ->assertStatus(422)
            ->assertJsonPath('errors.nama.0', 'Nama kategori sudah ada.');

        // Buat bank soal tanpa rps_id
        $soalRes = $this->postJson('/api/v1/siakad/obe/soal', [
            'kategori_id' => $kategoriId,
            'tipe_soal' => 'uraian',
            'tingkat_kesulitan' => 'mudah',
            'pertanyaan' => 'Apa itu polymorphism?',
            'bobot' => 15,
        ])->assertStatus(201);

        $soalId = $soalRes->json('data.id');
        $this->assertDatabaseHas('siakad_bank_soal', [
            'id' => $soalId,
            'rps_id' => null,
            'kategori_id' => $kategoriId,
        ]);

        // Update bank soal tetap sah tanpa rps_id
        $this->putJson("/api/v1/siakad/obe/soal/{$soalId}", [
            'tipe_soal' => 'uraian',
            'tingkat_kesulitan' => 'sedang',
            'pertanyaan' => 'Jelaskan polymorphism dalam OOP.',
            'bobot' => 20,
        ])->assertStatus(200);
    }

    public function test_overview_kelas_mengembalikan_status_approval_rps(): void
    {
        Passport::actingAs($this->userDosen);

        // Sebelum ada RPS
        $this->getJson("/api/v1/lms/kelas/{$this->kelas->id}/overview")
            ->assertStatus(200)
            ->assertJsonPath('data.rps_status.has_rps', false)
            ->assertJsonPath('data.rps_status.is_approved', false)
            ->assertJsonPath(
                'data.rps_status.siakad_rps_path',
                "/siakad/obe/rps/kelola/create?mata_kuliah_id={$this->mk->id}&from=/lms/{$this->kelas->id}"
            )
            ->assertJsonPath(
                'data.rps_status.siakad_rps_list_path',
                "/siakad/dosen/rps?mata_kuliah_id={$this->mk->id}"
            );

        // Ada RPS namun masih draft
        $rps = Rps::create([
            'mata_kuliah_id' => $this->mk->id,
            'kode_rps' => 'RPS-IF901',
            'status' => 'draft',
        ]);

        $this->getJson("/api/v1/lms/kelas/{$this->kelas->id}/overview")
            ->assertStatus(200)
            ->assertJsonPath('data.rps_status.has_rps', true)
            ->assertJsonPath('data.rps_status.rps_id', $rps->id)
            ->assertJsonPath('data.rps_status.status', 'draft')
            ->assertJsonPath('data.rps_status.is_approved', false)
            ->assertJsonPath(
                'data.rps_status.siakad_rps_path',
                "/siakad/obe/rps/{$rps->id}?from=/lms/{$this->kelas->id}"
            );

        // Disetujui Kaprodi
        $rps->update(['status' => 'disetujui']);

        $this->getJson("/api/v1/lms/kelas/{$this->kelas->id}/overview")
            ->assertStatus(200)
            ->assertJsonPath('data.rps_status.is_approved', true);
    }

    public function test_forum_list_post_mendukung_latest_delta_since_dan_before_id(): void
    {
        Passport::actingAs($this->userDosen);

        $topik = ForumTopik::create([
            'kelas_id' => $this->kelas->id,
            'judul' => 'Diskusi Efisiensi',
            'dibuat_oleh' => $this->userDosen->id,
        ]);

        $p1 = ForumPost::create(['topik_id' => $topik->id, 'user_id' => $this->userDosen->id, 'nama_penulis' => 'Dosen', 'isi' => 'Pesan 1']);
        $p2 = ForumPost::create(['topik_id' => $topik->id, 'user_id' => $this->userDosen->id, 'nama_penulis' => 'Dosen', 'isi' => 'Pesan 2']);
        $p3 = ForumPost::create(['topik_id' => $topik->id, 'user_id' => $this->userDosen->id, 'nama_penulis' => 'Dosen', 'isi' => 'Pesan 3']);

        // 1. Mode latest per_page=2 hanya ambil P2 & P3 secara kronologis + flag has_more_older
        $latest = $this->getJson("/api/v1/lms/forum/{$topik->id}/post?latest=1&per_page=2")
            ->assertStatus(200)
            ->assertJsonPath('meta.mode', 'latest')
            ->assertJsonPath('meta.has_more_older', true)
            ->assertJsonPath('meta.total', 3);
        $this->assertSame([$p2->id, $p3->id], collect($latest->json('data'))->pluck('id')->all());

        // 2. Mode before_id mengambil pesan lebih lama (P1)
        $older = $this->getJson("/api/v1/lms/forum/{$topik->id}/post?before_id={$p2->id}&per_page=2")
            ->assertStatus(200)
            ->assertJsonPath('meta.mode', 'older')
            ->assertJsonPath('meta.has_more_older', false);
        $this->assertSame([$p1->id], collect($older->json('data'))->pluck('id')->all());

        // 3. Delta sync tanpa perubahan mengembalikan kosong
        $sinceTime = Carbon::now()->addSecond()->toIso8601String();
        $emptyDelta = $this->getJson("/api/v1/lms/forum/{$topik->id}/post?since=" . urlencode($sinceTime) . "&after_id={$p3->id}")
            ->assertStatus(200)
            ->assertJsonPath('meta.mode', 'delta');
        $this->assertCount(0, $emptyDelta->json('data'));

        // 4. Balasan baru pada P1 tertangkap lewat delta `since`
        $this->travel(3)->seconds();
        ForumPost::create([
            'topik_id' => $topik->id,
            'parent_id' => $p1->id,
            'user_id' => $this->userDosen->id,
            'nama_penulis' => 'Dosen',
            'isi' => 'Balasan pada P1',
        ]);

        $replyDelta = $this->getJson("/api/v1/lms/forum/{$topik->id}/post?since=" . urlencode($sinceTime) . "&after_id={$p3->id}")
            ->assertStatus(200);
        $this->assertSame([$p1->id], collect($replyDelta->json('data'))->pluck('id')->all());
        $this->assertCount(1, $replyDelta->json('data.0.balasan'));
    }

    public function test_team_teaching_mencatat_dosen_pengajar_per_sesi_dan_memisah_honorarium(): void
    {
        $roleDosen = Role::firstOrCreate(['slug' => 'dosen_pengajar'], ['name' => 'Dosen Pengajar']);
        foreach (['siakad.kelas.manage' => 'update', 'siakad.kelas.read' => 'read'] as $slug => $action) {
            $perm = Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'module' => 'siakad', 'action' => $action]);
            $roleDosen->permissions()->syncWithoutDetaching([$perm->id]);
        }

        $userB = User::factory()->create(['username' => 'dosen.team.b', 'email' => 'dosen.b@test.ac.id']);
        $userB->roles()->attach($roleDosen->id);

        $dosenA = Dosen::where('user_id', $this->userDosen->id)->firstOrFail();
        $dosenB = Dosen::create([
            'user_id' => $userB->id,
            'program_studi_id' => $dosenA->program_studi_id,
            'nidn' => '0011223344',
            'nama_lengkap' => 'Dosen Team B',
            'status_aktif' => 'aktif',
        ]);
        $dosenLuar = Dosen::create([
            'program_studi_id' => $dosenA->program_studi_id,
            'nidn' => '0055667788',
            'nama_lengkap' => 'Dosen Luar Kelas',
            'status_aktif' => 'aktif',
        ]);

        DosenPengampu::create(['kelas_id' => $this->kelas->id, 'dosen_id' => $dosenB->id, 'peran' => 'pengampu_pendamping']);

        $p1 = Pertemuan::create([
            'kelas_id' => $this->kelas->id,
            'pertemuan_ke' => 1,
            'tanggal' => '2026-10-05',
            'materi' => 'Sesi 1',
            'status_pertemuan' => Pertemuan::STATUS_SELESAI,
        ]);
        $p2 = Pertemuan::create([
            'kelas_id' => $this->kelas->id,
            'pertemuan_ke' => 2,
            'tanggal' => '2026-10-12',
            'materi' => 'Sesi 2',
            'status_pertemuan' => Pertemuan::STATUS_SELESAI,
        ]);

        // Dosen A mengisi jurnal P1 -> tercatat dosen_pengajar_id = $dosenA->id
        Passport::actingAs($this->userDosen);
        $getJurnal = $this->getJson("/api/v1/lms/kelas/{$this->kelas->id}/pertemuan/{$p1->id}/jurnal")
            ->assertStatus(200);
        $this->assertCount(2, $getJurnal->json('data.dosen_pengajar_options'));

        $this->putJson("/api/v1/lms/kelas/{$this->kelas->id}/pertemuan/{$p1->id}/jurnal", [
            'pertemuan_ke' => 1,
            'tanggal' => '2026-10-05',
            'materi' => 'Sesi 1 oleh Dosen A',
            'status_pertemuan' => Pertemuan::STATUS_SELESAI,
        ])->assertStatus(200)
          ->assertJsonPath('data.jurnal.dosen_pengajar_id', $dosenA->id);

        // Tidak boleh memilih dosen yang bukan tim pengampu kelas
        $this->putJson("/api/v1/lms/kelas/{$this->kelas->id}/pertemuan/{$p1->id}/jurnal", [
            'pertemuan_ke' => 1,
            'tanggal' => '2026-10-05',
            'materi' => 'Invalid Dosen',
            'dosen_pengajar_id' => $dosenLuar->id,
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['dosen_pengajar_id']);

        // Dosen B mengisi jurnal P2 -> tercatat dosen_pengajar_id = $dosenB->id
        Passport::actingAs($userB);
        $this->putJson("/api/v1/lms/kelas/{$this->kelas->id}/pertemuan/{$p2->id}/jurnal", [
            'pertemuan_ke' => 2,
            'tanggal' => '2026-10-12',
            'materi' => 'Sesi 2 oleh Dosen B',
            'status_pertemuan' => Pertemuan::STATUS_SELESAI,
        ])->assertStatus(200)
          ->assertJsonPath('data.jurnal.dosen_pengajar_id', $dosenB->id);

        // Honorarium SIMPEG menghitung hanya sesi yang diajar masing-masing
        foreach ([$dosenA, $dosenB] as $d) {
            BebanMengajarDosen::create([
                'dosen_id' => $d->id,
                'beban_sks_wajib' => 0,
                'tarif_sks_pagi' => 100000,
                'is_active' => true,
            ]);
        }

        $honorService = app(HonorariumPengajaranService::class);
        $rekapA = $honorService->hitungUntukDosen($dosenA, '2026-10-01', '2026-10-31');
        $rekapB = $honorService->hitungUntukDosen($dosenB, '2026-10-01', '2026-10-31');

        $this->assertSame(1, $rekapA['pertemuan_pagi']);
        $this->assertSame($p1->id, $rekapA['rincian_sesi'][0]['pertemuan_id']);
        $this->assertSame(1, $rekapB['pertemuan_pagi']);
        $this->assertSame($p2->id, $rekapB['rincian_sesi'][0]['pertemuan_id']);

        // PresensiPengajaranService memfilter pertemuan per dosen pengajar sesi
        $presensiList = app(PresensiPengajaranService::class)->report([
            'tanggal_awal' => '2026-10-01',
            'tanggal_akhir' => '2026-10-31',
            'search' => 'Dosen Team B',
        ]);
        $bRow = collect($presensiList->items())->firstWhere('dosen_id', $dosenB->id);
        $this->assertNotNull($bRow);
        $this->assertSame(1, $bRow['pertemuan_terlaksana']);
    }
}
