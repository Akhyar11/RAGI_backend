<?php

namespace Tests\Feature;

use App\Models\IamApiIntegration;
use App\Models\Siakad\Kurikulum;
use App\Models\Siakad\Cpl;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\Rps;
use App\Models\Siakad\RpsReferensi;
use App\Models\Siakad\ProgramStudi;
use App\Models\User;
use Database\Seeders\IAM\IamApiIntegrationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class ObeRpsDokumenSyncTest extends TestCase
{
    use RefreshDatabase;

    private IamApiIntegration $integration;
    private ProgramStudi $prodi;
    private Kurikulum $kurikulum;
    private Cpl $cpl;
    private MataKuliah $mk;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => '\Database\Seeders\IAM\RoleSeeder']);
        \Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => '\Database\Seeders\IAM\PermissionSeeder']);
        $this->seed(IamApiIntegrationSeeder::class);

        $admin = User::factory()->create(['is_active' => true]);
        $admin->roles()->attach(\App\Models\Role::where('slug', 'superadmin')->first()->id);
        Passport::actingAs($admin);

        $this->prodi = ProgramStudi::create(['kode_prodi' => 'TI99', 'nama' => 'Teknik Informatika', 'jenjang' => 'S1', 'is_active' => true, 'id_feeder' => '928ebf72-1544-4df2-8751-dfa52c71c8af']);

        $this->kurikulum = Kurikulum::create(['program_studi_id' => $this->prodi->id, 'kode' => 'K2024', 'id_feeder' => 'uuid-kur-2024', 'nama' => 'Kurikulum 2024', 'tahun_berlaku' => 2024, 'is_active' => true]);

        $this->cpl = Cpl::create(['program_studi_id' => $this->prodi->id, 'kurikulum_id' => $this->kurikulum->id, 'kode_cpl' => 'CPL-01', 'source_id' => 'CPL-S1', 'kategori' => 'sikap', 'deskripsi' => 'x']);

        $this->mk = MataKuliah::create(['kurikulum_id' => $this->kurikulum->id, 'kode_mk' => 'TI101', 'nama' => 'Algoritma', 'total_sks' => 2, 'sks_teori' => 2, 'sks_praktik' => 0, 'semester_anjuran' => 3, 'is_active' => true]);

        $this->integration = IamApiIntegration::where('key', 'siakad_obe_rps_dokumen')->firstOrFail();
        $this->integration->update(['url_api' => 'https://sumber.test/api/obe/rps', 'token' => 'secret', 'auth_type' => 'header_key']);
    }

    private function fakeSource(array $rows): void
    {
        Http::swap(new Factory()); // reset stub sebelumnya (first-match-wins)
        Http::fake(['sumber.test/*' => Http::response([
            'data' => $rows,
            'pagination' => ['current_page' => 1, 'total_pages' => 1],
        ])]);
    }

    private function sync(array $body = []): \Illuminate\Testing\TestResponse
    {
        // Sync berjalan di queue worker: request mengantrekan (202), job dijalankan manual, lalu progres dibaca.
        config(['queue.default' => 'database']);
        \Illuminate\Support\Facades\Queue::fake();
        $res = $this->postJson("/api/admin/api-integrations/{$this->integration->id}/sync", $body);
        if ($res->status() !== 202) {
            return $res;
        }
        $jobs = \Illuminate\Support\Facades\Queue::pushed(\App\Jobs\SyncObeCustomApiJob::class);
        $this->assertCount(1, $jobs);
        $jobs->first()->handle();

        return $this->getJson('/api/admin/api-integrations/student-sync-progress/' . $res->json('data.progress_id'));
    }

    private function row(array $o = []): array
    {
        return array_merge(['source_id' => 'RPS-1', 'kode_rps' => 'R-TI101', 'tahun_ajaran' => '2026/2027', 'kode_mk' => 'TI101',
            'kode_prodi' => $this->prodi->kode_prodi, 'id_feeder_kurikulum' => 'uuid-kur-2024', 'deskripsi_singkat' => 'Isi'], $o);
    }

    public function test_membuat_idempoten_update_dan_rps_disetujui_tidak_diubah(): void
    {
        $this->fakeSource([$this->row(['nidn_pengembang' => '9999999999'])]);
        $this->sync(['preview' => true])->assertJsonPath('data.result.created', 1);
        $this->assertSame(0, Rps::count());

        $this->sync()->assertStatus(200)->assertJsonPath('data.result.created', 1)
            ->assertJsonPath('data.result.skip_reasons.peringatan_dosen_tidak_ditemukan', 1);
        $rps = Rps::firstOrFail();
        $this->assertSame([3, 'draft', 'RPS-1'], [(int) $rps->semester, $rps->status, $rps->source_id]);
        $this->sync()->assertJsonPath('data.result.skip_reasons.tidak_berubah', 1);

        $this->fakeSource([$this->row(['deskripsi_singkat' => 'Baru', 'status' => 'revisi'])]);
        $this->sync()->assertJsonPath('data.result.updated', 1);
        $this->assertSame(['Baru', 'draft'], [$rps->fresh()->deskripsi_singkat, $rps->fresh()->status]);

        // Sumber menyatakan disetujui: status naik, isi ikut pada sync yang sama.
        $this->fakeSource([$this->row(['deskripsi_singkat' => 'Baru', 'status' => 'disetujui'])]);
        $this->sync()->assertJsonPath('data.result.updated', 1);
        $this->assertSame('disetujui', $rps->fresh()->status);
        $this->assertNotNull($rps->fresh()->disetujui_at);

        $this->fakeSource([$this->row(['deskripsi_singkat' => 'Timpa', 'status' => 'draft'])]);
        $this->sync()->assertJsonPath('data.result.skip_reasons.sudah_disetujui', 1);
        $this->assertSame(['Baru', 'disetujui'], [$rps->fresh()->deskripsi_singkat, $rps->fresh()->status]);
    }

    public function test_jenis_pembelajaran_dirujuk_lewat_kode(): void
    {
        RpsReferensi::create(['tipe' => 'jenis_pembelajaran', 'kode' => 'JPB-0001', 'nama' => 'Teori']);
        $this->fakeSource([$this->row(['kode_jenis_pembelajaran' => 'JPB-0001', 'jenis_pembelajaran' => 'Salah'])]);
        $this->sync()->assertJsonPath('data.result.created', 1);
        $this->assertSame('Teori', Rps::firstOrFail()->jenis_pembelajaran);

        $this->fakeSource([$this->row(['kode_jenis_pembelajaran' => 'XXX'])]);
        $this->sync()->assertJsonPath('data.result.skip_reasons.peringatan_jenis_pembelajaran_tidak_ditemukan', 1);
        $this->assertSame('Teori', Rps::firstOrFail()->jenis_pembelajaran);
    }

    public function test_rencana_mingguan_dirujuk_lewat_kode_dan_idempoten(): void
    {
        $ref = fn (string $tipe, string $kode, string $nama) => RpsReferensi::create(['tipe' => $tipe, 'kode' => $kode, 'nama' => $nama, 'program_studi_id' => $this->prodi->id])->id;
        $jenis = $ref('jenis_pembelajaran', 'JPB-0001', 'Teori');
        $bentuk = $ref('bentuk', 'BPB-0001', 'Tatap Muka');
        $metode = $ref('metode', 'C', 'Ceramah');
        $komponen = $ref('komponen', 'KEV-0001', 'UTS');
        $week = ['minggu_ke' => 1, 'kode_jenis_pertemuan' => 'JPB-0001', 'topik_materi' => 'Pengantar', 'kode_komponen' => 'KEV-0001',
            'kode_kriteria' => 'TIDAK', 'bobot_penilaian' => 5, 'aktivitas_luring' => [['kode_bentuk' => 'BPB-0001', 'kode_metode' => 'C', 'waktu_menit' => 100]]];
        $this->fakeSource([$this->row(['mingguan' => [$week, $week, ['minggu_ke' => 99]]])]);

        $this->sync(['preview' => true])->assertJsonPath('data.result.mingguan_created', 1);
        $this->assertSame(0, \App\Models\Siakad\RpsMingguan::count());

        $this->sync()->assertJsonPath('data.result.created', 1)->assertJsonPath('data.result.mingguan_created', 1)
            ->assertJsonPath('data.result.skip_reasons.peringatan_minggu_ganda', 1)
            ->assertJsonPath('data.result.skip_reasons.peringatan_minggu_tidak_valid', 1)
            ->assertJsonPath('data.result.skip_reasons.peringatan_kriteria_tidak_ditemukan', 1);
        $sesi = \App\Models\Siakad\RpsMingguan::firstOrFail();
        $this->assertSame([(string) $jenis, $komponen], [$sesi->jenis_pertemuan, (int) $sesi->komponen_evaluasi_id]);
        $this->assertSame([(string) $bentuk, (string) $metode, 100], [$sesi->aktivitas_luring[0]['bentuk'], $sesi->aktivitas_luring[0]['metode'], $sesi->aktivitas_luring[0]['waktu_menit']]);
        $this->assertSame('Bentuk: Tatap Muka, Metode: Ceramah (100 mnt)', $sesi->bentuk_luring);
        $this->assertSame('-', $sesi->kemampuan_akhir);

        $this->sync()->assertJsonPath('data.result.skip_reasons.tidak_berubah', 1);
        $this->fakeSource([$this->row(['mingguan' => [['minggu_ke' => 1, 'topik_materi' => 'Baru']]])]);
        $this->sync()->assertJsonPath('data.result.updated', 1)->assertJsonPath('data.result.mingguan_updated', 1);
        $this->assertSame(['Baru', $komponen], [$sesi->fresh()->topik_materi, (int) $sesi->fresh()->komponen_evaluasi_id]);
    }

    public function test_dokumen_membawa_cpmk_sub_cpmk_rubrik_dan_referensi(): void
    {
        $this->fakeSource([$this->row([
            'referensi' => [['tipe' => 'metode', 'kode' => 'C', 'nama' => 'Ceramah']],
            'cpmk' => [['kode_cpmk' => 'CPMK-1', 'deskripsi' => 'Mampu', 'cpl_source_id' => 'CPL-S1',
                'sub_cpmk' => [['kode_sub_cpmk' => 'SUB-1', 'deskripsi' => 'Sub'], ['kode_sub_cpmk' => 'SUB-2']]]],
            'rubrik' => [['kode_rubrik' => 'RB-1', 'nama_rubrik' => 'Presentasi', 'kode_cpmk' => 'CPMK-1', 'kriteria' => [['nama_kriteria' => 'Isi', 'bobot_persen' => 50]]]],
            'mingguan' => [['minggu_ke' => 1, 'kode_sub_cpmk' => ['SUB-1'], 'kode_rubrik' => 'RB-1', 'pustaka_ids' => ['utama_1', 'salah'],
                'aktivitas_luring' => [['kode_metode' => 'C', 'waktu_menit' => 50]]]],
        ])]);

        $this->sync(['preview' => true])->assertJsonPath('data.result.rincian.sub_cpmk_created', 1)
            ->assertJsonMissingPath('data.result.skip_reasons.peringatan_sub_cpmk_tidak_ditemukan');
        $this->assertSame([0, 0, 0], [\App\Models\Siakad\Cpmk::count(), \App\Models\Siakad\ObeRubrik::count(), RpsReferensi::count()]);

        $this->sync()->assertJsonPath('data.result.created', 1)->assertJsonPath('data.result.rincian.cpmk_created', 1)
            ->assertJsonPath('data.result.rincian.rubrik_kriteria_created', 1)
            ->assertJsonPath('data.result.rincian.referensi_created', 1)
            ->assertJsonPath('data.result.skip_reasons.peringatan_sub_cpmk_tidak_lengkap', 1)
            ->assertJsonPath('data.result.skip_reasons.peringatan_pustaka_tidak_valid', 1);
        $cpmk = \App\Models\Siakad\Cpmk::firstOrFail();
        $this->assertSame([$this->mk->id, $this->cpl->id], [(int) $cpmk->mata_kuliah_id, (int) $cpmk->cpl_id]);
        $sesi = \App\Models\Siakad\RpsMingguan::firstOrFail();
        $this->assertSame((int) \App\Models\Siakad\SubCpmk::firstOrFail()->id, (int) $sesi->sub_cpmk_id);
        $this->assertSame((int) \App\Models\Siakad\ObeRubrik::firstOrFail()->id, (int) $sesi->rubrik_id);
        $this->assertSame(['utama_1'], $sesi->pustaka_ids);

        $this->sync()->assertJsonPath('data.result.skip_reasons.tidak_berubah', 1);
    }

    public function test_adopsi_manual_dan_validasi_baris(): void
    {
        $manual = Rps::create(['mata_kuliah_id' => $this->mk->id, 'tahun_ajaran' => '2026/2027', 'semester' => 3]);
        $this->fakeSource([
            $this->row(),
            $this->row(['source_id' => 'RPS-2']),
            $this->row(['source_id' => 'RPS-3', 'tahun_ajaran' => '2026']),
            $this->row(['source_id' => 'RPS-4', 'tanggal_penyusunan' => '2026-13-40']),
            $this->row(['source_id' => 'RPS-5', 'semester' => 20]),
            $this->row(['source_id' => 'RPS-6', 'kode_mk' => 'XX']),
            $this->row(['source_id' => null]),
        ]);
        $this->sync()->assertJsonPath('data.result.updated', 1)->assertJsonPath('data.result.created', 0)
            ->assertJsonPath('data.result.skip_reasons.rps_ganda', 1)
            ->assertJsonPath('data.result.skip_reasons.tahun_ajaran_tidak_valid', 1)
            ->assertJsonPath('data.result.skip_reasons.tanggal_tidak_valid', 1)
            ->assertJsonPath('data.result.skip_reasons.semester_tidak_valid', 1)
            ->assertJsonPath('data.result.skip_reasons.mk_tidak_ditemukan', 1)
            ->assertJsonPath('data.result.skip_reasons.identitas_kosong', 1);
        $this->assertSame('RPS-1', $manual->fresh()->source_id);
    }

    public function test_prasyarat_mk_kosong_ditolak_prompt_dan_403(): void
    {
        $show = $this->getJson("/api/admin/api-integrations/{$this->integration->id}")->assertStatus(200);
        $this->assertStringContainsString('Dokumen RPS', $show->json('data.source_prompt'));
        $this->mk->delete();
        $this->fakeSource([$this->row()]);
        $this->sync()->assertStatus(422);

        Passport::actingAs(User::factory()->create(['is_active' => true]));
        $this->sync()->assertStatus(403);
    }

    public function test_anggota_digabung_dari_nidn_dan_nuptk(): void
    {
        $a = \App\Models\Siakad\Dosen::create(['nidn' => '0600000001', 'nama_lengkap' => 'Ber NIDN']);
        $b = \App\Models\Siakad\Dosen::create(['nuptk' => '1111222233334444', 'nama_lengkap' => 'Hanya NUPTK']);
        $c = \App\Models\Siakad\Dosen::create(['nuptk' => '5555666677778888', 'nama_lengkap' => 'NUPTK di field NIDN']);
        $this->fakeSource([$this->row(['nidn_pengembang' => '5555666677778888', 'nidn_anggota' => ['0600000001', '5555666677778888'], 'nuptk_anggota' => ['1111222233334444', '9999999999999999']])]);

        $this->sync()->assertOk();

        $this->assertEqualsCanonicalizing([$a->id, $b->id, $c->id], \App\Models\Siakad\Rps::firstOrFail()->dosen_anggota_ids);
        $this->assertSame($c->id, \App\Models\Siakad\Rps::firstOrFail()->dosen_pengembang_id);
    }
}
