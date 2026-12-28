<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\ProgramKhusus;
use App\Models\Siakad\ProgramStudi;
use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\MasterBiaya;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\SettingTarif;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\User;
use App\Services\IAM\SiakadMahasiswaIntegrationSyncService;
use App\Services\Sikeu\MahasiswaCheckoutService;
use Database\Seeders\Siakad\ProgramKhususSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Passport;
use ReflectionMethod;
use Tests\TestCase;

class SikeuProgramKhususTarifTest extends TestCase
{
    use RefreshDatabase;

    public function test_program_khusus_seeder_is_idempotent_and_deactivates_legacy_rpl(): void
    {
        $this->seed(ProgramKhususSeeder::class);
        $this->seed(ProgramKhususSeeder::class);

        $this->assertSame(8, ProgramKhusus::count());
        $this->assertFalse((bool) ProgramKhusus::where('kode', 'RPL')->value('is_active'));
        foreach (['RPL_PEROLEHAN', 'RPL_TRANSFER', 'K2', 'K3', 'PINDAHAN', 'PETANG', 'VHS'] as $kode) {
            $this->assertTrue((bool) ProgramKhusus::where('kode', $kode)->value('is_active'), "Kode {$kode} harus aktif");
        }
    }

    public function test_students_only_see_tarifs_for_their_own_program_khusus_and_admin_can_store_same_combo_for_different_paths(): void
    {
        $this->seed(ProgramKhususSeeder::class);
        $rplPerolehan = ProgramKhusus::where('kode', 'RPL_PEROLEHAN')->firstOrFail();
        $k2 = ProgramKhusus::where('kode', 'K2')->firstOrFail();

        $prodi = ProgramStudi::create([
            'kode_prodi' => '48401',
            'nama' => 'Farmasi',
            'jenjang' => 'D3',
            'is_active' => true,
        ]);
        $sppBiaya = MasterBiaya::create([
            'kode' => 'SPP_PK_TEST',
            'nama' => 'SPP Bulanan',
            'tipe' => 'spp',
            'is_active' => true,
        ]);
        $skripsiBiaya = MasterBiaya::create([
            'kode' => 'SKRIPSI_GLB',
            'nama' => 'Skripsi',
            'tipe' => 'spp',
            'is_active' => true,
        ]);

        $admin = User::factory()->create();
        $this->grantPermissions($admin, ['sikeu.master.manage', 'sikeu.tagihan.create', 'sikeu.tagihan.read'], 'admin_keuangan_pk_test');
        Passport::actingAs($admin, [], 'api');

        $k2Res = $this->postJson('/api/v1/sikeu/pembayaran-mahasiswa/tarif', [
            'master_biaya_id' => $sppBiaya->id,
            'tahun_angkatan' => 2026,
            'program_studi_id' => $prodi->id,
            'program_khusus_id' => $k2->id,
            'semester' => 1,
            'nominal' => 600000,
        ])->assertCreated();

        $this->assertSame($k2->id, $k2Res->json('data.program_khusus.id'));

        $rplRes = $this->postJson('/api/v1/sikeu/pembayaran-mahasiswa/tarif', [
            'master_biaya_id' => $sppBiaya->id,
            'tahun_angkatan' => 2026,
            'program_studi_id' => $prodi->id,
            'program_khusus_id' => $rplPerolehan->id,
            'semester' => 1,
            'nominal' => 950000,
        ])->assertCreated();

        $this->assertSame($rplPerolehan->id, $rplRes->json('data.program_khusus.id'));

        $this->postJson('/api/v1/sikeu/pembayaran-mahasiswa/tarif', [
            'master_biaya_id' => $sppBiaya->id,
            'tahun_angkatan' => 2026,
            'program_studi_id' => $prodi->id,
            'program_khusus_id' => null,
            'semester' => 1,
            'nominal' => 500000,
        ])->assertCreated();

        $globalSkripsiTarif = SettingTarif::create([
            'master_biaya_id' => $skripsiBiaya->id,
            'tahun_angkatan' => 2026,
            'program_studi_id' => null,
            'program_khusus_id' => null,
            'jalur_kelas' => 'Reguler',
            'nominal' => 1500000,
            'is_active' => true,
        ]);

        // Mahasiswa RPL_PEROLEHAN (E26047-like)
        $rplUser = User::factory()->create();
        $this->grantPermissions($rplUser, ['sikeu.tagihan.read'], 'mahasiswa');
        $rplMhs = Mahasiswa::create([
            'user_id' => $rplUser->id,
            'program_studi_id' => $prodi->id,
            'program_khusus_id' => $rplPerolehan->id,
            'nim' => 'E26047',
            'nama_lengkap' => 'Mahasiswa RPL Perolehan',
            'email' => $rplUser->email,
            'angkatan' => 2026,
            'status' => 'A',
        ]);

        // Mahasiswa K2
        $k2User = User::factory()->create();
        $this->grantPermissions($k2User, ['sikeu.tagihan.read'], 'mahasiswa');
        Mahasiswa::create([
            'user_id' => $k2User->id,
            'program_studi_id' => $prodi->id,
            'program_khusus_id' => $k2->id,
            'nim' => 'E26099',
            'nama_lengkap' => 'Mahasiswa K2',
            'email' => $k2User->email,
            'angkatan' => 2026,
            'status' => 'A',
        ]);

        // RPL_PEROLEHAN hanya melihat tarif RPL_PEROLEHAN di kedua endpoint
        Passport::actingAs($rplUser, [], 'api');
        $rplSettingRes = $this->getJson('/api/v1/sikeu/master/setting-tarif');
        $this->assertSame(200, $rplSettingRes->status(), 'setting-tarif: ' . $rplSettingRes->getContent());
        $rplSettingIds = collect($rplSettingRes->json('data'))
            ->pluck('id')->all();
        $this->assertSame([$rplRes->json('data.id')], $rplSettingIds);

        $rplTarifRes = $this->getJson('/api/v1/sikeu/pembayaran-mahasiswa/tarif');
        $this->assertSame(200, $rplTarifRes->status(), 'pembayaran-mahasiswa/tarif: ' . $rplTarifRes->getContent());
        $rplTarifIds = collect($rplTarifRes->json('data'))
            ->pluck('id')->all();
        $this->assertSame([$rplRes->json('data.id')], $rplTarifIds);

        // Dengan include_global=true, tarif global (Skripsi) ikut muncul, sedangkan K2 tetap tidak bocor
        $rplWithGlobalIds = collect($this->getJson('/api/v1/sikeu/master/setting-tarif?include_global=true')->assertOk()->json('data'))
            ->pluck('id')->sort()->values()->all();
        $this->assertContains($globalSkripsiTarif->id, $rplWithGlobalIds);
        $this->assertNotContains($k2Res->json('data.id'), $rplWithGlobalIds);

        // Mahasiswa RPL_PEROLEHAN tidak boleh bypass ke program khusus K2 lewat query param
        $this->getJson('/api/v1/sikeu/master/setting-tarif?program_khusus_id=' . $k2->id)->assertForbidden();
        $this->getJson('/api/v1/sikeu/pembayaran-mahasiswa/tarif?program_khusus_id=' . $k2->id)->assertForbidden();

        // K2 hanya melihat tarif K2
        Passport::actingAs($k2User, [], 'api');
        $k2SettingIds = collect($this->getJson('/api/v1/sikeu/master/setting-tarif')->assertOk()->json('data'))
            ->pluck('id')->all();
        $this->assertSame([$k2Res->json('data.id')], $k2SettingIds);

        // createTagihanMandiri menolak tarif K2 bagi mahasiswa RPL_PEROLEHAN (422 ValidationException)
        $checkout = app(MahasiswaCheckoutService::class);
        $this->expectException(ValidationException::class);
        $checkout->createTagihanMandiri($rplMhs, [$k2Res->json('data.id')], 'BSN');
    }

    public function test_create_tagihan_mandiri_allows_matching_and_global_tarifs(): void
    {
        $this->seed(ProgramKhususSeeder::class);
        $rplPerolehan = ProgramKhusus::where('kode', 'RPL_PEROLEHAN')->firstOrFail();

        $prodi = ProgramStudi::create([
            'kode_prodi' => '48402',
            'nama' => 'Farmasi B',
            'jenjang' => 'D3',
            'is_active' => true,
        ]);
        $user = User::factory()->create();
        $mhs = Mahasiswa::create([
            'user_id' => $user->id,
            'program_studi_id' => $prodi->id,
            'program_khusus_id' => $rplPerolehan->id,
            'nim' => 'E26048',
            'nama_lengkap' => 'Mahasiswa RPL Valid',
            'email' => $user->email,
            'angkatan' => 2026,
            'status' => 'A',
        ]);
        $biayaKhusus = MasterBiaya::create([
            'kode' => 'UKT_RPL_OK',
            'nama' => 'UKT RPL',
            'tipe' => 'spp',
            'is_active' => true,
        ]);
        $biayaGlobal = MasterBiaya::create([
            'kode' => 'UKOM_GLB_OK',
            'nama' => 'Ukomnas',
            'tipe' => 'spp',
            'is_active' => true,
        ]);

        $tKhusus = SettingTarif::create([
            'master_biaya_id' => $biayaKhusus->id,
            'tahun_angkatan' => 2026,
            'program_studi_id' => $prodi->id,
            'program_khusus_id' => $rplPerolehan->id,
            'jalur_kelas' => $rplPerolehan->nama,
            'nominal' => 1000000,
            'is_active' => true,
        ]);
        $tGlobal = SettingTarif::create([
            'master_biaya_id' => $biayaGlobal->id,
            'tahun_angkatan' => 2026,
            'program_studi_id' => null,
            'program_khusus_id' => null,
            'jalur_kelas' => 'Reguler',
            'nominal' => 500000,
            'is_active' => true,
        ]);

        $result = app(MahasiswaCheckoutService::class)->createTagihanMandiri($mhs, [$tKhusus->id, $tGlobal->id], 'BSN');
        $this->assertNotEmpty($result['tagihan_id']);
        $this->assertDatabaseHas('sikeu_tagihan_mahasiswa', [
            'id' => $result['tagihan_id'],
            'total_tagihan' => 1500000,
        ]);
    }

    public function test_direct_reconcile_saves_multiple_legacy_payments_to_target_bill(): void
    {
        $admin = User::factory()->create();
        $this->grantPermissions($admin, ['sikeu.pembayaran.reconcile'], 'admin_keuangan_reconcile');

        $studentUser = User::factory()->create();
        $prodi = ProgramStudi::create([
            'kode_prodi' => 'PM9999',
            'nama' => 'Prodi Koreksi',
            'jenjang' => 'S1',
            'is_active' => true,
        ]);
        $mhs = Mahasiswa::create([
            'user_id' => $studentUser->id,
            'program_studi_id' => $prodi->id,
            'nim' => '2699990001',
            'nama_lengkap' => 'Mahasiswa Uji Koreksi',
            'email' => $studentUser->email,
            'angkatan' => 2026,
            'status' => 'A',
        ]);
        $fee = MasterBiaya::create([
            'kode' => 'KOR-001',
            'nama' => 'Daftar Ulang Koreksi',
            'tipe' => 'spp',
            'is_active' => true,
        ]);

        $src1 = TagihanMahasiswa::create([
            'mahasiswa_id' => $mhs->id,
            'nomor_tagihan' => 'TRX-LEG-KOR1',
            'total_tagihan' => 100000,
            'total_bayar' => 0,
            'status' => 'lunas',
            'source_system' => Pembayaran::SOURCE_LEGACY_MIGRATOR,
        ]);
        $pay1 = Pembayaran::create([
            'tagihan_id' => $src1->id,
            'kode_transaksi' => 'C-10101202600001',
            'jumlah_bayar' => 100000,
            'waktu_bayar' => now()->subDays(2),
            'channel_bayar' => 'NONTUNAI',
            'status' => 'success',
        ]);
        DB::table('sikeu_pembayaran')->where('id', $pay1->id)->update(['legacy_source' => 'SEQUELIZE_SIKEUDB']);

        $src2 = TagihanMahasiswa::create([
            'mahasiswa_id' => $mhs->id,
            'nomor_tagihan' => 'TRX-LEG-KOR2',
            'total_tagihan' => 150000,
            'total_bayar' => 0,
            'status' => 'lunas',
            'source_system' => Pembayaran::SOURCE_LEGACY_MIGRATOR,
        ]);
        $pay2 = Pembayaran::create([
            'tagihan_id' => $src2->id,
            'kode_transaksi' => 'C-10101202600002',
            'jumlah_bayar' => 150000,
            'waktu_bayar' => now()->subDay(),
            'channel_bayar' => 'NONTUNAI',
            'status' => 'success',
        ]);
        DB::table('sikeu_pembayaran')->where('id', $pay2->id)->update(['legacy_source' => 'SEQUELIZE_SIKEUDB']);

        $target = TagihanMahasiswa::create([
            'mahasiswa_id' => $mhs->id,
            'nomor_tagihan' => 'INV-TGT-KOR1',
            'total_tagihan' => 500000,
            'total_bayar' => 0,
            'status' => 'belum_bayar',
        ]);
        $targetDetail = DetailTagihan::create([
            'tagihan_id' => $target->id,
            'master_biaya_id' => $fee->id,
            'nominal' => 500000,
            'nominal_bersih' => 500000,
            'terbayar' => 0,
        ]);

        Passport::actingAs($admin, [], 'api');
        $this->postJson('/api/v1/sikeu/payment-matches/direct', [
            'mahasiswa_id' => $mhs->id,
            'tagihan_id' => $target->id,
            'pembayaran_ids' => [$pay1->id, $pay2->id],
            'catatan_keputusan' => 'Koreksi langsung uji 2 transaksi',
        ])->assertCreated()
            ->assertJsonPath('data.count', 2)
            ->assertJsonPath('data.status', 'approved');

        $this->assertDatabaseHas('sikeu_pembayaran', ['id' => $pay1->id, 'tagihan_id' => $target->id]);
        $this->assertDatabaseHas('sikeu_pembayaran', ['id' => $pay2->id, 'tagihan_id' => $target->id]);
        $this->assertDatabaseHas('sikeu_detail_tagihan', ['id' => $targetDetail->id, 'terbayar' => 250000]);
        $this->assertDatabaseHas('sikeu_tagihan_mahasiswa', ['id' => $target->id, 'total_bayar' => 250000, 'status' => 'sebagian']);
    }

    public function test_nim_fallback_skips_when_identity_differs(): void
    {
        $prodi = ProgramStudi::create([
            'kode_prodi' => '48409',
            'nama' => 'Farmasi Sync',
            'jenjang' => 'D3',
            'is_active' => true,
        ]);
        Mahasiswa::create([
            'program_studi_id' => $prodi->id,
            'nim' => 'E26047',
            'nama_lengkap' => 'RINA KUSUMA DEWI',
            'nik' => '3311000000000001',
            'tanggal_lahir' => '2004-01-10',
            'email' => 'rina@example.com',
            'angkatan' => 2026,
            'status' => 'A',
        ]);

        $service = app(SiakadMahasiswaIntegrationSyncService::class);
        $method = new ReflectionMethod($service, 'resolveExistingStudent');
        $method->setAccessible(true);

        $skipped = $method->invoke($service, 'uuid-pddikti-lain', 'E26047', [
            'nama_mahasiswa' => 'BUDI SANTOSO PRATAMA',
            'nik' => '3311000000009999',
            'tanggal_lahir' => '2003-08-22',
        ]);
        $this->assertFalse($skipped);

        $matched = $method->invoke($service, 'uuid-pddikti-sama', 'E26047', [
            'nama_mahasiswa' => 'RINA KUSUMA DEWI',
            'nik' => '3311000000000001',
            'tanggal_lahir' => '2004-01-10',
        ]);
        $this->assertInstanceOf(Mahasiswa::class, $matched);
        $this->assertSame('E26047', $matched->nim);
    }

    private function grantPermissions(User $user, array $slugs, string $roleSlug): void
    {
        $role = Role::firstOrCreate(['slug' => $roleSlug], ['name' => $roleSlug]);
        $permissionIds = [];
        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'module' => 'sikeu', 'action' => 'read']
            );
            $permissionIds[] = $permission->id;
        }
        $role->permissions()->syncWithoutDetaching($permissionIds);
        $menuIds = [];
        foreach (['/sikeu', '/sikeu/master', '/sikeu/pembayaran-mahasiswa/tarif'] as $url) {
            $menuIds[] = \App\Models\Menu::firstOrCreate(
                ['url' => $url],
                ['name' => $url, 'module' => 'sikeu', 'is_active' => true]
            )->id;
        }
        $role->menus()->syncWithoutDetaching($menuIds);
        $user->roles()->syncWithoutDetaching([$role->id]);
    }
}
