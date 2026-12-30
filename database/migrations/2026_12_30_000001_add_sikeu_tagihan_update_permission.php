<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SLUG = 'sikeu.tagihan.update';

    public function up(): void
    {
        // Dipakai endpoint akses pembayaran, tetapi belum pernah didaftarkan.
        if (! DB::table('core_permissions')->where('slug', self::SLUG)->exists()) {
            DB::table('core_permissions')->insert([
                'name' => 'Ubah Akses Pembayaran Mahasiswa',
                'slug' => self::SLUG,
                'module' => 'sikeu',
                'action' => 'update',
                'description' => 'Melihat dan mengubah akses pembayaran tagihan mahasiswa, serta mencari mahasiswa untuk koreksi pencocokan',
                'created_at' => now(),
            ]);
        }

        $permissionId = DB::table('core_permissions')->where('slug', self::SLUG)->value('id');
        $roleId = DB::table('core_roles')->where('slug', 'admin_keuangan_pembayaran')->value('id');

        if ($roleId && ! DB::table('core_role_permissions')->where(['role_id' => $roleId, 'permission_id' => $permissionId])->exists()) {
            DB::table('core_role_permissions')->insert([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $permissionId = DB::table('core_permissions')->where('slug', self::SLUG)->value('id');
        DB::table('core_role_permissions')->where('permission_id', $permissionId)->delete();
        DB::table('core_permissions')->where('id', $permissionId)->delete();
    }
};
