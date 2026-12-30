<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class SikeuAksesPembayaranPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_grants_tagihan_update_to_payment_finance_admin(): void
    {
        $role = Role::firstOrCreate(['slug' => 'admin_keuangan_pembayaran'], ['name' => 'Admin Keuangan Pembayaran']);
        $user = User::factory()->create();
        $user->roles()->attach($role->id);
        $this->assertFalse(Gate::forUser($user)->allows('sikeu.tagihan.update'));

        $migration = require database_path('migrations/2026_12_30_000001_add_sikeu_tagihan_update_permission.php');
        $migration->up();
        $migration->up(); // aman dijalankan ulang

        $this->assertTrue(Gate::forUser($user->fresh())->allows('sikeu.tagihan.update'));
        $this->assertSame(1, $role->permissions()->where('slug', 'sikeu.tagihan.update')->count());
    }
}
