<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Sikeu\AkunKeuangan;
use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\MasterBiaya;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\PeriodeAkuntansi;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Sikeu\UnitKas;
use App\Models\User;
use App\Services\Sikeu\JurnalSikeuService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Tests\TestCase;

class PembayaranLoketTest extends TestCase
{
    use DatabaseTransactions;

    private UnitKas $unitKas;

    private string $privateDisk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true]);
        $this->privateDisk = app(\App\Services\Storage\FileStorageService::class)->privateDiskName();
        Storage::fake($this->privateDisk);

        AkunKeuangan::firstOrCreate(
            ['kode_akun' => JurnalSikeuService::AKUN_PIUTANG],
            ['nama_akun' => 'Piutang Mahasiswa', 'kelompok' => 'aset', 'saldo_normal' => 'debet', 'is_active' => true]
        );
        $kasAkun = AkunKeuangan::firstOrCreate(
            ['kode_akun' => JurnalSikeuService::AKUN_KAS_BANK],
            ['nama_akun' => 'Kas Bank', 'kelompok' => 'aset', 'saldo_normal' => 'debet', 'is_active' => true]
        );
        AkunKeuangan::firstOrCreate(
            ['kode_akun' => JurnalSikeuService::AKUN_KAS_TUNAI],
            ['nama_akun' => 'Kas Tunai', 'kelompok' => 'aset', 'saldo_normal' => 'debet', 'is_active' => true]
        );

        $this->unitKas = UnitKas::create([
            'nama_kas' => 'Kas Loket Test '.uniqid(),
            'tipe_kas' => 'operasional',
            'kanal' => 'tunai',
            'akun_keuangan_id' => $kasAkun->id,
            'saldo_awal' => 0,
            'saldo_saat_ini' => 0,
            'status' => 1,
        ]);

        // Ensure today is not inside a pre-existing closed period
        PeriodeAkuntansi::where('status', PeriodeAkuntansi::STATUS_DITUTUP)
            ->where('tanggal_mulai', '<=', now()->toDateString())
            ->where('tanggal_selesai', '>=', now()->toDateString())
            ->update(['status' => 'terbuka']);
    }

    private function makeUserWithPermission(string $slug, string $roleSlug): User
    {
        $user = User::factory()->create();
        $perm = Permission::firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug, 'module' => 'sikeu', 'action' => 'update']
        );
        $role = Role::firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => $roleSlug]
        );
        $role->permissions()->syncWithoutDetaching([$perm->id]);
        $menus = \App\Models\Menu::whereIn('url', ['/sikeu', '/sikeu/pembayaran-mahasiswa/bayar'])->pluck('id');
        if ($menus->isEmpty()) {
            $menu = \App\Models\Menu::create(['url' => '/sikeu', 'name' => 'Dashboard Keuangan', 'module' => 'sikeu', 'is_active' => true]);
            $menus = collect([$menu->id]);
        }
        $role->menus()->syncWithoutDetaching($menus->all());
        $user->roles()->sync([$role->id]);

        return $user;
    }

    private function makeTagihan(float $nominal = 500000): TagihanMahasiswa
    {
        $tagihan = TagihanMahasiswa::create([
            'nomor_tagihan' => 'TAG-LKT-'.uniqid(),
            'total_tagihan' => $nominal,
            'total_bayar' => 0,
            'total_potongan' => 0,
            'total_denda' => 0,
            'status' => TagihanMahasiswa::STATUS_BELUM_BAYAR,
            'source_system' => 'SIAKAD',
        ]);

        $biaya = MasterBiaya::firstOrCreate(
            ['kode' => 'SPP-LKT'],
            ['nama' => 'SPP Loket Test', 'tipe' => 'spp', 'nominal_standar' => $nominal, 'is_active' => true]
        );

        DetailTagihan::create([
            'tagihan_id' => $tagihan->id,
            'master_biaya_id' => $biaya->id,
            'nominal' => $nominal,
            'terbayar' => 0,
            'keterangan' => 'SPP Loket Test',
        ]);

        return $tagihan;
    }

    public function test_loket_payment_with_bukti_upload_replacement_and_open_period_delete(): void
    {
        $kasir = $this->makeUserWithPermission('sikeu.pembayaran.create', 'test_kasir_loket');
        Passport::actingAs($kasir);

        $tagihan = $this->makeTagihan(500000);
        $file1 = UploadedFile::fake()->image('slip-setor-1.jpg', 300, 300);

        // 1. Proses pembayaran loket dengan lampiran bukti transfer
        $payRes = $this->post('/api/v1/sikeu/pembayaran/kasir', [
            'tagihan_ids' => [$tagihan->id],
            'jumlah_bayar' => 500000,
            'channel_bayar' => Pembayaran::CHANNEL_LOKET_TUNAI,
            'unit_kas_id' => $this->unitKas->id,
            'catatan' => 'Setoran loket awal',
            'bukti_transfer' => $file1,
        ], ['Accept' => 'application/json']);

        $payRes->assertStatus(201)->assertJson(['status' => 'success']);
        $pembayaranId = (int) $payRes->json('data.pembayaran.id');
        $oldPath = (string) Pembayaran::findOrFail($pembayaranId)->bukti_bayar_path;
        $this->assertNotEmpty($oldPath);
        Storage::disk($this->privateDisk)->assertExists($oldPath);
        $this->assertSame('lunas', $tagihan->fresh()->status);
        $this->assertEquals(500000.0, (float) $this->unitKas->fresh()->saldo_saat_ini);

        // 2. Ganti bukti transfer dengan file PDF baru (file lama terhapus)
        $file2 = UploadedFile::fake()->create('slip-setor-2.pdf', 120, 'application/pdf');
        $uploadRes = $this->post('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId.'/bukti-transfer', [
            'bukti_transfer' => $file2,
        ], ['Accept' => 'application/json']);

        $uploadRes->assertStatus(200)->assertJson(['status' => 'success']);
        $newPath = (string) $uploadRes->json('data.bukti_bayar_path');
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk($this->privateDisk)->assertMissing($oldPath);
        Storage::disk($this->privateDisk)->assertExists($newPath);

        // 3. Hapus transaksi loket saat periode buku besar masih terbuka
        $delRes = $this->deleteJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId, [
            'alasan' => 'Salah input mahasiswa saat transaksi loket',
        ]);

        $delRes->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data' => null,
            ]);

        $this->assertDatabaseHas('sikeu_pembayaran', [
            'id' => $pembayaranId,
            'status' => Pembayaran::STATUS_REVERSED,
            'dibatalkan_oleh' => $kasir->id,
        ]);
        $this->assertEquals(0.0, (float) $this->unitKas->fresh()->saldo_saat_ini);
        $this->assertSame(TagihanMahasiswa::STATUS_BELUM_BAYAR, $tagihan->fresh()->status);
        $this->assertDatabaseHas('core_audit_logs', [
            'table_name' => 'sikeu_pembayaran',
            'record_id' => $pembayaranId,
            'action' => 'update',
        ]);
    }

    public function test_closed_period_delete_requires_auditor_keuangan_confirmation(): void
    {
        $kasir = $this->makeUserWithPermission('sikeu.pembayaran.create', 'test_kasir_closed');
        $auditor = $this->makeUserWithPermission('sikeu.pembayaran.auditor_override', 'test_auditor_closed');
        $mahasiswa = $this->makeUserWithPermission('sikeu.dashboard.read', 'test_mhs_denied');

        $tagihan = $this->makeTagihan(350000);

        Passport::actingAs($kasir);
        $payRes = $this->postJson('/api/v1/sikeu/pembayaran/kasir', [
            'tagihan_ids' => [$tagihan->id],
            'jumlah_bayar' => 350000,
            'channel_bayar' => Pembayaran::CHANNEL_LOKET_TRANSFER,
            'unit_kas_id' => $this->unitKas->id,
        ]);
        $payRes->assertStatus(201);
        $pembayaranId = (int) $payRes->json('data.pembayaran.id');

        // Tutup periode akuntansi mencakup hari ini
        PeriodeAkuntansi::create([
            'nama_periode' => 'Tutup Buku Test '.uniqid(),
            'tahun' => (int) now()->format('Y'),
            'bulan' => (int) now()->format('n'),
            'tanggal_mulai' => now()->subDays(5)->toDateString(),
            'tanggal_selesai' => now()->addDays(5)->toDateString(),
            'status' => PeriodeAkuntansi::STATUS_DITUTUP,
            'ditutup_oleh' => $auditor->id,
            'ditutup_pada' => now(),
        ]);

        // 1. Mahasiswa / role tanpa izin ditolak 403
        Passport::actingAs($mahasiswa);
        $this->deleteJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId, [
            'alasan' => 'Coba hapus tanpa hak akses',
        ])->assertStatus(403);

        // 2. Kasir biasa ditolak 400 (periode tutup buku) tanpa field data
        Passport::actingAs($kasir);
        $this->deleteJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId, [
            'alasan' => 'Salah input setelah tutup buku',
        ])->assertStatus(400)
            ->assertJson(['status' => 'error']);

        // 3. Kasir mengajukan permintaan konfirmasi auditor
        $this->postJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId.'/ajukan-hapus-auditor', [
            'alasan' => 'Salah input setelah tutup buku',
        ])->assertStatus(200)
            ->assertJsonPath('data.auditor_status', Pembayaran::AUDITOR_STATUS_PENDING);

        // 4. Kasir tidak boleh menyetujui sendiri
        $this->postJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId.'/keputusan-auditor', [
            'decision' => 'approve',
            'auditor_catatan' => 'Coba approve sendiri',
        ])->assertStatus(403);

        // 5. Auditor Keuangan menyetujui dan transaksi langsung dibatalkan
        Passport::actingAs($auditor);
        $this->postJson('/api/v1/sikeu/pembayaran/loket/'.$pembayaranId.'/keputusan-auditor', [
            'decision' => 'approve',
            'auditor_catatan' => 'Disetujui berdasarkan bukti mutasi bank.',
        ])->assertStatus(200)
            ->assertJsonPath('data.status', Pembayaran::STATUS_REVERSED)
            ->assertJsonPath('data.auditor_status', Pembayaran::AUDITOR_STATUS_APPROVED);

        $this->assertEquals(0.0, (float) $this->unitKas->fresh()->saldo_saat_ini);
        $this->assertSame(TagihanMahasiswa::STATUS_BELUM_BAYAR, $tagihan->fresh()->status);
    }
}
