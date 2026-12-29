<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Sikeu\AkunKeuangan;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\PeriodeAkuntansi;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\Sikeu\UnitKas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SikeuLoketBatchDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $kasir;
    protected User $unprivileged;
    protected UnitKas $unitKas;
    protected TagihanMahasiswa $tagihan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();
        $this->seed(\Database\Seeders\Sikeu\SikeuAkuntansiSeeder::class);

        $roleSa = Role::firstOrCreate(['slug' => 'superadmin'], ['name' => 'Super Admin']);
        $roleKasir = Role::firstOrCreate(['slug' => 'bendahara_loket'], ['name' => 'Bendahara Loket']);
        $permKasir = Permission::firstOrCreate(
            ['slug' => 'sikeu.pembayaran.create'],
            ['name' => 'Proses Pembayaran Loket', 'module' => 'sikeu', 'action' => 'create']
        );
        $roleKasir->permissions()->syncWithoutDetaching([$permKasir->id]);
        $menu = \App\Models\Menu::firstOrCreate(
            ['url' => '/sikeu'],
            ['name' => 'Dashboard Keuangan', 'module' => 'sikeu', 'is_active' => true]
        );
        $roleKasir->menus()->syncWithoutDetaching([$menu->id]);

        $this->superAdmin = User::factory()->create(['username' => 'sa.loket', 'email' => 'sa.loket@test.ac.id']);
        $this->superAdmin->roles()->attach($roleSa->id);

        $this->kasir = User::factory()->create(['username' => 'kasir.loket', 'email' => 'kasir.loket@test.ac.id']);
        $this->kasir->roles()->attach($roleKasir->id);

        $this->unprivileged = User::factory()->create(['username' => 'user.loket', 'email' => 'user.loket@test.ac.id']);

        $this->unitKas = UnitKas::create([
            'nama_kas' => 'Kas Loket Uji',
            'tipe_kas' => 'utama',
            'akun_keuangan_id' => AkunKeuangan::where('kode_akun', '101.01')->value('id'),
            'saldo_awal' => 0,
            'saldo_saat_ini' => 1500000,
            'status' => true,
        ]);

        $this->tagihan = TagihanMahasiswa::create([
            'nomor_tagihan' => 'INV-LOKET-001',
            'mahasiswa_id' => 1,
            'total_tagihan' => 1500000,
            'total_potongan' => 0,
            'total_denda' => 0,
            'total_bayar' => 1500000,
            'status' => TagihanMahasiswa::STATUS_LUNAS,
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
        ]);
    }

    protected function makePayment(string $kode, string $channel, float $amount, string $status = 'success', ?string $paidAt = null): Pembayaran
    {
        return Pembayaran::create([
            'tagihan_id' => $this->tagihan->id,
            'unit_kas_id' => $this->unitKas->id,
            'kode_transaksi' => $kode,
            'channel_bayar' => $channel,
            'jumlah_bayar' => $amount,
            'status' => $status,
            'waktu_bayar' => $paidAt ?? now(),
        ]);
    }

    public function test_bulk_void_loket_berhasil_mengembalikan_saldo_dan_menolak_non_loket(): void
    {
        $p1 = $this->makePayment('LKT-001', 'LOKET_TUNAI', 500000);
        $p2 = $this->makePayment('LKT-002', 'LOKET_TRANSFER', 500000);
        $va = $this->makePayment('VA-001', 'VIRTUAL_ACCOUNT', 500000);

        // User tanpa izin ditolak 403
        Passport::actingAs($this->unprivileged);
        $this->postJson('/api/v1/sikeu/pembayaran/loket/batch-delete', [
            'ids' => [$p1->id],
            'alasan' => 'Koreksi salah input kasir',
        ])->assertStatus(403);

        // Campuran loket + VA ditolak atomik 400
        Passport::actingAs($this->kasir);
        $mixRes = $this->postJson('/api/v1/sikeu/pembayaran/loket/batch-delete', [
            'ids' => [$p1->id, $va->id],
            'alasan' => 'Koreksi salah input kasir',
        ]);
        $mixRes->assertStatus(400, (string) $mixRes->getContent());
        $this->assertSame('success', $p1->fresh()->status);

        // Validasi alasan wajib min 5 karakter
        $this->postJson('/api/v1/sikeu/pembayaran/loket/batch-delete', [
            'ids' => [$p1->id],
            'alasan' => 'abc',
        ])->assertStatus(422);

        // Bulk void 2 transaksi loket berhasil
        $this->postJson('/api/v1/sikeu/pembayaran/loket/batch-delete', [
            'ids' => [$p1->id, $p2->id],
            'alasan' => 'Koreksi input ganda kasir loket',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data', null);

        $this->assertSame(Pembayaran::STATUS_REVERSED, $p1->fresh()->status);
        $this->assertSame(Pembayaran::STATUS_REVERSED, $p2->fresh()->status);
        $this->assertSame('success', $va->fresh()->status);
        $this->assertEquals(500000.0, (float) $this->tagihan->fresh()->total_bayar);
        $this->assertSame(TagihanMahasiswa::STATUS_SEBAGIAN, $this->tagihan->fresh()->status);
        $this->assertEquals(500000.0, (float) $this->unitKas->fresh()->saldo_saat_ini);
    }

    public function test_bulk_void_periode_tutup_buku_diblokir_untuk_kasir_dan_diizinkan_auditor(): void
    {
        PeriodeAkuntansi::create([
            'nama_periode' => 'Periode Uji Tutup',
            'tahun' => (int) now()->year,
            'bulan' => (int) now()->month,
            'tanggal_mulai' => now()->subDays(10)->toDateString(),
            'tanggal_selesai' => now()->addDays(10)->toDateString(),
            'status' => PeriodeAkuntansi::STATUS_DITUTUP,
        ]);

        $p = $this->makePayment('LKT-CLOSE-1', 'LOKET_TUNAI', 250000);

        Passport::actingAs($this->kasir);
        $this->postJson('/api/v1/sikeu/pembayaran/loket/batch-delete', [
            'ids' => [$p->id],
            'alasan' => 'Koreksi input kasir loket',
        ])->assertStatus(400);

        Passport::actingAs($this->superAdmin);
        // Tanpa auditor_catatan ditolak 400
        $this->postJson('/api/v1/sikeu/pembayaran/loket/batch-delete', [
            'ids' => [$p->id],
            'alasan' => 'Koreksi audit periode tutup',
        ])->assertStatus(400);

        // Dengan auditor_catatan berhasil
        $this->postJson('/api/v1/sikeu/pembayaran/loket/batch-delete', [
            'ids' => [$p->id],
            'alasan' => 'Koreksi audit periode tutup',
            'auditor_catatan' => 'Disetujui berdasarkan rekonsiliasi bank.',
        ])
            ->assertOk()
            ->assertJsonPath('data', null);
        $this->assertSame(Pembayaran::STATUS_REVERSED, $p->fresh()->status);
    }
}
