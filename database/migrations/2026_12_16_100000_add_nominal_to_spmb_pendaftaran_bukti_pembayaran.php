<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spmb_pendaftaran_bukti_pembayaran', function (Blueprint $table) {
            $table->decimal('nominal', 15, 2)->nullable()->after('original_name');
            $table->foreignId('pembayaran_id')->nullable()->after('diverifikasi_at')
                ->constrained('sikeu_pembayaran')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('spmb_pendaftaran_bukti_pembayaran', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pembayaran_id');
            $table->dropColumn('nominal');
        });
    }
};
