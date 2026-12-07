<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sikeu_payment_checkouts') && ! Schema::hasColumn('sikeu_payment_checkouts', 'tagihan_ids')) {
            Schema::table('sikeu_payment_checkouts', function (Blueprint $table): void {
                $table->json('tagihan_ids')->nullable()->after('tagihan_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sikeu_payment_checkouts') && Schema::hasColumn('sikeu_payment_checkouts', 'tagihan_ids')) {
            Schema::table('sikeu_payment_checkouts', function (Blueprint $table): void {
                $table->dropColumn('tagihan_ids');
            });
        }
    }
};
