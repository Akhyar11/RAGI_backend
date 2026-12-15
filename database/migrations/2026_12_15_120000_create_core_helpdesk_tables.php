<?php

use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SystemSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_helpdesk_percakapan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('core_users')->cascadeOnDelete();
            $table->timestamp('pesan_terakhir_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('core_helpdesk_pesan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('percakapan_id')->constrained('core_helpdesk_percakapan')->cascadeOnDelete();
            $table->foreignId('pengirim_id')->nullable()->constrained('core_users')->nullOnDelete();
            $table->boolean('is_balasan')->default(false);
            $table->text('isi')->nullable();
            $table->string('lampiran_path')->nullable();
            $table->string('lampiran_nama')->nullable();
            $table->string('lampiran_mime', 150)->nullable();
            $table->unsignedBigInteger('lampiran_ukuran')->nullable();
            $table->timestamp('lampiran_dihapus_at')->nullable();
            $table->timestamp('dibaca_at')->nullable();
            $table->timestamps();

            $table->index(['percakapan_id', 'is_balasan', 'dibaca_at']);
        });

        // Izin, label balasan, dan menu portal. Role selain superadmin ditentukan lewat halaman IAM.
        $izin = [];
        foreach ([
            ['iam.helpdesk.read', 'Lihat Pusat Pengaduan', 'read', 'Melihat seluruh percakapan pengaduan pengguna'],
            ['iam.helpdesk.manage', 'Balas Pengaduan', 'update', 'Membalas percakapan pengaduan sebagai Unit TI'],
        ] as [$slug, $nama, $aksi, $deskripsi]) {
            $izin[$slug] = Permission::firstOrCreate(['slug' => $slug], ['name' => $nama, 'module' => 'iam', 'action' => $aksi, 'description' => $deskripsi]);
        }

        SystemSetting::firstOrCreate(['key' => 'helpdesk_label_balasan'], ['value' => 'Unit TI', 'description' => 'Nama pengirim yang tampil pada balasan chat pengaduan']);

        $induk = Menu::firstOrCreate(['url' => '#layanan_bantuan'], ['name' => 'LAYANAN BANTUAN', 'icon' => 'FaBell', 'module' => 'sso', 'order_index' => 7, 'is_active' => true]);
        $menu = Menu::firstOrCreate(['url' => '/admin/helpdesk'], ['parent_id' => $induk->id, 'name' => 'Pusat Pengaduan', 'icon' => 'FaBell', 'module' => 'sso', 'permission_id' => $izin['iam.helpdesk.read']->id, 'order_index' => 1, 'is_active' => true]);

        foreach (Role::whereIn('slug', ['superadmin', 'super_admin', 'super-admin'])->get() as $role) {
            $role->permissions()->syncWithoutDetaching(array_map(fn ($p) => $p->id, array_values($izin)));
            $induk->roles()->syncWithoutDetaching([$role->id]);
            $menu->roles()->syncWithoutDetaching([$role->id]);
        }
    }

    public function down(): void
    {
        Menu::whereIn('url', ['/admin/helpdesk', '#layanan_bantuan'])->delete();
        Permission::whereIn('slug', ['iam.helpdesk.read', 'iam.helpdesk.manage'])->delete();
        Schema::dropIfExists('core_helpdesk_pesan');
        Schema::dropIfExists('core_helpdesk_percakapan');
    }
};
