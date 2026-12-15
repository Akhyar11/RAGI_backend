<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sikeu_pencocokan_pembayaran', function (Blueprint $table) {
            $table->json('to_detail_tagihan_ids')->nullable()->after('to_detail_tagihan_id');
        });
    }

    public function down(): void
    {
        Schema::table('sikeu_pencocokan_pembayaran', function (Blueprint $table) {
            $table->dropColumn('to_detail_tagihan_ids');
        });
    }
};
