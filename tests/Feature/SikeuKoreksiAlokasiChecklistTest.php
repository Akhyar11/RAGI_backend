<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\Mahasiswa;
use App\Models\Sikeu\AkunKeuangan;
use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\KoreksiAlokasi;
use App\Models\Sikeu\MasterBiaya;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\PeriodeAkuntansi;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Spmb\MasterProgramStudi;
use App\Models\User;
use App\Services\Sikeu\JurnalSikeuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SikeuKoreksiAlokasiChecklistTest extends TestCase
{
    use RefreshDatabase;

    private Mahasiswa $mahasiswa;

    private MasterBiaya $biayaSeragam;

    private MasterBiaya $biayaUkt;

    private MasterBiaya $biayaUas;

    private TagihanMahasiswa $sourceTagihan;

    protected function setUp(): void
    {
        parent::setUp();

        AkunKeuangan::firstOrCreate(
            ['kode_akun' => JurnalSikeuService::AKUN_PIUTANG],
            ['nama_akun' => 'Piutang Mahasiswa', 'kelompok' => 'aset', 'saldo_normal' => 'debet', 'is_active' => true]
        );
        AkunKeuangan::firstOrCreate(
            ['kode_akun' => JurnalSikeuService::AKUN_PENDAPATAN_UKT],
            ['nama_akun' => 'Pendapatan UKT', 'kelompok' => 'pendapatan', 'saldo_normal' => 'kredit', 'is_active' => true]
        );

        PeriodeAkuntansi::where('status', PeriodeAkuntansi::STATUS_DITUTUP)
            ->where('tanggal_mulai', '<=', now()->toDateString())
            ->where('tanggal_selesai', '>=', now()->toDateString())
            ->update(['status' => 'terbuka']);

        $prodi = MasterProgramStudi::firstOrCreate(
            ['kode_prodi' => 'HTL-KOR'],
            ['nama' => 'Perhotelan Test', 'jenjang' => 'D3', 'is_active' => true]
        );

        $this->mahasiswa = Mahasiswa::create([
            'nim' => 'KOR2026001',
            'nama_lengkap' => 'Mahasiswa Koreksi Checklist',
            'program_studi_id' => $prodi->id,
            'angkatan' => 2026,
            'status' => 'aktif',
        ]);

        $this->biayaSeragam = MasterBiaya::create([
            'kode' => 'SERAGAM_HTL', 'nama' => 'Seragam Perhotelan', 'tipe' => 'lainnya',
            'skema_tarif' => 'dinamis', 'nominal_standar' => 2300000, 'is_active' => true,
        ]);
        $this->biayaUkt = MasterBiaya::create([
            'kode' => 'UKT_KOR_NEW', 'nama' => 'UKT Tujuan Baru', 'tipe' => 'spp',
            'skema_tarif' => 'dinamis', 'nominal_standar' => 1000000, 'is_active' => true,
        ]);
        $this->biayaUas = MasterBiaya::create([
            'kode' => 'UAS_KOR_NEW', 'nama' => 'UAS Tujuan Baru', 'tipe' => 'lainnya',
            'skema_tarif' => 'dinamis', 'nominal_standar' => 1500000, 'is_active' => true,
        ]);

        $this->sourceTagihan = TagihanMahasiswa::create([
            'mahasiswa_id' => $this->mahasiswa->id,
            'tipe_referensi' => 'mahasiswa',
            'tahun_akademik_id' => 1,
            'semester' => 1,
            'nomor_tagihan' => 'INV-SERAGAM-001',
            'total_tagihan' => 2300000,
            'total_potongan' => 0,
            'total_denda' => 0,
            'total_bayar' => 2300000,
            'status' => TagihanMahasiswa::STATUS_LUNAS,
            'jatuh_tempo' => now()->addDays(30)->toDateString(),
        ]);
        DetailTagihan::create([
            'tagihan_id' => $this->sourceTagihan->id,
            'master_biaya_id' => $this->biayaSeragam->id,
            'nominal' => 2300000,
            'potongan' => 0,
            'nominal_bersih' => 2300000,
            'terbayar' => 2300000,
        ]);

        $user = User::factory()->create();
        $role = Role::firstOrCreate(['slug' => 'admin_keuangan_kor_test'], ['name' => 'Admin Keuangan Koreksi Test']);
        $permIds = collect([
            ['slug' => 'sikeu.tagihan.read', 'action' => 'read'],
            ['slug' => 'sikeu.tagihan.create', 'action' => 'create'],
            ['slug' => 'sikeu.approval.approve', 'action' => 'approve'],
            ['slug' => 'sikeu.approval.reject', 'action' => 'approve'],
        ])
            ->map(fn ($p) => Permission::firstOrCreate(['slug' => $p['slug']], ['name' => $p['slug'], 'module' => 'sikeu', 'action' => $p['action']])->id)
            ->all();
        $role->permissions()->syncWithoutDetaching($permIds);
        $user->roles()->syncWithoutDetaching([$role->id]);

        Passport::actingAs($user);
    }

    public function test_checklist_draft_approve_apply_membuat_tagihan_baru_dan_sisakan_lebih_bayar_di_asal(): void
    {
        $payload = [
            'alasan' => 'Pengalihan seragam perhotelan ke beberapa komponen biaya baru',
            'referensi' => 'ND-001/2026',
            'buat_tagihan_kekurangan' => true,
            'details' => [
                [
                    'from_tagihan_id' => $this->sourceTagihan->id,
                    'to_master_biaya_id' => $this->biayaUkt->id,
                    'to_nominal_tagihan' => 1000000,
                    'to_semester' => 1,
                    'nominal_dialihkan' => 1000000,
                ],
                [
                    'from_tagihan_id' => $this->sourceTagihan->id,
                    'to_master_biaya_id' => $this->biayaUas->id,
                    'to_nominal_tagihan' => 1500000,
                    'to_semester' => 2,
                    'nominal_dialihkan' => 800000,
                ],
            ],
        ];

        // 1. Simulasi
        $sim = $this->postJson('/api/v1/sikeu/koreksi-alokasi/simulate', ['details' => $payload['details']]);
        $sim->assertStatus(200)
            ->assertJsonPath('data.total_dialihkan', 1800000)
            ->assertJsonPath('data.total_sisa_di_asal', 500000)
            ->assertJsonPath('data.total_kekurangan', 700000);

        // 2. Draft: belum boleh ada tagihan baru terbit
        $draftRes = $this->postJson('/api/v1/sikeu/koreksi-alokasi/draft', $payload);
        $draftRes->assertStatus(201);
        $koreksiId = $draftRes->json('data.id');
        $this->assertSame(1, TagihanMahasiswa::where('mahasiswa_id', $this->mahasiswa->id)->count());

        // 3. Approve: tetap belum menerbitkan tagihan baru
        $this->postJson("/api/v1/sikeu/koreksi-alokasi/{$koreksiId}/approve")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'approved');
        $this->assertSame(1, TagihanMahasiswa::where('mahasiswa_id', $this->mahasiswa->id)->count());

        // 4. Apply: tagihan baru terbit atomik, tanpa piutang ganda
        $applyRes = $this->postJson("/api/v1/sikeu/koreksi-alokasi/{$koreksiId}/apply");
        $applyRes->assertStatus(200);

        // Sisa lebih bayar Rp 500.000 tetap aman di tagihan asal
        $this->sourceTagihan->refresh();
        $this->assertEquals(500000.0, (float) $this->sourceTagihan->total_bayar);
        $this->assertSame(TagihanMahasiswa::STATUS_SEBAGIAN, $this->sourceTagihan->status);

        // Tepat 2 tagihan baru terbit (bukan 3 — tidak ada tagihan kekurangan ganda untuk UAS)
        $newBills = TagihanMahasiswa::where('koreksi_alokasi_id', $koreksiId)->with('detailTagihan')->get();
        $this->assertCount(2, $newBills);

        $uktBill = $newBills->first(fn ($b) => $b->detailTagihan->first()?->master_biaya_id === $this->biayaUkt->id);
        $uasBill = $newBills->first(fn ($b) => $b->detailTagihan->first()?->master_biaya_id === $this->biayaUas->id);

        $this->assertNotNull($uktBill);
        $this->assertSame(TagihanMahasiswa::STATUS_LUNAS, $uktBill->status);
        $this->assertEquals(1000000.0, (float) $uktBill->total_bayar);

        $this->assertNotNull($uasBill);
        $this->assertSame(TagihanMahasiswa::STATUS_SEBAGIAN, $uasBill->status);
        $this->assertEquals(800000.0, (float) $uasBill->total_bayar);
        $this->assertEquals(1500000.0, (float) $uasBill->total_tagihan);

        // Pembayaran internal tercatat memakai konstanta PENGALIHAN_DANA
        $this->assertSame(
            2,
            Pembayaran::where('channel_bayar', Pembayaran::CHANNEL_PENGALIHAN_DANA)
                ->where('bank_pengirim', Pembayaran::BANK_PENGIRIM_INTERNAL)
                ->count()
        );

        // Detail koreksi tertaut ke ID tagihan baru
        $koreksi = KoreksiAlokasi::with('details')->findOrFail($koreksiId);
        $this->assertSame('applied', $koreksi->status);
        $this->assertTrue($koreksi->details->every(fn ($d) => ! empty($d->to_tagihan_id)));
    }

    public function test_validasi_menolak_nominal_dialihkan_melebihi_tagihan_baru(): void
    {
        $res = $this->postJson('/api/v1/sikeu/koreksi-alokasi/simulate', [
            'details' => [
                [
                    'from_tagihan_id' => $this->sourceTagihan->id,
                    'to_master_biaya_id' => $this->biayaUkt->id,
                    'to_nominal_tagihan' => 500000,
                    'nominal_dialihkan' => 700000,
                ],
            ],
        ]);

        $res->assertStatus(422);
    }
}
