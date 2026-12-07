<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sippm_admin_prodi')) {
            Schema::create('sippm_admin_prodi', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('core_users')->cascadeOnDelete();
                $table->foreignId('program_studi_id')->constrained('siakad_program_studi')->cascadeOnDelete();
                $table->string('jabatan', 100)->default('Admin SIPPM Prodi');
                $table->boolean('is_active')->default(true)->index();
                $table->foreignId('assigned_by')->nullable()->constrained('core_users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['user_id', 'program_studi_id']);
            });
        }

        // 1. Tambah role admin_sippm_prodi jika belum ada
        if (Schema::hasTable('core_roles')) {
            $existingRole = DB::table('core_roles')->where('slug', 'admin_sippm_prodi')->first();
            if (! $existingRole) {
                DB::table('core_roles')->insert([
                    'name' => 'Admin SIPPM Prodi',
                    'slug' => 'admin_sippm_prodi',
                    'description' => 'Admin SIPPM tingkat Program Studi yang bertugas mengevaluasi & memverifikasi proposal prodi binaannya.',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // 2. Grant permission SIPPM untuk admin_sippm_prodi, kaprodi, wakil_prodi
        if (Schema::hasTable('core_roles') && Schema::hasTable('core_permissions') && Schema::hasTable('core_role_permissions')) {
            $prodiReviewerSlugs = [
                'sippm.dashboard.read',
                'sippm.proposal.read',
                'sippm.proposal.create',
                'sippm.proposal.update',
                'sippm.proposal.delete',
                'sippm.proposal.submit',
                'sippm.proposal.finalize',
                'sippm.proposal.assign_reviewer',
                'sippm.reviewer.read',
                'sippm.reviewer.evaluate',
                'sippm.periode.read',
                'sippm.skema.read',
                'sippm.rubrik.read',
                'sippm.master.read',
                'sippm.luaran.read',
                'sippm.kontrak.read',
                'sippm.pengumuman.read',
            ];
            $permIds = DB::table('core_permissions')->whereIn('slug', $prodiReviewerSlugs)->pluck('id');
            $targetRoleIds = DB::table('core_roles')
                ->whereIn('slug', ['admin_sippm_prodi', 'kaprodi', 'wakil_prodi'])
                ->pluck('id');

            foreach ($targetRoleIds as $roleId) {
                foreach ($permIds as $permId) {
                    DB::table('core_role_permissions')->updateOrInsert([
                        'role_id' => $roleId,
                        'permission_id' => $permId,
                    ]);
                }
            }
        }

        // 3. Pindahkan menu "Evaluasi Reviewer" ke bawah "Daftar Proposal" di #proposal_sippm
        //    dan tambahkan menu "Admin SIPPM Prodi" di #master_sippm.
        if (! Schema::hasTable('core_menus')) {
            return;
        }

        $proposalParentId = DB::table('core_menus')
            ->where('url', '#proposal_sippm')
            ->where('module', 'sippm')
            ->value('id');

        if ($proposalParentId) {
            DB::table('core_menus')
                ->where('url', '/sippm/proposal')
                ->where('module', 'sippm')
                ->update(['parent_id' => $proposalParentId, 'order_index' => 1, 'updated_at' => now()]);

            DB::table('core_menus')
                ->where('url', '/sippm/reviewer')
                ->where('module', 'sippm')
                ->update(['parent_id' => $proposalParentId, 'order_index' => 2, 'updated_at' => now()]);

            DB::table('core_menus')
                ->where('url', '/sippm/kontrak')
                ->where('module', 'sippm')
                ->update(['parent_id' => $proposalParentId, 'order_index' => 3, 'updated_at' => now()]);

            DB::table('core_menus')
                ->where('url', '/sippm/pencairan')
                ->where('module', 'sippm')
                ->update(['parent_id' => $proposalParentId, 'order_index' => 4, 'updated_at' => now()]);

            DB::table('core_menus')
                ->where('url', '/sippm/pengumuman')
                ->where('module', 'sippm')
                ->update(['parent_id' => $proposalParentId, 'order_index' => 5, 'updated_at' => now()]);
        }

        $masterParentId = DB::table('core_menus')
            ->where('url', '#master_sippm')
            ->where('module', 'sippm')
            ->value('id');

        if ($masterParentId) {
            $masterPermId = Schema::hasTable('core_permissions')
                ? DB::table('core_permissions')->where('slug', 'sippm.master.read')->value('id')
                : null;

            $existingAdminProdiMenu = DB::table('core_menus')
                ->where('url', '/sippm/master/admin-prodi')
                ->where('module', 'sippm')
                ->value('id');

            $menuPayload = [
                'parent_id' => $masterParentId,
                'name' => 'Admin SIPPM Prodi',
                'icon' => 'FaUserCheck',
                'module' => 'sippm',
                'permission_id' => $masterPermId,
                'order_index' => 8,
                'is_active' => true,
                'updated_at' => now(),
            ];

            if ($existingAdminProdiMenu) {
                DB::table('core_menus')->where('id', $existingAdminProdiMenu)->update($menuPayload);
                $adminProdiMenuId = $existingAdminProdiMenu;
            } else {
                $adminProdiMenuId = DB::table('core_menus')->insertGetId($menuPayload + [
                    'url' => '/sippm/master/admin-prodi',
                    'created_at' => now(),
                ]);
            }

            if (Schema::hasTable('core_menu_role') && Schema::hasTable('core_roles')) {
                $globalAdminRoleIds = DB::table('core_roles')
                    ->whereIn('slug', ['superadmin', 'admin', 'admin_lppm'])
                    ->pluck('id');
                foreach ($globalAdminRoleIds as $rid) {
                    DB::table('core_menu_role')->updateOrInsert([
                        'menu_id' => $adminProdiMenuId,
                        'role_id' => $rid,
                    ]);
                }
            }
        }

        // 4. Pastikan role admin_sippm_prodi, kaprodi, wakil_prodi punya akses menu Dashboard, Proposal, Evaluasi Reviewer
        if (Schema::hasTable('core_menu_role') && Schema::hasTable('core_roles')) {
            $prodiRoleIds = DB::table('core_roles')
                ->whereIn('slug', ['admin_sippm_prodi', 'kaprodi', 'wakil_prodi'])
                ->pluck('id');
            $prodiMenuIds = DB::table('core_menus')
                ->where('module', 'sippm')
                ->whereIn('url', ['/sippm', '#proposal_sippm', '/sippm/proposal', '/sippm/reviewer'])
                ->pluck('id');

            foreach ($prodiRoleIds as $rid) {
                foreach ($prodiMenuIds as $mid) {
                    DB::table('core_menu_role')->updateOrInsert([
                        'menu_id' => $mid,
                        'role_id' => $rid,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('core_menus')) {
            $reviewerParentId = DB::table('core_menus')
                ->where('url', '#reviewer_sippm')
                ->where('module', 'sippm')
                ->value('id');

            if ($reviewerParentId) {
                DB::table('core_menus')
                    ->where('url', '/sippm/reviewer')
                    ->where('module', 'sippm')
                    ->update(['parent_id' => $reviewerParentId, 'order_index' => 1, 'updated_at' => now()]);
            }

            $adminProdiMenuId = DB::table('core_menus')
                ->where('url', '/sippm/master/admin-prodi')
                ->where('module', 'sippm')
                ->value('id');
            if ($adminProdiMenuId && Schema::hasTable('core_menu_role')) {
                DB::table('core_menu_role')->where('menu_id', $adminProdiMenuId)->delete();
                DB::table('core_menus')->where('id', $adminProdiMenuId)->delete();
            }
        }

        Schema::dropIfExists('sippm_admin_prodi');
    }
};
