<?php

namespace Tests\Feature\Sippm;

use App\Models\Role;
use App\Models\Siakad\Fakultas;
use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\HkiDanBuku;
use App\Models\Sippm\KontrakKegiatan;
use App\Models\Sippm\LaporanKegiatan;
use App\Models\Sippm\MonevHibah;
use App\Models\Sippm\PencairanDanaHibah;
use App\Models\Sippm\PengumumanHibah;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\PublikasiIlmiah;
use App\Models\Sippm\RubrikIndikator;
use App\Models\Sippm\SkemaKegiatan;
use App\Models\User;
use Database\Seeders\IAM\PermissionSeeder;
use Database\Seeders\IAM\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SippmDosenTendikRbacTest extends TestCase
{
    use RefreshDatabase;

    private User $adminLppm;
    private User $dosenOwner;
    private User $dosenOther;
    private User $tendikMember;
    private User $tendikOutsider;
    private Pegawai $pegawaiDosenOwner;
    private Pegawai $pegawaiDosenOther;
    private Pegawai $pegawaiTendikMember;
    private Pegawai $pegawaiTendikOutsider;
    private PeriodeHibah $periode;
    private SkemaKegiatan $skema;
    private ProposalKegiatan $proposalOwner;
    private ProposalKegiatan $proposalOther;
    private KontrakKegiatan $kontrakOwner;
    private MonevHibah $monevOwner;
    private RubrikIndikator $rubrik;
    private PengumumanHibah $pengumuman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        app(RoleSeeder::class)->run();
        app(PermissionSeeder::class)->run();

        $fakultas = Fakultas::create(['kode' => 'FT', 'nama' => 'Fakultas Teknik', 'is_active' => true]);
        $prodi = ProgramStudi::create([
            'fakultas_id' => $fakultas->id,
            'kode_prodi' => 'TI',
            'nama' => 'Teknologi Informasi',
            'jenjang' => 'S1',
            'is_active' => true,
        ]);

        $this->adminLppm = User::create([
            'username' => 'lppm_admin',
            'email' => 'lppm@test.ac.id',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $this->adminLppm->roles()->sync([Role::where('slug', 'admin_lppm')->firstOrFail()->id]);

        $this->dosenOwner = User::create([
            'username' => 'dosen_owner',
            'email' => 'dosen.owner@test.ac.id',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $this->dosenOwner->roles()->sync([Role::where('slug', 'dosen')->firstOrFail()->id]);

        $this->dosenOther = User::create([
            'username' => 'dosen_other',
            'email' => 'dosen.other@test.ac.id',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $this->dosenOther->roles()->sync([Role::where('slug', 'dosen')->firstOrFail()->id]);

        $this->tendikMember = User::create([
            'username' => 'tendik_member',
            'email' => 'tendik.member@test.ac.id',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $this->tendikMember->roles()->sync([Role::where('slug', 'tendik')->firstOrFail()->id]);

        $this->tendikOutsider = User::create([
            'username' => 'tendik_outsider',
            'email' => 'tendik.outsider@test.ac.id',
            'password' => bcrypt('password'),
            'is_active' => true,
            'is_verified' => true,
        ]);
        $this->tendikOutsider->roles()->sync([Role::where('slug', 'tendik')->firstOrFail()->id]);

        $this->pegawaiDosenOwner = Pegawai::create([
            'user_id' => $this->dosenOwner->id,
            'nip' => '198501012015011001',
            'nidn' => '0601018501',
            'nama_lengkap' => 'Dosen Owner',
            'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'sister_id_sdm' => 'sdm-dosen-owner',
        ]);

        $this->pegawaiDosenOther = Pegawai::create([
            'user_id' => $this->dosenOther->id,
            'nip' => '198601012016011002',
            'nidn' => '0601018602',
            'nama_lengkap' => 'Dosen Other',
            'jenis_kelamin' => 'P',
            'jenis_pegawai' => 'dosen',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
            'sister_id_sdm' => 'sdm-dosen-other',
        ]);

        $this->pegawaiTendikMember = Pegawai::create([
            'user_id' => $this->tendikMember->id,
            'nip' => '199201012019011003',
            'nama_lengkap' => 'Tendik Anggota',
            'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'tendik',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);

        $this->pegawaiTendikOutsider = Pegawai::create([
            'user_id' => $this->tendikOutsider->id,
            'nip' => '199301012020011004',
            'nama_lengkap' => 'Tendik Luar',
            'jenis_kelamin' => 'P',
            'jenis_pegawai' => 'tendik',
            'status_kepegawaian' => 'tetap_yayasan',
            'status' => 'aktif',
        ]);

        $this->periode = PeriodeHibah::create([
            'tahun_anggaran' => '2026',
            'nama_gelombang' => 'Gelombang 1',
            'tgl_buka_proposal' => '2026-01-01',
            'tgl_tutup_proposal' => '2026-12-31',
            'is_active' => true,
        ]);

        $this->skema = SkemaKegiatan::create([
            'kode' => 'PDP',
            'nama' => 'Penelitian Dosen Pemula',
            'tipe' => 'penelitian',
            'sumber_dana' => 'internal',
            'maksimal_anggaran' => 15000000,
            'is_active' => true,
        ]);

        $this->rubrik = RubrikIndikator::create([
            'tipe_reviewer' => 'kaprodi',
            'nama_indikator' => 'Kebaruan Riset',
            'bobot' => 50,
            'skor_minimal_default' => 70,
            'is_active' => true,
        ]);

        $this->pengumuman = PengumumanHibah::create([
            'periode_id' => $this->periode->id,
            'jenis_pengumuman' => 'penerimaan',
            'nomor_surat' => '001/UPPM/2026',
            'hal_surat' => 'Pengumuman Hibah Internal 2026',
            'tgl_surat' => '2026-02-01',
            'tahun_anggaran' => '2026',
            'tgl_buka_proposal' => '2026-02-01',
            'tgl_tutup_proposal' => '2026-03-01',
            'nama_ketua_uppm' => 'Ketua UPPM',
            'nama_direktur' => 'Direktur',
            'status' => 'draft',
            'created_by' => $this->adminLppm->id,
        ]);

        $this->proposalOwner = ProposalKegiatan::create([
            'periode_id' => $this->periode->id,
            'skema_id' => $this->skema->id,
            'ketua_pegawai_id' => $this->pegawaiDosenOwner->id,
            'program_studi_id' => $prodi->id,
            'kode_proposal' => 'PRP-2026-001',
            'jenis_kegiatan' => 'penelitian',
            'judul' => 'Proposal Riset Dosen Owner',
            'abstrak' => 'Abstrak penelitian dosen owner yang cukup panjang untuk validasi sistem.',
            'rumpun_ilmu' => 'Informatika',
            'anggaran_diajukan' => 10000000,
            'status' => 'draft',
        ]);

        $this->proposalOwner->anggota()->create([
            'jenis_tim' => 'tendik',
            'pegawai_id' => $this->pegawaiTendikMember->id,
            'peran_dalam_tim' => 'Teknisi Lab',
        ]);

        $this->proposalOther = ProposalKegiatan::create([
            'periode_id' => $this->periode->id,
            'skema_id' => $this->skema->id,
            'ketua_pegawai_id' => $this->pegawaiDosenOther->id,
            'program_studi_id' => $prodi->id,
            'kode_proposal' => 'PRP-2026-002',
            'jenis_kegiatan' => 'penelitian',
            'judul' => 'Proposal Riset Dosen Lain',
            'abstrak' => 'Abstrak penelitian dosen lain yang tidak boleh diakses dosen owner.',
            'rumpun_ilmu' => 'Informatika',
            'anggaran_diajukan' => 10000000,
            'status' => 'lolos',
        ]);

        $this->kontrakOwner = KontrakKegiatan::create([
            'proposal_id' => $this->proposalOwner->id,
            'nomor_kontrak' => '001/UPPM/PN/I/2026',
            'dana_disetujui' => 10000000,
            'tgl_mulai' => '2026-03-01',
            'tgl_selesai' => '2026-09-01',
            'status_spk' => 'pending',
            'status' => 'aktif',
        ]);

        PencairanDanaHibah::create([
            'kontrak_id' => $this->kontrakOwner->id,
            'periode_id' => $this->periode->id,
            'termin_ke' => 1,
            'persen_pencairan' => 70,
            'nominal' => 7000000,
            'status' => 'cair',
            'status_termin' => 'already_disburse',
        ]);

        PencairanDanaHibah::create([
            'kontrak_id' => $this->kontrakOwner->id,
            'periode_id' => $this->periode->id,
            'termin_ke' => 2,
            'persen_pencairan' => 30,
            'nominal' => 3000000,
            'status' => 'cair',
            'status_termin' => 'already_disburse',
        ]);

        $this->monevOwner = MonevHibah::create([
            'proposal_id' => $this->proposalOwner->id,
            'kontrak_id' => $this->kontrakOwner->id,
            'lokasi_jenis' => 'laboratorium',
            'cara_pemantauan' => 'kunjungan_laboratorium',
            'capaian_tahapan' => 'pelaksanaan',
            'persentase_capaian' => 80,
            'kesesuaian_waktu' => true,
            'publikasi_ada' => false,
            'potensi_hki' => 'tidak_ada',
            'status_bahan_ajar' => 'tidak_ada',
            'penilaian_umum' => 'Berjalan baik',
            'status_monev' => 'selesai',
        ]);

        LaporanKegiatan::create([
            'kontrak_id' => $this->kontrakOwner->id,
            'jenis_laporan' => 'akhir',
            'file_laporan' => 'sippm/laporan_akhir/dokumen/dummy.pdf',
            'persentase_capaian' => 100,
            'status_verifikasi' => 'diajukan',
        ]);

        PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiDosenOwner->id,
            'proposal_id' => $this->proposalOwner->id,
            'judul_artikel' => 'Publikasi Dosen Owner',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'nama_jurnal_prosiding' => 'Jurnal TI',
            'indexing' => 'sinta_2',
            'volume_issue_tahun' => 'Tahun 2026',
        ]);

        PublikasiIlmiah::create([
            'pegawai_id' => $this->pegawaiDosenOther->id,
            'judul_artikel' => 'Publikasi Dosen Other',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'nama_jurnal_prosiding' => 'Jurnal Lain',
            'indexing' => 'sinta_3',
            'volume_issue_tahun' => 'Tahun 2026',
        ]);

        HkiDanBuku::create([
            'pegawai_id' => $this->pegawaiDosenOwner->id,
            'proposal_id' => $this->proposalOwner->id,
            'jenis_luaran' => 'hak_cipta',
            'judul' => 'HKI Dosen Owner',
            'nomor_pencatatan_isbn' => 'EC0020260001',
            'penerbit_lembaga' => 'DJKI',
            'tgl_terbit_catat' => '2026-05-01',
        ]);

        HkiDanBuku::create([
            'pegawai_id' => $this->pegawaiDosenOther->id,
            'judul' => 'HKI Dosen Other',
            'jenis_luaran' => 'hak_cipta',
            'nomor_pencatatan_isbn' => 'EC0020260002',
            'penerbit_lembaga' => 'DJKI',
            'tgl_terbit_catat' => '2026-05-02',
        ]);
    }

    public function test_dosen_can_crud_own_proposal_and_is_blocked_from_admin_actions(): void
    {
        // Dosen hanya melihat proposal miliknya (bukan proposal dosenOther)
        $this->actingAs($this->dosenOwner, 'api')
            ->getJson('/api/sippm/proposal')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->proposalOwner->id);

        // Tidak boleh mengakses detail proposal dosen lain
        $this->actingAs($this->dosenOwner, 'api')
            ->getJson("/api/sippm/proposal/{$this->proposalOther->id}")
            ->assertStatus(403);

        // Tidak boleh membuat proposal atas nama ketua dosen lain
        $this->actingAs($this->dosenOwner, 'api')
            ->postJson('/api/sippm/proposal', [
                'periode_id' => $this->periode->id,
                'skema_id' => $this->skema->id,
                'ketua_pegawai_id' => $this->pegawaiDosenOther->id,
                'jenis_kegiatan' => 'penelitian',
                'judul' => 'Percobaan Pemalsuan Ketua',
                'abstrak' => 'Abstrak minimal dua puluh karakter untuk validasi.',
                'rumpun_ilmu' => 'Informatika',
                'anggaran_diajukan' => 5000000,
            ])
            ->assertStatus(403);

        // Boleh membuat proposal atas nama sendiri
        $this->actingAs($this->dosenOwner, 'api')
            ->postJson('/api/sippm/proposal', [
                'periode_id' => $this->periode->id,
                'skema_id' => $this->skema->id,
                'jenis_kegiatan' => 'penelitian',
                'judul' => 'Proposal Baru Sah Milik Dosen',
                'abstrak' => 'Abstrak minimal dua puluh karakter untuk validasi.',
                'rumpun_ilmu' => 'Informatika',
                'anggaran_diajukan' => 5000000,
            ])
            ->assertStatus(201);

        // Diblokir dari aksi admin kontrak, pencairan, monev, laporan akhir, reviewer, pengumuman, master, & rubrik
        $this->actingAs($this->dosenOwner, 'api')
            ->postJson("/api/sippm/kontrak/{$this->kontrakOwner->id}/approve-spk")
            ->assertStatus(403);

        $this->actingAs($this->dosenOwner, 'api')
            ->postJson('/api/sippm/pencairan/kirim-bundle', [
                'items' => [['kontrak_id' => $this->kontrakOwner->id, 'termin_ke' => 1, 'nominal' => 7000000]],
            ])
            ->assertStatus(403);

        $this->actingAs($this->dosenOwner, 'api')
            ->putJson("/api/sippm/monev/{$this->monevOwner->id}", [
                'lokasi_jenis' => 'laboratorium',
                'cara_pemantauan' => 'kunjungan_laboratorium',
                'capaian_tahapan' => 'pelaksanaan',
                'persentase_capaian' => 90,
                'kesesuaian_waktu' => true,
                'publikasi_ada' => false,
                'potensi_hki' => 'tidak_ada',
                'status_bahan_ajar' => 'tidak_ada',
                'penilaian_umum' => 'Mencoba edit monev sendiri',
            ])
            ->assertStatus(403);

        $this->actingAs($this->dosenOwner, 'api')
            ->postJson("/api/sippm/laporan-akhir/{$this->kontrakOwner->id}/verify", [
                'status_verifikasi' => 'disetujui',
            ])
            ->assertStatus(403);

        $this->actingAs($this->dosenOwner, 'api')
            ->postJson("/api/sippm/proposal/{$this->proposalOwner->id}/finalize", ['status' => 'lolos'])
            ->assertStatus(403);

        $this->actingAs($this->dosenOwner, 'api')
            ->postJson('/api/sippm/pengumuman', ['nomor_surat' => 'X'])
            ->assertStatus(403);

        $this->actingAs($this->dosenOwner, 'api')
            ->postJson("/api/sippm/pengumuman/{$this->pengumuman->id}/publish")
            ->assertStatus(403);

        $this->actingAs($this->dosenOwner, 'api')
            ->getJson('/api/sippm/rubrik')
            ->assertStatus(403);

        $this->actingAs($this->dosenOwner, 'api')
            ->getJson('/api/sippm/iku5-standards')
            ->assertStatus(403);

        $this->actingAs($this->dosenOwner, 'api')
            ->postJson('/api/sippm/skema', ['kode' => 'NEW', 'nama' => 'New', 'tipe' => 'penelitian', 'sumber_dana' => 'internal'])
            ->assertStatus(403);

        // Luaran: hanya melihat miliknya, boleh daftar milik sendiri, diblokir untuk pegawai lain & SISTER all
        $this->actingAs($this->dosenOwner, 'api')
            ->getJson('/api/sippm/luaran/publikasi')
            ->assertOk()
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.judul_artikel', 'Publikasi Dosen Owner');

        $this->actingAs($this->dosenOwner, 'api')
            ->postJson('/api/sippm/luaran/publikasi', [
                'pegawai_id' => $this->pegawaiDosenOther->id,
                'judul_artikel' => 'Artikel Palsu',
                'jenis_publikasi' => 'jurnal_non_akreditasi',
                'nama_jurnal_prosiding' => 'Jurnal X',
                'volume_issue_tahun' => 'Tahun 2026',
            ])
            ->assertStatus(403);

        $this->actingAs($this->dosenOwner, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'publikasi',
                'mode' => 'all',
            ])
            ->assertStatus(403);

        $this->actingAs($this->dosenOwner, 'api')
            ->postJson('/api/sippm/luaran/sister/sync', [
                'type' => 'publikasi',
                'mode' => 'single',
                'pegawai_id' => $this->pegawaiDosenOther->id,
            ])
            ->assertStatus(403);

        $this->actingAs($this->dosenOwner, 'api')
            ->getJson('/api/sippm/luaran/sister/dosen-options')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->pegawaiDosenOwner->id);
    }

    public function test_tendik_is_strictly_read_only_for_team_proposals_kontrak_monev_and_luaran(): void
    {
        // Tendik anggota tim dapat melihat proposal timnya, tetapi tidak proposal luar
        $this->actingAs($this->tendikMember, 'api')
            ->getJson('/api/sippm/proposal')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->proposalOwner->id);

        $this->actingAs($this->tendikOutsider, 'api')
            ->getJson('/api/sippm/proposal')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Tendik anggota dapat membaca pengumuman, kontrak, pencairan, monev, laporan akhir, & luaran timnya
        $this->actingAs($this->tendikMember, 'api')
            ->getJson('/api/sippm/pengumuman')
            ->assertOk();

        $this->actingAs($this->tendikMember, 'api')
            ->getJson('/api/sippm/kontrak')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->tendikMember, 'api')
            ->getJson('/api/sippm/pencairan')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->tendikMember, 'api')
            ->getJson('/api/sippm/monev')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->tendikMember, 'api')
            ->getJson('/api/sippm/laporan-akhir')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->tendikMember, 'api')
            ->getJson('/api/sippm/luaran/publikasi')
            ->assertOk()
            ->assertJsonCount(1, 'data.data');

        // Tendik DILARANG create / update / delete / submit / upload / verify di mana pun di SIPPM
        $this->actingAs($this->tendikMember, 'api')
            ->postJson('/api/sippm/proposal', [
                'periode_id' => $this->periode->id,
                'skema_id' => $this->skema->id,
                'jenis_kegiatan' => 'penelitian',
                'judul' => 'Tendik Tidak Boleh Buat Proposal',
                'abstrak' => 'Abstrak minimal dua puluh karakter untuk validasi.',
                'rumpun_ilmu' => 'Informatika',
                'anggaran_diajukan' => 5000000,
            ])
            ->assertStatus(403);

        $this->actingAs($this->tendikMember, 'api')
            ->putJson("/api/sippm/proposal/{$this->proposalOwner->id}", ['judul' => 'Ubah'])
            ->assertStatus(403);

        $this->actingAs($this->tendikMember, 'api')
            ->deleteJson("/api/sippm/proposal/{$this->proposalOwner->id}")
            ->assertStatus(403);

        $this->actingAs($this->tendikMember, 'api')
            ->postJson("/api/sippm/proposal/{$this->proposalOwner->id}/submit")
            ->assertStatus(403);

        $this->actingAs($this->tendikMember, 'api')
            ->postJson("/api/sippm/kontrak/{$this->kontrakOwner->id}/upload-spk-ttd", [
                'file_spk_ttd' => 'fake.pdf',
            ])
            ->assertStatus(403);

        $this->actingAs($this->tendikMember, 'api')
            ->postJson("/api/sippm/laporan-akhir/{$this->kontrakOwner->id}/upload", [
                'persentase_capaian' => 100,
            ])
            ->assertStatus(403);

        $this->actingAs($this->tendikMember, 'api')
            ->postJson('/api/sippm/luaran/publikasi', [
                'judul_artikel' => 'Artikel Tendik',
                'jenis_publikasi' => 'jurnal_non_akreditasi',
                'nama_jurnal_prosiding' => 'Jurnal X',
                'volume_issue_tahun' => 'Tahun 2026',
            ])
            ->assertStatus(403);

        $this->actingAs($this->tendikMember, 'api')
            ->getJson('/api/sippm/rubrik')
            ->assertStatus(403);

        $this->actingAs($this->tendikMember, 'api')
            ->getJson('/api/sippm/iku5-standards')
            ->assertStatus(403);
    }
}
