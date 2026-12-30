<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\Mahasiswa;
use App\Models\Sikeu\AkunKeuangan;
use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\JurnalUmum;
use App\Models\Sikeu\MasterBiaya;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\PeriodeAkuntansi;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Spmb\MasterProgramStudi;
use App\Models\User;
use App\Services\Sikeu\JurnalSikeuService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SikeuAlihPeriodeTagihanTest extends TestCase
{
    use DatabaseTransactions;

    private MasterBiaya $biayaSkripsi;

    private Mahasiswa $mahasiswa;

    private Mahasiswa $mahasiswaLain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true]);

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

        $this->biayaSkripsi = MasterBiaya::firstOrCreate(
            ['kode' => 'SKRIPSI-TEST-AP'],
            ['nama' => 'Biaya Skripsi Test', 'tipe' => 'lainnya', 'nominal_standar' => 1300000, 'is_active' => true]
        );

        $prodi = MasterProgramStudi::firstOrCreate(
            ['kode_prodi' => 'TI-AP'],
            ['nama' => 'TI Alih Periode', 'jenjang' => 'S1', 'is_active' => true]
        );

        $this->mahasiswa = Mahasiswa::create([
            'nim' => 'AP'.random_int(100000, 999999),
            'nama_lengkap' => 'Mahasiswa Alih Periode',
            'program_studi_id' => $prodi->id,
            'angkatan' => 2023,
            'status' => 'aktif',
        ]);

        $this->mahasiswaLain = Mahasiswa::create([
            'nim' => 'APL'.random_int(100000, 999999),
            'nama_lengkap' => 'Mahasiswa Lain',
            'program_studi_id' => $prodi->id,
            'angkatan' => 2023,
            'status' => 'aktif',
        ]);
    }

    private function makeUserWithPermission(string $slug, string $roleSlug): User
    {
        $user = User::factory()->create();
        $perm = Permission::firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug, 'module' => 'sikeu', 'action' => 'approve']
        );
        $role = Role::firstOrCreate(['slug' => $roleSlug], ['name' => $roleSlug]);
        $role->permissions()->syncWithoutDetaching([$perm->id]);
        $menu = \App\Models\Menu::where('url', '/sikeu/pembayaran-mahasiswa/tagihan')->first();
        if ($menu) {
            $role->menus()->syncWithoutDetaching([$menu->id]);
        }
        $user->roles()->sync([$role->id]);

        return $user;
    }

    private function makeBillWithDetail(Mahasiswa $mhs, float $nominal, float $paid = 0, string $status = 'belum_bayar'): TagihanMahasiswa
    {
        $tagihan = TagihanMahasiswa::create([
            'mahasiswa_id' => $mhs->id,
            'nomor_tagihan' => 'TAG-AP-'.uniqid(),
            'total_tagihan' => $nominal,
            'total_potongan' => 0,
            'total_denda' => 0,
            'total_bayar' => $paid,
            'status' => $status,
            'source_system' => 'sikeu_pembayaran_mahasiswa',
        ]);

        DetailTagihan::create([
            'tagihan_id' => $tagihan->id,
            'master_biaya_id' => $this->biayaSkripsi->id,
            'nominal' => $nominal,
            'potongan' => 0,
            'nominal_bersih' => $nominal,
            'terbayar' => $paid,
            'keterangan' => 'Biaya Skripsi',
        ]);

        return $tagihan;
    }

    public function test_alih_periode_moves_full_payment_cancels_source_and_reverses_issuance_journal(): void
    {
        $approver = $this->makeUserWithPermission('sikeu.approval.approve', 'test_approver_ap');
        Passport::actingAs($approver);

        $source = $this->makeBillWithDetail($this->mahasiswa, 1300000, 1300000, TagihanMahasiswa::STATUS_LUNAS);
        JurnalSikeuService::jurnalPenerbitanTagihan($source);
        $sourcePayment = Pembayaran::create([
            'tagihan_id' => $source->id,
            'kode_transaksi' => 'TRX-AP-'.uniqid(),
            'jumlah_bayar' => 1300000,
            'waktu_bayar' => now(),
            'channel_bayar' => Pembayaran::CHANNEL_LOKET_TRANSFER,
            'status' => Pembayaran::STATUS_SUCCESS,
        ]);

        $target = $this->makeBillWithDetail($this->mahasiswa, 1350000, 0, TagihanMahasiswa::STATUS_BELUM_BAYAR);

        $res = $this->postJson('/api/v1/sikeu/pembayaran-mahasiswa/tagihan/'.$source->id.'/alih-periode', [
            'target_tagihan_id' => $target->id,
            'alasan' => 'Alih pembayaran skripsi periode 2025/2026 ke 2026/2027',
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.source_tagihan.status', TagihanMahasiswa::STATUS_BATAL)
            ->assertJsonPath('data.source_tagihan.total_bayar', '0.00')
            ->assertJsonPath('data.target_tagihan.status', TagihanMahasiswa::STATUS_SEBAGIAN)
            ->assertJsonPath('data.target_tagihan.total_bayar', '1300000.00')
            ->assertJsonPath('data.sisa_target', 50000);

        $jurnalBatalId = $res->json('data.jurnal_pembatalan_id');
        $this->assertNotNull($jurnalBatalId);
        $this->assertTrue(JurnalUmum::whereKey($jurnalBatalId)->exists());

        $this->assertStringContainsString('[Dialihkan ke #'.$target->nomor_tagihan.']', (string) $sourcePayment->fresh()->catatan);
        $this->assertDatabaseHas('sikeu_pembayaran', [
            'tagihan_id' => $target->id,
            'channel_bayar' => Pembayaran::CHANNEL_PENGALIHAN_DANA,
            'jumlah_bayar' => 1300000,
            'status' => Pembayaran::STATUS_SUCCESS,
        ]);
        $this->assertDatabaseHas('core_audit_logs', [
            'table_name' => 'sikeu_tagihan_mahasiswa',
            'record_id' => $source->id,
            'action' => 'update',
        ]);
    }

    public function test_alih_periode_exact_amount_marks_target_lunas(): void
    {
        $approver = $this->makeUserWithPermission('sikeu.approval.approve', 'test_approver_ap_exact');
        Passport::actingAs($approver);

        $source = $this->makeBillWithDetail($this->mahasiswa, 1300000, 1300000, TagihanMahasiswa::STATUS_LUNAS);
        $target = $this->makeBillWithDetail($this->mahasiswa, 1300000, 0, TagihanMahasiswa::STATUS_BELUM_BAYAR);

        $this->postJson('/api/v1/sikeu/pembayaran-mahasiswa/tagihan/'.$source->id.'/alih-periode', [
            'target_tagihan_id' => $target->id,
            'alasan' => 'Pindah periode tagihan skripsi nominal sama',
        ])->assertOk()
            ->assertJsonPath('data.source_tagihan.status', TagihanMahasiswa::STATUS_BATAL)
            ->assertJsonPath('data.target_tagihan.status', TagihanMahasiswa::STATUS_LUNAS)
            ->assertJsonPath('data.sisa_target', 0);
    }

    public function test_alih_periode_validation_authorization_and_closed_period_guards(): void
    {
        $viewer = $this->makeUserWithPermission('sikeu.tagihan.read', 'test_viewer_ap');
        $approver = $this->makeUserWithPermission('sikeu.approval.approve', 'test_approver_ap_guard');

        $source = $this->makeBillWithDetail($this->mahasiswa, 1300000, 1300000, TagihanMahasiswa::STATUS_LUNAS);
        $smallerTarget = $this->makeBillWithDetail($this->mahasiswa, 1000000, 0, TagihanMahasiswa::STATUS_BELUM_BAYAR);
        $otherStudentTarget = $this->makeBillWithDetail($this->mahasiswaLain, 1500000, 0, TagihanMahasiswa::STATUS_BELUM_BAYAR);
        $validTarget = $this->makeBillWithDetail($this->mahasiswa, 1400000, 0, TagihanMahasiswa::STATUS_BELUM_BAYAR);

        // Tanpa izin sikeu.approval.approve -> 403
        Passport::actingAs($viewer);
        $this->postJson('/api/v1/sikeu/pembayaran-mahasiswa/tagihan/'.$source->id.'/alih-periode', [
            'target_tagihan_id' => $validTarget->id,
            'alasan' => 'Coba alih periode tanpa izin',
        ])->assertStatus(403);

        // Validasi FormRequest gagal -> 422 dengan envelope errors
        Passport::actingAs($approver);
        $this->postJson('/api/v1/sikeu/pembayaran-mahasiswa/tagihan/'.$source->id.'/alih-periode', [
            'alasan' => 'abc',
        ])->assertStatus(422)
            ->assertJsonStructure(['status', 'message', 'errors' => ['target_tagihan_id', 'alasan']]);

        // Nominal sumber melebihi sisa target -> 400 (precondition gagal)
        $this->postJson('/api/v1/sikeu/pembayaran-mahasiswa/tagihan/'.$source->id.'/alih-periode', [
            'target_tagihan_id' => $smallerTarget->id,
            'alasan' => 'Target lebih kecil dari sumber',
        ])->assertStatus(400);

        // Beda mahasiswa -> 400 (precondition gagal)
        $this->postJson('/api/v1/sikeu/pembayaran-mahasiswa/tagihan/'.$source->id.'/alih-periode', [
            'target_tagihan_id' => $otherStudentTarget->id,
            'alasan' => 'Coba pindah ke mahasiswa lain',
        ])->assertStatus(400);

        // Tagihan asal tidak ditemukan -> 404
        $this->postJson('/api/v1/sikeu/pembayaran-mahasiswa/tagihan/99999999/alih-periode', [
            'target_tagihan_id' => $validTarget->id,
            'alasan' => 'Tagihan asal tidak ada',
        ])->assertStatus(404);

        // Periode tutup buku -> 400
        PeriodeAkuntansi::create([
            'nama_periode' => 'Tutup Buku AP '.uniqid(),
            'tahun' => (int) now()->format('Y'),
            'bulan' => (int) now()->format('n'),
            'tanggal_mulai' => now()->subDays(1)->toDateString(),
            'tanggal_selesai' => now()->addDays(1)->toDateString(),
            'status' => PeriodeAkuntansi::STATUS_DITUTUP,
            'ditutup_oleh' => $approver->id,
            'ditutup_pada' => now(),
        ]);

        $this->postJson('/api/v1/sikeu/pembayaran-mahasiswa/tagihan/'.$source->id.'/alih-periode', [
            'target_tagihan_id' => $validTarget->id,
            'alasan' => 'Coba alih saat periode tutup buku',
        ])->assertStatus(400);

        $this->assertSame(TagihanMahasiswa::STATUS_LUNAS, $source->fresh()->status);
    }
}
