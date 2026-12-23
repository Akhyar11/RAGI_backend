<?php

namespace Tests\Feature;

use App\Models\Gedung;
use App\Models\KategoriAset;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Ruangan;
use App\Models\Sinapra\MasterAsalPengadaan;
use App\Models\User;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SinapraMasterAsalPengadaanTest extends TestCase
{
    protected User $adminUser;
    protected User $regularUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true]);

        $adminRole = Role::firstOrCreate(
            ['slug' => 'superadmin'],
            ['name' => 'Super Administrator', 'is_active' => true]
        );
        $this->adminUser = User::factory()->create();
        $this->adminUser->roles()->sync([$adminRole->id]);

        $dosenRole = Role::firstOrCreate(
            ['slug' => 'dosen'],
            ['name' => 'Dosen', 'is_active' => true]
        );
        $this->regularUser = User::factory()->create();
        $this->regularUser->roles()->sync([$dosenRole->id]);
    }

    public function test_unauthorized_user_cannot_mutate_master_asal_pengadaan(): void
    {
        Passport::actingAs($this->regularUser);

        $this->postJson('/api/sinapra/master/asal-pengadaan', [
            'kode' => 'UNAUTHORIZED',
            'nama' => 'Tidak Berhak',
        ])->assertStatus(403);
    }

    public function test_admin_can_crud_master_asal_pengadaan_and_sync_to_aset(): void
    {
        Passport::actingAs($this->adminUser);

        // 1. Create
        $createRes = $this->postJson('/api/sinapra/master/asal-pengadaan', [
            'kode' => 'MANDIRI_UJI',
            'nama' => 'Pembelian Mandiri Lab',
            'keterangan' => 'Pengadaan langsung dari anggaran unit lab',
            'urutan' => 10,
            'is_active' => true,
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.kode', 'MANDIRI_UJI')
            ->assertJsonPath('data.nama', 'Pembelian Mandiri Lab');

        $masterId = (int) $createRes->json('data.id');

        // 2. Duplicate kode rejected
        $this->postJson('/api/sinapra/master/asal-pengadaan', [
            'kode' => 'MANDIRI_UJI',
            'nama' => 'Duplikat Kode',
        ])->assertStatus(422);

        // 3. List & all=1
        $this->getJson('/api/sinapra/master/asal-pengadaan?all=1')
            ->assertStatus(200)
            ->assertJsonFragment(['kode' => 'MANDIRI_UJI']);

        // 4. Create Aset linked to master asal_pengadaan_id
        $kategori = KategoriAset::create([
            'kode' => 'KAT-AP-' . uniqid(),
            'nama' => 'Kategori AP Test',
            'masa_manfaat_tahun' => 4,
            'tarif_penyusutan_persen' => 25,
        ]);
        $gedung = Gedung::create([
            'kode' => 'GD-AP-' . uniqid(),
            'nama' => 'Gedung AP',
            'jumlah_lantai' => 1,
            'status' => 'aktif',
        ]);
        $ruangan = Ruangan::create([
            'gedung_id' => $gedung->id,
            'kode' => 'R-AP-' . uniqid(),
            'nama' => 'Ruang AP',
            'lantai' => 1,
            'kapasitas' => 10,
            'status' => 'tersedia',
        ]);

        $asetRes = $this->postJson('/api/sinapra/aset', [
            'mode' => 'satuan',
            'kategori_id' => $kategori->id,
            'ruangan_id' => $ruangan->id,
            'nama' => 'Oscilloscope Lab',
            'tanggal_perolehan' => '2026-01-10',
            'tanggal_pengadaan' => '2026-01-05',
            'asal_pengadaan_id' => $masterId,
            'jumlah' => 2,
            'harga_perolehan' => 5000000,
            'kondisi' => 'baik',
            'status' => 'tersedia',
        ]);

        $asetRes->assertStatus(201)
            ->assertJsonPath('data.asal_pengadaan_id', $masterId)
            ->assertJsonPath('data.asal_pengadaan', 'Pembelian Mandiri Lab')
            ->assertJsonPath('data.master_asal_pengadaan.kode', 'MANDIRI_UJI');

        // 5. Update Master Asal Pengadaan syncs nama ke aset terkait
        $this->putJson("/api/sinapra/master/asal-pengadaan/{$masterId}", [
            'kode' => 'MANDIRI_UJI',
            'nama' => 'Pembelian Mandiri Fakultas',
            'urutan' => 10,
            'is_active' => true,
        ])->assertStatus(200)
            ->assertJsonPath('data.nama', 'Pembelian Mandiri Fakultas');

        $this->assertDatabaseHas('sinapra_aset', [
            'asal_pengadaan_id' => $masterId,
            'asal_pengadaan' => 'Pembelian Mandiri Fakultas',
        ]);

        // 6. Soft Delete
        $this->deleteJson("/api/sinapra/master/asal-pengadaan/{$masterId}")
            ->assertStatus(200);

        $this->assertSoftDeleted('sinapra_master_asal_pengadaan', ['id' => $masterId]);
    }
}
