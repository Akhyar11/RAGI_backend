<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sikeu_koreksi_alokasi_detail')) {
            return;
        }

        Schema::table('sikeu_koreksi_alokasi_detail', function (Blueprint $table) {
            if (Schema::hasColumn('sikeu_koreksi_alokasi_detail', 'to_tagihan_id')) {
                $table->unsignedBigInteger('to_tagihan_id')->nullable()->change();
            }
            if (! Schema::hasColumn('sikeu_koreksi_alokasi_detail', 'to_master_biaya_id')) {
                $table->unsignedBigInteger('to_master_biaya_id')->nullable()->after('to_detail_tagihan_id');
                $table->foreign('to_master_biaya_id')->references('id')->on('sikeu_master_biaya')->nullOnDelete();
                $table->index(['to_master_biaya_id']);
            }
            if (! Schema::hasColumn('sikeu_koreksi_alokasi_detail', 'to_nominal_tagihan')) {
                $table->decimal('to_nominal_tagihan', 15, 2)->nullable()->after('to_master_biaya_id');
            }
            if (! Schema::hasColumn('sikeu_koreksi_alokasi_detail', 'to_semester')) {
                $table->integer('to_semester')->nullable()->after('to_nominal_tagihan');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sikeu_koreksi_alokasi_detail')) {
            return;
        }

        Schema::table('sikeu_koreksi_alokasi_detail', function (Blueprint $table) {
            if (Schema::hasColumn('sikeu_koreksi_alokasi_detail', 'to_master_biaya_id')) {
                try {
                    $table->dropForeign(['to_master_biaya_id']);
                } catch (\Throwable $e) {
                }
                try {
                    $table->dropIndex(['to_master_biaya_id']);
                } catch (\Throwable $e) {
                }
                $table->dropColumn('to_master_biaya_id');
            }
            if (Schema::hasColumn('sikeu_koreksi_alokasi_detail', 'to_nominal_tagihan')) {
                $table->dropColumn('to_nominal_tagihan');
            }
            if (Schema::hasColumn('sikeu_koreksi_alokasi_detail', 'to_semester')) {
                $table->dropColumn('to_semester');
            }
            if (Schema::hasColumn('sikeu_koreksi_alokasi_detail', 'to_tagihan_id')) {
                $table->unsignedBigInteger('to_tagihan_id')->nullable(false)->change();
            }
        });
    }
};
