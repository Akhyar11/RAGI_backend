<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('core_menus') && ! Schema::hasColumn('core_menus', 'section')) {
            Schema::table('core_menus', function (Blueprint $table) {
                // Judul kelompok sidebar (tidak bisa diklik) di atas grup menu tingkat atas.
                $table->string('section', 50)->nullable()->after('module');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('core_menus', 'section')) {
            Schema::table('core_menus', fn (Blueprint $table) => $table->dropColumn('section'));
        }
    }
};
