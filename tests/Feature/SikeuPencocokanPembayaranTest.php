<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\ProgramStudi;
use App\Models\Sikeu\DetailTagihan;
use App\Models\Sikeu\MasterBiaya;
use App\Models\Sikeu\Pembayaran;
use App\Models\Sikeu\PencocokanPembayaran;
use App\Models\Sikeu\TagihanMahasiswa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SikeuPencocokanPembayaranTest extends TestCase
{
    use RefreshDatabase;

    private User $studentUser;

    private Mahasiswa $student;

    private User $financeUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->studentUser = User::factory()->create();
        $this->grantPermissions($this->studentUser, [
            'sikeu.tagihan.read',
            'sikeu.pembayaran.create',
        ], 'test-pencocokan-mahasiswa');
        $this->student = $this->createStudent($this->studentUser);

        $this->financeUser = User::factory()->create();
        $this->grantPermissions($this->financeUser, [
            'sikeu.pembayaran.reconcile',
        ], 'test-pencocokan-keuangan');
    }

    public function test_student_can_submit_owned_legacy_payment_but_cannot_submit_another_students_payment(): void
    {
        $own = $this->makeLegacyPayment($this->student);
        $otherUser = User::factory()->create();
        $otherStudent = $this->createStudent($otherUser);
        $other = $this->makeLegacyPayment($otherStudent);

        Passport::actingAs($this->studentUser, [], 'api');

        $this->getJson('/api/v1/mobile/mahasiswa/sikeu/payment-matches')
            ->assertOk()
            ->assertJsonPath('data.pembayaran.0.id', $own['payment']->id)
            ->assertJsonPath('data.pembayaran.0.is_eligible', true)
            ->assertJsonCount(1, 'data.pembayaran');

        $this->postJson('/api/v1/mobile/mahasiswa/sikeu/payment-matches', [
            'pembayaran_id' => $own['payment']->id,
            'to_detail_tagihan_id' => $own['targetDetail']->id,
            'alasan' => 'Pembayaran ini untuk tagihan semester yang belum tercatat.',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseHas('sikeu_pencocokan_pembayaran', [
            'pembayaran_id' => $own['payment']->id,
            'mahasiswa_id' => $this->student->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('sikeu_pembayaran', [
            'id' => $own['payment']->id,
            'tagihan_id' => $own['source']->id,
        ]);

        $this->postJson('/api/v1/mobile/mahasiswa/sikeu/payment-matches', [
            'pembayaran_id' => $other['payment']->id,
            'to_detail_tagihan_id' => $own['targetDetail']->id,
            'alasan' => 'Pembayaran lain yang bukan milik akun ini.',
        ])->assertUnprocessable();
    }

    public function test_finance_can_batch_approve_and_each_decision_is_isolated(): void
    {
        $firstStudent = $this->student;
        $first = $this->makeLegacyPayment($firstStudent);
        $firstRequest = $this->submitAs($this->studentUser, $first);

        $secondUser = User::factory()->create();
        $this->grantPermissions($secondUser, [
            'sikeu.tagihan.read',
            'sikeu.pembayaran.create',
        ], 'test-pencocokan-mahasiswa-2');
        $secondStudent = $this->createStudent($secondUser);
        $second = $this->makeLegacyPayment($secondStudent);
        $secondRequest = $this->submitAs($secondUser, $second);

        PencocokanPembayaran::whereKey($secondRequest->id)->update(['status' => 'rejected']);

        Passport::actingAs($this->financeUser, [], 'api');

        $this->getJson('/api/v1/sikeu/payment-matches?status=pending&per_page=10')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $response = $this->postJson('/api/v1/sikeu/payment-matches/batch-approve', [
            'request_ids' => [$firstRequest->id, $secondRequest->id],
            'catatan_keputusan' => 'Data cocok dengan bukti migrasi.',
        ])->assertOk()
            ->assertJsonPath('data.succeeded', 1)
            ->assertJsonPath('data.failed', 1);

        $response->assertJsonPath('data.results.0.decision', 'approved');
        $this->assertDatabaseHas('sikeu_pencocokan_pembayaran', [
            'id' => $firstRequest->id,
            'status' => 'approved',
            'diputuskan_oleh' => $this->financeUser->id,
        ]);
        $this->assertDatabaseHas('sikeu_pembayaran', [
            'id' => $first['payment']->id,
            'tagihan_id' => $first['target']->id,
        ]);
        $this->assertDatabaseHas('sikeu_tagihan_mahasiswa', [
            'id' => $first['source']->id,
            'status' => 'belum_bayar',
            'total_bayar' => 0,
        ]);
        $this->assertDatabaseHas('sikeu_tagihan_mahasiswa', [
            'id' => $first['target']->id,
            'status' => 'sebagian',
            'total_bayar' => 100,
        ]);
        $this->assertDatabaseHas('sikeu_detail_tagihan', [
            'id' => $first['targetDetail']->id,
            'terbayar' => 100,
        ]);
    }

    public function test_finance_can_directly_reconcile_payment_of_prospective_student(): void
    {
        $made = $this->makeLegacyPayment($this->student);
        $calonId = DB::table('spmb_pendaftaran_calon_mhs')->insertGetId([
            'no_pendaftaran' => 'REG-CALON-1',
            'user_id' => User::factory()->create()->id,
            'nim' => '202720111',
            'nama_lengkap' => 'Calon Uji',
            'program_studi_id' => DB::table('siakad_program_studi')->value('id'),
            'gelombang_id' => $this->makeGelombang(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        // Tagihan calon: mahasiswa_id kosong, hanya calon_mahasiswa_id.
        TagihanMahasiswa::whereKey([$made['source']->id, $made['target']->id])
            ->update(['mahasiswa_id' => null, 'calon_mahasiswa_id' => $calonId]);

        Passport::actingAs($this->financeUser, [], 'api');

        $this->postJson('/api/v1/sikeu/payment-matches/direct', [
            'mahasiswa_id' => $calonId,
            'is_calon' => true,
            'tagihan_id' => $made['target']->id,
            'pembayaran_ids' => [$made['payment']->id],
        ])->assertSuccessful();

        $this->assertDatabaseHas('sikeu_pembayaran', ['id' => $made['payment']->id, 'tagihan_id' => $made['target']->id]);
        $this->assertDatabaseHas('sikeu_pencocokan_pembayaran', ['calon_mahasiswa_id' => $calonId, 'mahasiswa_id' => null, 'status' => 'approved']);
        $this->getJson('/api/v1/sikeu/payment-matches?search=Calon Uji')
            ->assertOk()
            ->assertJsonPath('data.0.mahasiswa.nama_lengkap', 'Calon Uji');
    }

    private function makeGelombang(): int
    {
        $jalurId = DB::table('spmb_jalur_masuk')->insertGetId(['kode' => 'UJI', 'nama' => 'Jalur Uji', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('spmb_gelombang_penerimaan')->insertGetId([
            'jalur_masuk_id' => $jalurId, 'nama' => 'Gelombang Uji', 'tanggal_buka' => now(), 'tanggal_tutup' => now()->addMonth(),
            'kuota_total' => 10, 'status' => 'buka', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_user_without_reconcile_permission_cannot_view_admin_queue(): void
    {
        Passport::actingAs($this->studentUser, [], 'api');

        $this->getJson('/api/v1/sikeu/payment-matches')
            ->assertForbidden()
            ->assertJsonPath('status', 'error');
    }

    public function test_finance_can_batch_reject_without_moving_payment(): void
    {
        $payment = $this->makeLegacyPayment($this->student);
        $request = $this->submitAs($this->studentUser, $payment);

        Passport::actingAs($this->financeUser, [], 'api');

        $this->postJson('/api/v1/sikeu/payment-matches/batch-reject', [
            'request_ids' => [$request->id],
            'catatan_keputusan' => 'Bukti belum cukup untuk memastikan tagihan tujuan.',
        ])->assertOk()
            ->assertJsonPath('data.succeeded', 1)
            ->assertJsonPath('data.results.0.decision', 'rejected');

        $this->assertDatabaseHas('sikeu_pencocokan_pembayaran', [
            'id' => $request->id,
            'status' => 'rejected',
        ]);
        $this->assertDatabaseHas('sikeu_pembayaran', [
            'id' => $payment['payment']->id,
            'tagihan_id' => $payment['source']->id,
        ]);
        $this->assertDatabaseHas('sikeu_tagihan_mahasiswa', [
            'id' => $payment['target']->id,
            'total_bayar' => 0,
        ]);
    }

    public function test_legacy_payment_history_and_match_options_expose_rincian_and_clean_catatan(): void
    {
        $studentUser = User::factory()->create();
        $this->grantPermissions($studentUser, ['sikeu.tagihan.read'], 'mahasiswa');
        $student = $this->createStudent($studentUser);

        $legacyBillNoDetails = TagihanMahasiswa::create([
            'mahasiswa_id' => $student->id,
            'nomor_tagihan' => 'TRX-LEG-TEST001',
            'total_tagihan' => 6750000,
            'total_bayar' => 6750000,
            'status' => 'lunas',
            'source_system' => Pembayaran::SOURCE_LEGACY_MIGRATOR,
        ]);
        Pembayaran::create([
            'tagihan_id' => $legacyBillNoDetails->id,
            'kode_transaksi' => 'C-10710202600007',
            'jumlah_bayar' => 6750000,
            'waktu_bayar' => now(),
            'channel_bayar' => 'NONTUNAI',
            'status' => 'success',
            'catatan' => 'NIM: '.$student->nim.' | #Daftar Ulang',
        ]);

        Passport::actingAs($studentUser, [], 'api');
        $history = $this->getJson('/api/v1/sikeu/mahasiswa/riwayat-pembayaran')
            ->assertOk()
            ->json('data.0');

        $this->assertSame('Riwayat Migrasi', $history['periode_label']);
        $this->assertSame('#Daftar Ulang', $history['rincian_pembayaran']);
        $this->assertSame('#Daftar Ulang', $history['catatan_bersih']);
        $this->assertTrue($history['is_legacy']);
        $this->assertFalse($history['has_detail_rincian']);

        $options = $this->getJson('/api/v1/mobile/mahasiswa/sikeu/payment-matches')
            ->assertOk()
            ->json('data.pembayaran.0');

        $this->assertSame('#Daftar Ulang', $options['rincian_pembayaran']);
        $this->assertSame('#Daftar Ulang', $options['catatan_bersih']);
        $this->assertFalse($options['has_detail_rincian']);

        $fee = MasterBiaya::create([
            'kode' => 'DU-'.fake()->unique()->numerify('#####'),
            'nama' => 'Biaya Daftar Ulang',
            'tipe' => 'spp',
            'is_active' => true,
        ]);
        DetailTagihan::create([
            'tagihan_id' => $legacyBillNoDetails->id,
            'master_biaya_id' => $fee->id,
            'nominal' => 6750000,
            'nominal_bersih' => 6750000,
            'terbayar' => 6750000,
            'keterangan' => 'Biaya Daftar Ulang — Sebagian (tarif Rp 7.500.000, sisa Rp 5.000.000)',
        ]);

        $historyWithDetails = $this->getJson('/api/v1/sikeu/mahasiswa/riwayat-pembayaran')
            ->assertOk()
            ->json('data.0');

        $this->assertTrue($historyWithDetails['has_detail_rincian']);
        $this->assertStringContainsString('Biaya Daftar Ulang', $historyWithDetails['rincian_pembayaran']);
        $this->assertSame(6750000.0, (float) $historyWithDetails['details'][0]['terbayar']);
    }

    private function createStudent(User $user): Mahasiswa
    {
        $prodi = ProgramStudi::create([
            'kode_prodi' => 'PM'.fake()->unique()->numerify('####'),
            'nama' => 'Prodi Pencocokan',
            'jenjang' => 'S1',
            'is_active' => true,
        ]);

        return Mahasiswa::create([
            'user_id' => $user->id,
            'program_studi_id' => $prodi->id,
            'nim' => fake()->unique()->numerify('26########'),
            'nama_lengkap' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'angkatan' => 2026,
            'status' => 'A',
        ]);
    }

    private function makeLegacyPayment(Mahasiswa $student): array
    {
        $fee = MasterBiaya::create([
            'kode' => 'PM-'.fake()->unique()->numerify('#####'),
            'nama' => 'Biaya Pencocokan Migrasi',
            'tipe' => 'spp',
            'is_active' => true,
        ]);
        $source = TagihanMahasiswa::create([
            'mahasiswa_id' => $student->id,
            'nomor_tagihan' => 'SRC-'.fake()->unique()->numerify('########'),
            'total_tagihan' => 100,
            'total_bayar' => 0,
            'status' => 'belum_bayar',
        ]);
        $sourceDetail = DetailTagihan::create([
            'tagihan_id' => $source->id,
            'master_biaya_id' => $fee->id,
            'nominal' => 100,
            'nominal_bersih' => 100,
            'terbayar' => 0,
        ]);
        $target = TagihanMahasiswa::create([
            'mahasiswa_id' => $student->id,
            'nomor_tagihan' => 'TGT-'.fake()->unique()->numerify('########'),
            'total_tagihan' => 500,
            'total_bayar' => 0,
            'status' => 'belum_bayar',
        ]);
        $targetDetail = DetailTagihan::create([
            'tagihan_id' => $target->id,
            'master_biaya_id' => $fee->id,
            'nominal' => 500,
            'nominal_bersih' => 500,
            'terbayar' => 0,
        ]);
        $payment = Pembayaran::create([
            'tagihan_id' => $source->id,
            'kode_transaksi' => 'LEG-'.fake()->unique()->numerify('##########'),
            'jumlah_bayar' => 100,
            'waktu_bayar' => now()->subYear(),
            'channel_bayar' => 'MIGRASI',
            'status' => 'success',
        ]);
        DB::table('sikeu_pembayaran')->where('id', $payment->id)->update([
            'legacy_source' => 'STMIK_SQL_2016',
        ]);
        $payment->refresh();

        return compact('source', 'sourceDetail', 'target', 'targetDetail', 'payment');
    }

    private function submitAs(User $user, array $payment): PencocokanPembayaran
    {
        Passport::actingAs($user, [], 'api');

        $response = $this->postJson('/api/v1/mobile/mahasiswa/sikeu/payment-matches', [
            'pembayaran_id' => $payment['payment']->id,
            'to_detail_tagihan_id' => $payment['targetDetail']->id,
            'alasan' => 'Pembayaran ini perlu dipasangkan ke tagihan yang benar.',
        ])->assertCreated();

        return PencocokanPembayaran::findOrFail($response->json('data.id'));
    }

    private function grantPermissions(User $user, array $slugs, string $roleSlug): void
    {
        $role = Role::firstOrCreate(['slug' => $roleSlug], ['name' => $roleSlug]);
        $permissionIds = [];
        foreach ($slugs as $slug) {
            $permission = Permission::firstOrCreate(
                ['slug' => $slug],
                ['name' => $slug, 'module' => 'sikeu', 'action' => 'update']
            );
            $permissionIds[] = $permission->id;
        }
        $role->permissions()->syncWithoutDetaching($permissionIds);
        $user->roles()->syncWithoutDetaching([$role->id]);
    }
}
