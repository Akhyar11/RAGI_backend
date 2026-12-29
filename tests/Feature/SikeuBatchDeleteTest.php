<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Sikeu\AkunKeuangan;
use App\Models\Sikeu\JurnalUmum;
use App\Models\Sikeu\MasterBiaya;
use App\Models\Sikeu\PotonganMahasiswa;
use App\Models\Sikeu\SettingTarif;
use App\Models\Sikeu\TarifUkt;
use App\Models\Sikeu\TutupKasUnit;
use App\Models\Sikeu\UangMukaKerja;
use App\Models\Sikeu\UnitKas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SikeuBatchDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $unprivileged;
    protected UnitKas $unitKasA;
    protected UnitKas $unitKasB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();

        $this->superAdmin = User::factory()->create(['username' => 'sa.batch', 'email' => 'sa.batch@test.ac.id']);
        $roleSa = Role::firstOrCreate(['slug' => 'superadmin'], ['name' => 'Super Admin']);
        $this->superAdmin->roles()->attach($roleSa->id);

        $this->unprivileged = User::factory()->create(['username' => 'user.batch', 'email' => 'user.batch@test.ac.id']);

        $akun = AkunKeuangan::firstOrCreate(
            ['kode_akun' => '101.01'],
            ['nama_akun' => 'Kas Utama', 'tipe_akun' => 'aset', 'saldo_normal' => 'debet', 'is_active' => true]
        );

        $this->unitKasA = UnitKas::create([
            'nama_kas' => 'Kas Batch A',
            'tipe_kas' => 'utama',
            'akun_keuangan_id' => $akun->id,
            'saldo_awal' => 0,
            'saldo_saat_ini' => 0,
            'status' => true,
        ]);
        $this->unitKasB = UnitKas::create([
            'nama_kas' => 'Kas Batch B',
            'tipe_kas' => 'operasional',
            'akun_keuangan_id' => $akun->id,
            'saldo_awal' => 0,
            'saldo_saat_ini' => 0,
            'status' => true,
        ]);
    }

    public function test_batch_delete_unit_kas(): void
    {
        Passport::actingAs($this->unprivileged);
        $this->postJson('/api/v1/sikeu/master/unit-kas/batch-delete', [
            'ids' => [$this->unitKasA->id],
        ])->assertStatus(403);

        Passport::actingAs($this->superAdmin);

        $this->postJson('/api/v1/sikeu/master/unit-kas/batch-delete', [
            'ids' => [$this->unitKasA->id, $this->unitKasB->id],
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data', null);

        $this->assertDatabaseMissing('sikeu_unit_kas', ['id' => $this->unitKasA->id]);
        $this->assertDatabaseMissing('sikeu_unit_kas', ['id' => $this->unitKasB->id]);
    }

    public function test_batch_delete_umk_menolak_status_selesai_dan_non_authorized(): void
    {
        $umkAktif = UangMukaKerja::create([
            'unit_kas_id' => $this->unitKasA->id,
            'nama_penerima' => 'Penerima Aktif',
            'tanggal' => now()->toDateString(),
            'total' => 500000,
            'status' => 'aktif',
        ]);
        $umkSelesai = UangMukaKerja::create([
            'unit_kas_id' => $this->unitKasA->id,
            'nama_penerima' => 'Penerima Selesai',
            'tanggal' => now()->toDateString(),
            'total' => 750000,
            'status' => 'selesai',
        ]);

        // Unprivileged user ditolak 403
        Passport::actingAs($this->unprivileged);
        $this->postJson('/api/v1/sikeu/umk/batch-delete', ['ids' => [$umkAktif->id]])
            ->assertStatus(403);

        // Admin mencoba hapus campuran aktif + selesai → atomik ditolak 400
        Passport::actingAs($this->superAdmin);
        $this->postJson('/api/v1/sikeu/umk/batch-delete', ['ids' => [$umkAktif->id, $umkSelesai->id]])
            ->assertStatus(400);
        $this->assertDatabaseHas('sikeu_umk', ['id' => $umkAktif->id]);

        // Hapus yang aktif saja → berhasil (soft delete)
        $this->postJson('/api/v1/sikeu/umk/batch-delete', ['ids' => [$umkAktif->id]])
            ->assertOk()
            ->assertJsonPath('data', null);
        $this->assertSoftDeleted('sikeu_umk', ['id' => $umkAktif->id]);
    }

    public function test_batch_delete_tutup_kas(): void
    {
        $k1 = TutupKasUnit::create([
            'unit_kas_id' => $this->unitKasA->id,
            'tanggal' => '2026-12-01',
            'saldo_awal' => 0,
            'saldo_masuk' => 0,
            'saldo_keluar' => 0,
            'saldo_akhir' => 0,
        ]);
        $k2 = TutupKasUnit::create([
            'unit_kas_id' => $this->unitKasB->id,
            'tanggal' => '2026-12-02',
            'saldo_awal' => 0,
            'saldo_masuk' => 0,
            'saldo_keluar' => 0,
            'saldo_akhir' => 0,
        ]);

        Passport::actingAs($this->unprivileged);
        $this->postJson('/api/v1/sikeu/tutup-kas/batch-delete', ['ids' => [$k1->id]])->assertStatus(403);

        Passport::actingAs($this->superAdmin);
        $this->postJson('/api/v1/sikeu/tutup-kas/batch-delete', ['ids' => [$k1->id, $k2->id]])
            ->assertOk()
            ->assertJsonPath('data', null);
        $this->assertDatabaseMissing('sikeu_tutup_kas', ['id' => $k1->id]);
        $this->assertDatabaseMissing('sikeu_tutup_kas', ['id' => $k2->id]);
    }

    public function test_batch_delete_jurnal_menolak_otomatis(): void
    {
        $manual = JurnalUmum::create([
            'nomor_jurnal' => 'JRN-MAN-001',
            'tanggal_jurnal' => now()->toDateString(),
            'jenis_sumber' => 'penyesuaian',
            'keterangan' => 'Jurnal manual uji',
            'total_debet' => 100000,
            'total_kredit' => 100000,
            'status_posting' => 'posted',
            'referensi_id' => null,
        ]);
        $auto = JurnalUmum::create([
            'nomor_jurnal' => 'JRN-AUTO-001',
            'tanggal_jurnal' => now()->toDateString(),
            'jenis_sumber' => 'pembayaran_mahasiswa',
            'keterangan' => 'Jurnal otomatis uji',
            'total_debet' => 100000,
            'total_kredit' => 100000,
            'status_posting' => 'posted',
            'referensi_id' => 999,
        ]);

        Passport::actingAs($this->superAdmin);
        $this->postJson('/api/v1/sikeu/akuntansi/jurnal/batch-delete', ['ids' => [$manual->id, $auto->id]])
            ->assertStatus(400);
        $this->assertDatabaseHas('sikeu_jurnal_umum', ['id' => $manual->id]);

        $this->postJson('/api/v1/sikeu/akuntansi/jurnal/batch-delete', ['ids' => [$manual->id]])
            ->assertOk()
            ->assertJsonPath('data', null);
        $this->assertDatabaseMissing('sikeu_jurnal_umum', ['id' => $manual->id]);
    }

    public function test_batch_delete_master_biaya_tarif_setting_tarif_ukt_dan_potongan(): void
    {
        Passport::actingAs($this->superAdmin);

        $b1 = MasterBiaya::create(['kode' => 'BD-1', 'nama' => 'Biaya Uji 1', 'tipe' => 'lainnya', 'nominal_standar' => 100000]);
        $b2 = MasterBiaya::create(['kode' => 'BD-2', 'nama' => 'Biaya Uji 2', 'tipe' => 'lainnya', 'nominal_standar' => 200000]);

        $t1 = SettingTarif::create(['master_biaya_id' => $b1->id, 'tahun_angkatan' => 2026, 'jalur_kelas' => 'Reguler', 'nominal' => 100000, 'is_active' => true]);
        $t2 = SettingTarif::create(['master_biaya_id' => $b2->id, 'tahun_angkatan' => 2026, 'jalur_kelas' => 'Reguler', 'nominal' => 200000, 'is_active' => true]);

        $this->postJson('/api/v1/sikeu/pembayaran-mahasiswa/tarif/batch-delete', ['ids' => [$t1->id]])
            ->assertOk()
            ->assertJsonPath('data', null);
        $this->postJson('/api/v1/sikeu/master/setting-tarif/batch-delete', ['ids' => [$t2->id]])
            ->assertOk()
            ->assertJsonPath('data', null);

        $this->postJson('/api/v1/sikeu/master/master-biaya/batch-delete', ['ids' => [$b1->id, $b2->id]])
            ->assertOk()
            ->assertJsonPath('data', null);

        $ukt = TarifUkt::create([
            'tahun_angkatan' => 2026,
            'jalur_kelas' => 'Reguler',
            'kelompok_ukt' => 1,
            'prodi' => 'Informatika',
            'nama_kelompok' => 'UKT 1',
            'nominal' => 500000,
        ]);
        $this->postJson('/api/v1/sikeu/master/tarif-ukt/batch-delete', ['ids' => [$ukt->id]])
            ->assertOk()
            ->assertJsonPath('data', null);

        $pot = PotonganMahasiswa::create([
            'mahasiswa_id' => 1,
            'nama_potongan' => 'Potongan Uji',
            'tipe_potongan' => 'nominal',
            'nilai_potongan' => 50000,
            'status' => 'aktif',
        ]);
        $this->postJson('/api/v1/sikeu/master/potongan-mahasiswa/batch-delete', ['ids' => [$pot->id]])
            ->assertOk()
            ->assertJsonPath('data', null);

        // Validasi array kosong
        $this->postJson('/api/v1/sikeu/master/unit-kas/batch-delete', ['ids' => []])
            ->assertStatus(422);
    }

    public function test_batch_delete_dispensasi_rbac_dan_validasi(): void
    {
        Passport::actingAs($this->unprivileged);
        $this->postJson('/api/v1/sikeu/dispensasi/batch-delete', ['ids' => [1]])->assertStatus(403);

        Passport::actingAs($this->superAdmin);
        $this->postJson('/api/v1/sikeu/dispensasi/batch-delete', ['ids' => []])->assertStatus(422);
    }
}
