<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sikeu_tagihan_mahasiswa', function (Blueprint $table) {
            $table->decimal('h2h_base_amount', 15, 2)->nullable()->after('h2h_custid');
            $table->decimal('h2h_admin_fee', 15, 2)->nullable()->after('h2h_base_amount');
        });
    }

    public function down(): void
    {
        Schema::table('sikeu_tagihan_mahasiswa', function (Blueprint $table) {
            $table->dropColumn(['h2h_base_amount', 'h2h_admin_fee']);
        });
    }
};
