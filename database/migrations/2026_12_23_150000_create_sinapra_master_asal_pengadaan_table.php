<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sinapra_master_asal_pengadaan')) {
            Schema::create('sinapra_master_asal_pengadaan', function (Blueprint $table) {
                $table->id();
                $table->string('kode', 50)->unique();
                $table->string('nama', 150);
                $table->text('keterangan')->nullable();
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('urutan')->default(1);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (Schema::hasTable('sinapra_aset') && ! Schema::hasColumn('sinapra_aset', 'asal_pengadaan_id')) {
            Schema::table('sinapra_aset', function (Blueprint $table) {
                $table->foreignId('asal_pengadaan_id')
                    ->nullable()
                    ->after('tanggal_pengadaan')
                    ->constrained('sinapra_master_asal_pengadaan')
                    ->nullOnDelete();
                $table->index('asal_pengadaan_id', 'idx_sinapra_aset_asal_pengadaan');
            });
        }

        $now = now();

        // Seed data awal dari Master Referensi sumber_anggaran_pengadaan atau default baku
        $refs = Schema::hasTable('spmb_master_referensi')
            ? DB::table('spmb_master_referensi')
                ->where('tipe', 'sumber_anggaran_pengadaan')
                ->where('is_active', true)
                ->orderBy('urutan')
                ->orderBy('id')
                ->get()
            : collect();

        $defaults = $refs->isNotEmpty()
            ? $refs->map(fn ($r, $idx) => [
                'kode' => strtoupper((string) ($r->kode ?: 'AP-' . ($idx + 1))),
                'nama' => (string) $r->nama,
                'keterangan' => 'Sumber anggaran / asal pengadaan sarana & prasarana',
                'is_active' => true,
                'urutan' => (int) ($r->urutan ?: ($idx + 1)),
            ])->all()
            : [
                ['kode' => 'ANGGARAN_RUTIN', 'nama' => 'Anggaran Operasional Rutin Kampus', 'keterangan' => 'Belanja rutin operasional perguruan tinggi', 'is_active' => true, 'urutan' => 1],
                ['kode' => 'YAYASAN', 'nama' => 'Dana Investasi Sarpras Yayasan', 'keterangan' => 'Pendanaan pengadaan barang oleh yayasan', 'is_active' => true, 'urutan' => 2],
                ['kode' => 'APBN', 'nama' => 'Bantuan Pemerintah / APBN / BOPTN', 'keterangan' => 'Bantuan pengadaan dari pemerintah', 'is_active' => true, 'urutan' => 3],
                ['kode' => 'HIBAH', 'nama' => 'Hibah Kompetisi / Lembaga Mitra', 'keterangan' => 'Perolehan dari program hibah', 'is_active' => true, 'urutan' => 4],
                ['kode' => 'KERJASAMA_INDUSTRI', 'nama' => 'Bantuan Mitra Industri / CSR', 'keterangan' => 'Bantuan atau hibah dari mitra industri', 'is_active' => true, 'urutan' => 5],
                ['kode' => 'KAS_INTERNAL', 'nama' => 'Pendapatan Mandiri / Kas Internal', 'keterangan' => 'Pembelian mandiri dari kas internal kampus', 'is_active' => true, 'urutan' => 6],
            ];

        foreach ($defaults as $row) {
            DB::table('sinapra_master_asal_pengadaan')->updateOrInsert(
                ['kode' => $row['kode']],
                array_merge($row, ['created_at' => $now, 'updated_at' => $now])
            );
        }

        // Backfill asal_pengadaan_id pada aset existing yang memiliki teks asal_pengadaan
        if (Schema::hasTable('sinapra_aset') && Schema::hasColumn('sinapra_aset', 'asal_pengadaan')) {
            $masters = DB::table('sinapra_master_asal_pengadaan')->get();
            foreach ($masters as $m) {
                DB::table('sinapra_aset')
                    ->whereNull('asal_pengadaan_id')
                    ->whereRaw('LOWER(asal_pengadaan) = ? OR LOWER(asal_pengadaan) = ?', [
                        strtolower((string) $m->nama),
                        strtolower((string) $m->kode),
                    ])
                    ->update(['asal_pengadaan_id' => $m->id, 'asal_pengadaan' => $m->nama]);
            }
        }

        // Tambahkan permissions sinapra.asal_pengadaan.* terlebih dahulu agar menu dapat menautkan permission_id
        $readPermId = null;
        if (Schema::hasTable('core_permissions')) {
            $perms = [
                ['name' => 'Lihat Master Asal Pengadaan', 'slug' => 'sinapra.asal_pengadaan.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat master data asal pengadaan aset'],
                ['name' => 'Tambah Master Asal Pengadaan', 'slug' => 'sinapra.asal_pengadaan.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Menambah master data asal pengadaan aset'],
                ['name' => 'Ubah Master Asal Pengadaan', 'slug' => 'sinapra.asal_pengadaan.update', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Mengubah master data asal pengadaan aset'],
                ['name' => 'Hapus Master Asal Pengadaan', 'slug' => 'sinapra.asal_pengadaan.delete', 'module' => 'sinapra', 'action' => 'delete', 'description' => 'Menghapus master data asal pengadaan aset'],
            ];

            foreach ($perms as $p) {
                DB::table('core_permissions')->updateOrInsert(
                    ['slug' => $p['slug']],
                    array_merge($p, ['created_at' => $now])
                );
            }

            $readPermId = DB::table('core_permissions')
                ->where('slug', 'sinapra.asal_pengadaan.read')
                ->value('id');

            if (Schema::hasTable('core_role_permissions') && Schema::hasTable('core_roles')) {
                $permIds = DB::table('core_permissions')
                    ->whereIn('slug', array_column($perms, 'slug'))
                    ->pluck('id');
                $roleIds = DB::table('core_roles')
                    ->whereIn('slug', ['superadmin', 'admin', 'admin_sarpras', 'admin_laboratorium'])
                    ->pluck('id');
                foreach ($roleIds as $rid) {
                    foreach ($permIds as $pid) {
                        DB::table('core_role_permissions')->insertOrIgnore([
                            'role_id' => $rid,
                            'permission_id' => $pid,
                        ]);
                    }
                }
            }
        }

        // Tambahkan menu Master Asal Pengadaan di grup MASTER DATA SINAPRA
        if (Schema::hasTable('core_menus')) {
            $masterParent = DB::table('core_menus')
                ->where('module', 'sinapra')
                ->where('url', '#master_sinapra')
                ->first();

            if ($masterParent) {
                DB::table('core_menus')
                    ->where('parent_id', $masterParent->id)
                    ->where('url', '/sinapra/master/referensi')
                    ->update(['order_index' => 7, 'updated_at' => $now]);

                DB::table('core_menus')
                    ->where('parent_id', $masterParent->id)
                    ->where('url', '/sinapra/master/prodi-role')
                    ->update(['order_index' => 8, 'updated_at' => $now]);

                $menuData = [
                    'name' => 'Master Asal Pengadaan',
                    'icon' => 'FaHandHoldingUsd',
                    'parent_id' => $masterParent->id,
                    'order_index' => 6,
                    'is_active' => true,
                    'updated_at' => $now,
                    'created_at' => $now,
                ];
                if (Schema::hasColumn('core_menus', 'permission_id') && $readPermId) {
                    $menuData['permission_id'] = $readPermId;
                }

                DB::table('core_menus')->updateOrInsert(
                    ['url' => '/sinapra/master/asal-pengadaan', 'module' => 'sinapra'],
                    $menuData
                );

                $newMenu = DB::table('core_menus')
                    ->where('url', '/sinapra/master/asal-pengadaan')
                    ->where('module', 'sinapra')
                    ->first();

                if ($newMenu && Schema::hasTable('core_role_menus') && Schema::hasTable('core_roles')) {
                    $roleIds = DB::table('core_roles')
                        ->whereIn('slug', ['superadmin', 'admin', 'admin_sarpras', 'admin_laboratorium'])
                        ->pluck('id');
                    foreach ($roleIds as $rid) {
                        DB::table('core_role_menus')->insertOrIgnore([
                            'role_id' => $rid,
                            'menu_id' => $newMenu->id,
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sinapra_aset') && Schema::hasColumn('sinapra_aset', 'asal_pengadaan_id')) {
            Schema::table('sinapra_aset', function (Blueprint $table) {
                $table->dropForeign(['asal_pengadaan_id']);
                $table->dropIndex('idx_sinapra_aset_asal_pengadaan');
                $table->dropColumn('asal_pengadaan_id');
            });
        }

        if (Schema::hasTable('core_menus')) {
            $menuIds = DB::table('core_menus')
                ->where('url', '/sinapra/master/asal-pengadaan')
                ->where('module', 'sinapra')
                ->pluck('id');

            if ($menuIds->isNotEmpty() && Schema::hasTable('core_role_menus')) {
                DB::table('core_role_menus')->whereIn('menu_id', $menuIds)->delete();
            }

            DB::table('core_menus')->whereIn('id', $menuIds)->delete();
        }

        if (Schema::hasTable('core_permissions')) {
            $permIds = DB::table('core_permissions')
                ->where('slug', 'like', 'sinapra.asal_pengadaan.%')
                ->pluck('id');

            if ($permIds->isNotEmpty() && Schema::hasTable('core_role_permissions')) {
                DB::table('core_role_permissions')->whereIn('permission_id', $permIds)->delete();
            }

            DB::table('core_permissions')->whereIn('id', $permIds)->delete();
        }

        Schema::dropIfExists('sinapra_master_asal_pengadaan');
    }
};
