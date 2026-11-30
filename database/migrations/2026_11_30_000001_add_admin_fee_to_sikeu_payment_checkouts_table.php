<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sikeu_payment_checkouts') && ! Schema::hasColumn('sikeu_payment_checkouts', 'admin_fee')) {
            Schema::table('sikeu_payment_checkouts', function (Blueprint $table): void {
                $table->decimal('admin_fee', 15, 2)->default(0)->after('amount');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sikeu_payment_checkouts') && Schema::hasColumn('sikeu_payment_checkouts', 'admin_fee')) {
            Schema::table('sikeu_payment_checkouts', function (Blueprint $table): void {
                $table->dropColumn('admin_fee');
            });
        }
    }
};
