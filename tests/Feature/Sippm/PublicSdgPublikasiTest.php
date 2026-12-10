<?php

namespace Tests\Feature\Sippm;

use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\UnitKerja;
use App\Models\Sippm\AnggotaKegiatan;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\PublikasiIlmiah;
use App\Models\Sippm\SkemaKegiatan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSdgPublikasiTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-public-website-key';

    private Pegawai $penulis;

    private ProposalKegiatan $proposal;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.public_website.key' => self::KEY]);

        $unit = UnitKerja::create(['nama' => 'Prodi RMIK', 'kode' => 'RMIK', 'tipe' => 'prodi', 'is_active' => true]);
        $this->penulis = $this->makePegawai($unit, '198801012018011001', 'Dr. Penulis Utama');

        $periode = PeriodeHibah::create([
            'tahun_anggaran' => '2026', 'nama_gelombang' => 'G1', 'tgl_buka_proposal' => '2026-01-01',
            'tgl_tutup_proposal' => '2026-03-01', 'tgl_tutup_review' => '2026-04-01',
            'total_anggaran' => 1000000, 'is_active' => true,
        ]);
        $skema = SkemaKegiatan::create([
            'nama' => 'Skema A', 'kode' => 'SKA', 'tipe' => 'penelitian', 'plafon_maksimal' => 1000000, 'is_active' => true,
        ]);
        $this->proposal = ProposalKegiatan::create([
            'periode_id' => $periode->id, 'skema_id' => $skema->id, 'ketua_pegawai_id' => $this->penulis->id,
            'kode_proposal' => 'PRP-PUB-1', 'jenis_kegiatan' => 'penelitian', 'judul' => 'Proposal',
            'abstrak' => 'x', 'anggaran_diajukan' => 1000, 'status' => 'lolos',
        ]);

        $anggota = $this->makePegawai($unit, '198902022019011002', 'Dosen Anggota');
        AnggotaKegiatan::create(['proposal_id' => $this->proposal->id, 'jenis_tim' => 'dosen', 'pegawai_id' => $anggota->id, 'peran_dalam_tim' => 'Anggota']);
        AnggotaKegiatan::create([
            'proposal_id' => $this->proposal->id, 'jenis_tim' => 'eksternal', 'nama_eksternal' => 'Peneliti Eksternal',
            'nik_eksternal' => '3300000000000001', 'email_eksternal' => 'rahasia@example.com', 'peran_dalam_tim' => 'Anggota',
        ]);
    }

    private function makePegawai(UnitKerja $unit, string $nip, string $nama): Pegawai
    {
        return Pegawai::create([
            'unit_kerja_id' => $unit->id, 'nip' => $nip, 'nama_lengkap' => $nama, 'jenis_kelamin' => 'L',
            'jenis_pegawai' => 'dosen', 'status_kepegawaian' => 'tetap_yayasan', 'status' => 'aktif', 'is_active' => true,
        ]);
    }

    private function makePublikasi(array $override = []): PublikasiIlmiah
    {
        return PublikasiIlmiah::create(array_merge([
            'proposal_id' => $this->proposal->id,
            'pegawai_id' => $this->penulis->id,
            'judul_artikel' => 'Artikel SDG',
            'jenis_publikasi' => 'jurnal_nasional_terakreditasi',
            'nama_jurnal_prosiding' => 'Jurnal Uji',
            'indexing' => 'sinta_2',
            'volume_issue_tahun' => 'Vol. 3 (2026)',
            'doi' => '10.1234/uji',
            'url_artikel' => 'https://doi.org/10.1234/uji',
            'file_artikel' => 'rahasia/dokumen.pdf',
            'catatan_verifikasi' => 'catatan internal',
            'sdg_goals' => [1, 4],
            'status_verifikasi' => 'pending',
        ], $override));
    }

    private function callPublic(string $uri, ?string $key = self::KEY)
    {
        return $this->getJson($uri, $key ? ['X-API-KEY' => $key] : []);
    }

    public function test_requires_valid_api_key(): void
    {
        $this->callPublic('/api/public/sdgs/1/publikasi', null)->assertStatus(401);
        $this->callPublic('/api/public/sdgs/1/publikasi', 'salah')->assertStatus(401);
        $this->callPublic('/api/public/sdgs/summary', null)->assertStatus(401);
    }

    public function test_returns_metadata_only_without_document_or_internal_fields(): void
    {
        $this->makePublikasi();

        $res = $this->callPublic('/api/public/sdgs/1/publikasi')
            ->assertOk()
            ->assertJsonStructure([
                'status', 'message',
                'data' => [['id', 'judul', 'jenis_publikasi', 'nama_jurnal', 'tahun', 'doi', 'url_artikel', 'sdg_goals', 'penulis', 'anggota']],
                'meta' => ['current_page', 'per_page', 'total', 'last_page'],
                'facets' => ['jenis_publikasi'],
            ])
            ->assertJsonPath('data.0.penulis', 'Dr. Penulis Utama')
            ->assertJsonPath('data.0.tahun', 2026)
            ->assertJsonPath('meta.total', 1);

        $raw = $res->getContent();
        foreach (['file_artikel', 'dokumen.pdf', 'catatan', 'nik_eksternal', 'rahasia@example.com', '198801012018011001', 'verified_by', 'pegawai_id'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $raw);
        }

        $names = collect($res->json('data.0.anggota'))->pluck('nama')->all();
        $this->assertContains('Dosen Anggota', $names);
        $this->assertContains('Peneliti Eksternal', $names);
        $this->assertNotContains('Dr. Penulis Utama', $names);
    }

    public function test_only_publications_tagged_with_requested_sdg_are_returned_including_unverified(): void
    {
        $this->makePublikasi(['judul_artikel' => 'Tag 1 pending']);
        $this->makePublikasi(['judul_artikel' => 'Tag 9', 'sdg_goals' => [9]]);
        $this->makePublikasi(['judul_artikel' => 'Tanpa tag', 'sdg_goals' => null]);
        $deleted = $this->makePublikasi(['judul_artikel' => 'Terhapus']);
        $deleted->delete();

        $this->callPublic('/api/public/sdgs/1/publikasi')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.judul', 'Tag 1 pending');

        $summary = $this->callPublic('/api/public/sdgs/summary')->assertOk()->json('data');
        $this->assertSame(1, $summary['1']);
        $this->assertSame(1, $summary['9']);
        $this->assertSame(0, $summary['2']);
    }

    public function test_url_artikel_that_is_not_http_is_hidden(): void
    {
        $this->makePublikasi(['url_artikel' => 'storage/path/lokal.pdf']);

        $this->callPublic('/api/public/sdgs/1/publikasi')->assertOk()->assertJsonPath('data.0.url_artikel', null);
    }

    public function test_search_and_validation(): void
    {
        $this->makePublikasi(['judul_artikel' => 'Rekam medis elektronik']);
        $this->makePublikasi(['judul_artikel' => 'Pertanian cerdas']);

        $this->callPublic('/api/public/sdgs/1/publikasi?search=pertanian')->assertOk()->assertJsonPath('meta.total', 1);
        $this->callPublic('/api/public/sdgs/18/publikasi')->assertStatus(404);
        $this->callPublic('/api/public/sdgs/0/publikasi')->assertStatus(404);
        $this->callPublic('/api/public/sdgs/1/publikasi?sort_by=password')->assertStatus(422);
        $this->callPublic('/api/public/sdgs/1/publikasi?per_page=1000')->assertOk()->assertJsonPath('meta.per_page', 50);
    }
}
