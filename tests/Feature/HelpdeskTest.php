<?php

namespace Tests\Feature;

use App\Events\Helpdesk\PercakapanBerubah;
use App\Models\CoreNotification;
use App\Models\Helpdesk\Percakapan;
use App\Models\Helpdesk\Pesan;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HelpdeskTest extends TestCase
{
    use RefreshDatabase;

    private User $pengguna;

    private User $petugas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPassport();
        config(['filesystems.private_disk' => 'local', 'filesystems.public_disk' => 'public']);
        Storage::fake('local');
        Storage::fake('public');

        // ID 1 tanpa role dianggap superadmin (bootstrap), jadi dipakai akun cadangan lebih dulu.
        User::factory()->create();
        $this->pengguna = User::factory()->create(['is_active' => true]);
        $this->petugas = User::factory()->create(['is_active' => true]);
        $role = Role::create(['name' => 'Petugas TI', 'slug' => 'petugas_ti', 'is_active' => true]);
        $role->permissions()->attach(Permission::whereIn('slug', ['iam.helpdesk.read', 'iam.helpdesk.manage'])->pluck('id'));
        $this->petugas->roles()->attach($role->id);
    }

    private function kirim(User $user, array $data)
    {
        return $this->actingAs($user, 'api')->post('/api/v1/helpdesk/saya/pesan', $data, ['Accept' => 'application/json']);
    }

    public function test_pengguna_mengirim_dan_petugas_membalas_dengan_label(): void
    {
        $this->kirim($this->pengguna, ['isi' => 'Tidak bisa login'])->assertCreated();
        $daftar = $this->actingAs($this->petugas, 'api')->getJson('/api/v1/helpdesk/percakapan?status=belum_dibaca')->assertOk();
        $daftar->assertJsonPath('data.0.belum_dibaca', 1);
        $id = $daftar->json('data.0.id');

        $this->actingAs($this->petugas, 'api')->postJson("/api/v1/helpdesk/percakapan/{$id}/pesan", ['isi' => 'Sudah kami reset'])->assertCreated();

        $this->actingAs($this->pengguna, 'api')->getJson('/api/v1/helpdesk/saya/ringkasan')->assertJsonPath('data.belum_dibaca', 1);
        $this->actingAs($this->pengguna, 'api')->getJson('/api/v1/helpdesk/saya')
            ->assertJsonPath('data.1.pengirim', 'Unit TI')->assertJsonPath('data.1.is_balasan', true);
        $this->actingAs($this->pengguna, 'api')->getJson('/api/v1/helpdesk/saya/ringkasan')->assertJsonPath('data.belum_dibaca', 0);
    }

    public function test_pesan_memunculkan_satu_notifikasi_dan_hilang_setelah_dibaca(): void
    {
        $this->kirim($this->pengguna, ['isi' => 'Halo'])->assertCreated();
        $this->kirim($this->pengguna, ['isi' => 'Masih error'])->assertCreated();
        $this->assertSame(1, CoreNotification::where('user_id', $this->petugas->id)->where('is_read', false)->count());
        $this->assertSame('Masih error', CoreNotification::where('user_id', $this->petugas->id)->value('message'));

        $id = Percakapan::firstOrFail()->id;
        $this->actingAs($this->petugas, 'api')->getJson("/api/v1/helpdesk/percakapan/{$id}")->assertOk();
        $this->assertSame(0, CoreNotification::where('user_id', $this->petugas->id)->where('is_read', false)->count());

        $this->actingAs($this->petugas, 'api')->postJson("/api/v1/helpdesk/percakapan/{$id}/pesan", ['isi' => 'Siap'])->assertCreated();
        $this->assertDatabaseHas('core_notifications', ['user_id' => $this->pengguna->id, 'title' => 'Pesan baru dari Unit TI', 'url' => '/dashboard?chat=1']);
    }

    public function test_status_pesan_terkirim_diterima_lalu_dibaca(): void
    {
        $this->kirim($this->pengguna, ['isi' => 'Halo'])->assertCreated()->assertJsonPath('data.status', 'terkirim');
        $status = fn () => $this->actingAs($this->pengguna, 'api')->getJson('/api/v1/helpdesk/saya')->json('data.0.status');

        $this->actingAs($this->petugas, 'api')->getJson('/api/v1/helpdesk/saya/ringkasan')->assertOk();
        $this->assertSame('diterima', $status());

        $id = Percakapan::firstOrFail()->id;
        $this->actingAs($this->petugas, 'api')->getJson("/api/v1/helpdesk/percakapan/{$id}")->assertOk();
        $this->assertSame('dibaca', $status());
    }

    public function test_perubahan_disiarkan_dan_saluran_dibatasi(): void
    {
        Event::fake([PercakapanBerubah::class]);
        $this->kirim($this->pengguna, ['isi' => 'Halo'])->assertCreated();
        Event::assertDispatchedTimes(PercakapanBerubah::class, 1);
        $this->actingAs($this->petugas, 'api')->getJson('/api/v1/helpdesk/saya/ringkasan')->assertOk();
        $this->actingAs($this->petugas, 'api')->getJson('/api/v1/helpdesk/saya/ringkasan')->assertOk();
        // Pengecekan kedua tidak mengubah apa pun, jadi tidak ada siaran tambahan.
        Event::assertDispatchedTimes(PercakapanBerubah::class, 2);

        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1']);
        require base_path('routes/channels.php');
        $minta = fn (User $u, string $saluran) => $this->actingAs($u, 'api')->postJson('/api/v1/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => $saluran]);
        $minta($this->pengguna, 'private-helpdesk.pengguna.'.$this->pengguna->id)->assertOk();
        $minta($this->petugas, 'private-helpdesk.petugas')->assertOk();
        $minta($this->pengguna, 'private-helpdesk.petugas')->assertForbidden();
        $minta($this->pengguna, 'private-helpdesk.pengguna.'.$this->petugas->id)->assertForbidden();
    }

    public function test_tanpa_izin_ditolak_dan_tidak_melihat_percakapan_orang_lain(): void
    {
        $this->kirim($this->pengguna, ['isi' => 'Rahasia'])->assertCreated();
        $lain = User::factory()->create(['is_active' => true]);

        $this->actingAs($lain, 'api')->getJson('/api/v1/helpdesk/percakapan')->assertForbidden();
        $this->actingAs($lain, 'api')->getJson('/api/v1/helpdesk/percakapan/1')->assertForbidden();
        $this->actingAs($lain, 'api')->postJson('/api/v1/helpdesk/percakapan/1/pesan', ['isi' => 'x'])->assertForbidden();
        $this->actingAs($lain, 'api')->getJson('/api/v1/helpdesk/saya')->assertOk()->assertJsonPath('data', []);
    }

    public function test_lampiran_divalidasi_dan_dihapus_setelah_masa_simpan(): void
    {
        $this->kirim($this->pengguna, [])->assertStatus(422);
        $this->kirim($this->pengguna, ['lampiran' => UploadedFile::fake()->create('virus.php', 1)])->assertStatus(422);
        $this->kirim($this->pengguna, ['lampiran' => UploadedFile::fake()->create('bukti.pdf', 10, 'application/pdf')])
            ->assertCreated()->assertJsonPath('data.lampiran.kedaluwarsa', false);

        $path = Pesan::firstOrFail()->lampiran_path;
        Storage::disk('local')->assertExists($path);

        $this->travel(8)->days();
        $this->actingAs($this->pengguna, 'api')->getJson('/api/v1/helpdesk/saya')
            ->assertJsonPath('data.0.lampiran.kedaluwarsa', true)->assertJsonPath('data.0.lampiran.url', null);
        $this->artisan('helpdesk:bersihkan-lampiran')->assertSuccessful();

        Storage::disk('local')->assertMissing($path);
        $this->assertNotNull(Pesan::firstOrFail()->lampiran_dihapus_at);
    }
}
