<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sikeu_pembayaran')) {
            return;
        }

        Schema::table('sikeu_pembayaran', function (Blueprint $table) {
            if (! Schema::hasColumn('sikeu_pembayaran', 'alasan_batal')) {
                $table->text('alasan_batal')->nullable()->after('catatan');
            }
            if (! Schema::hasColumn('sikeu_pembayaran', 'dibatalkan_oleh')) {
                $table->unsignedBigInteger('dibatalkan_oleh')->nullable()->after('alasan_batal');
                $table->index('dibatalkan_oleh');
                if (Schema::hasTable('core_users')) {
                    $table->foreign('dibatalkan_oleh')->references('id')->on('core_users')->nullOnDelete();
                }
            }
            if (! Schema::hasColumn('sikeu_pembayaran', 'dibatalkan_pada')) {
                $table->timestamp('dibatalkan_pada')->nullable()->after('dibatalkan_oleh');
            }
            if (! Schema::hasColumn('sikeu_pembayaran', 'auditor_status')) {
                $table->string('auditor_status', 30)->nullable()->after('dibatalkan_pada');
                $table->index('auditor_status');
            }
            if (! Schema::hasColumn('sikeu_pembayaran', 'auditor_confirmed_by')) {
                $table->unsignedBigInteger('auditor_confirmed_by')->nullable()->after('auditor_status');
                $table->index('auditor_confirmed_by');
                if (Schema::hasTable('core_users')) {
                    $table->foreign('auditor_confirmed_by')->references('id')->on('core_users')->nullOnDelete();
                }
            }
            if (! Schema::hasColumn('sikeu_pembayaran', 'auditor_confirmed_at')) {
                $table->timestamp('auditor_confirmed_at')->nullable()->after('auditor_confirmed_by');
            }
            if (! Schema::hasColumn('sikeu_pembayaran', 'auditor_catatan')) {
                $table->text('auditor_catatan')->nullable()->after('auditor_confirmed_at');
            }
            if (! Schema::hasColumn('sikeu_pembayaran', 'bukti_uploaded_by')) {
                $table->unsignedBigInteger('bukti_uploaded_by')->nullable()->after('bukti_bayar_path');
                if (Schema::hasTable('core_users')) {
                    $table->foreign('bukti_uploaded_by')->references('id')->on('core_users')->nullOnDelete();
                }
            }
            if (! Schema::hasColumn('sikeu_pembayaran', 'bukti_uploaded_at')) {
                $table->timestamp('bukti_uploaded_at')->nullable()->after('bukti_uploaded_by');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sikeu_pembayaran')) {
            return;
        }

        Schema::table('sikeu_pembayaran', function (Blueprint $table) {
            foreach (['dibatalkan_oleh', 'auditor_confirmed_by', 'bukti_uploaded_by'] as $fkCol) {
                if (Schema::hasColumn('sikeu_pembayaran', $fkCol)) {
                    try {
                        $table->dropForeign([$fkCol]);
                    } catch (\Throwable) {
                        // Foreign key may not exist on legacy schema variants
                    }
                }
            }

            foreach ([
                'dibatalkan_oleh',
                'auditor_status',
                'auditor_confirmed_by',
            ] as $indexedCol) {
                if (Schema::hasColumn('sikeu_pembayaran', $indexedCol)) {
                    try {
                        $table->dropIndex([$indexedCol]);
                    } catch (\Throwable) {
                        // Index may not exist on legacy schema variants
                    }
                }
            }

            foreach ([
                'alasan_batal',
                'dibatalkan_oleh',
                'dibatalkan_pada',
                'auditor_status',
                'auditor_confirmed_by',
                'auditor_confirmed_at',
                'auditor_catatan',
                'bukti_uploaded_by',
                'bukti_uploaded_at',
            ] as $col) {
                if (Schema::hasColumn('sikeu_pembayaran', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
