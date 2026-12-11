<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sippm_periode_akademik')) {
            Schema::create('sippm_periode_akademik', function (Blueprint $table): void {
                $table->id();
                $table->string('tahun_akademik', 20);
                $table->string('semester', 20)->default('tahunan'); // tahunan | ganjil | genap
                $table->string('nama_periode', 150);
                $table->date('tanggal_mulai');
                $table->date('tanggal_selesai');
                $table->boolean('is_active')->default(true);
                $table->text('keterangan')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('core_users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('core_users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['tahun_akademik', 'is_active'], 'sippm_periode_ak_ta_active_idx');
                $table->index(['tanggal_mulai', 'tanggal_selesai'], 'sippm_periode_ak_dates_idx');
            });
        }

        if (Schema::hasTable('sippm_publikasi_ilmiah') && ! Schema::hasColumn('sippm_publikasi_ilmiah', 'tgl_terbit')) {
            Schema::table('sippm_publikasi_ilmiah', function (Blueprint $table): void {
                $table->date('tgl_terbit')->nullable()->after('volume_issue_tahun');
                $table->index('tgl_terbit', 'sippm_publikasi_tgl_terbit_idx');
            });
        }

        if (Schema::hasTable('core_menus')) {
            $parentId = DB::table('core_menus')
                ->where('module', 'sippm')
                ->where('url', '#master_sippm')
                ->value('id');

            if ($parentId) {
                $permId = Schema::hasTable('core_permissions')
                    ? DB::table('core_permissions')->where('slug', 'sippm.master.read')->value('id')
                    : null;

                $menu = DB::table('core_menus')
                    ->where('module', 'sippm')
                    ->where('url', '/sippm/master/periode-akademik')
                    ->first();

                if (! $menu) {
                    $maxOrder = (int) DB::table('core_menus')->where('parent_id', $parentId)->max('order_index');
                    $menuId = DB::table('core_menus')->insertGetId([
                        'parent_id' => $parentId,
                        'name' => 'Periode Akademik',
                        'url' => '/sippm/master/periode-akademik',
                        'icon' => 'FaCalendarAlt',
                        'module' => 'sippm',
                        'permission_id' => $permId,
                        'order_index' => $maxOrder + 1,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    $menuId = $menu->id;
                }

                if ($menuId && Schema::hasTable('core_menu_role') && Schema::hasTable('core_roles')) {
                    $roleIds = DB::table('core_roles')
                        ->whereIn('slug', ['admin_lppm', 'superadmin', 'admin'])
                        ->pluck('id');

                    foreach ($roleIds as $roleId) {
                        DB::table('core_menu_role')->updateOrInsert([
                            'menu_id' => $menuId,
                            'role_id' => $roleId,
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('core_menus')) {
            $menuIds = DB::table('core_menus')
                ->where('module', 'sippm')
                ->where('url', '/sippm/master/periode-akademik')
                ->pluck('id');

            if ($menuIds->isNotEmpty()) {
                if (Schema::hasTable('core_menu_role')) {
                    DB::table('core_menu_role')->whereIn('menu_id', $menuIds)->delete();
                }
                DB::table('core_menus')->whereIn('id', $menuIds)->delete();
            }
        }

        if (Schema::hasTable('sippm_publikasi_ilmiah') && Schema::hasColumn('sippm_publikasi_ilmiah', 'tgl_terbit')) {
            Schema::table('sippm_publikasi_ilmiah', function (Blueprint $table): void {
                $table->dropIndex('sippm_publikasi_tgl_terbit_idx');
                $table->dropColumn('tgl_terbit');
            });
        }

        Schema::dropIfExists('sippm_periode_akademik');
    }
};
