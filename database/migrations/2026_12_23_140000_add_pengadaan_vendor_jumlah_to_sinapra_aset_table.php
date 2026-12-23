<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sinapra_aset')) {
            return;
        }

        Schema::table('sinapra_aset', function (Blueprint $table) {
            if (! Schema::hasColumn('sinapra_aset', 'tanggal_pengadaan')) {
                $table->date('tanggal_pengadaan')->nullable()->after('tanggal_perolehan');
            }
            if (! Schema::hasColumn('sinapra_aset', 'asal_pengadaan')) {
                $table->string('asal_pengadaan', 150)->nullable()->after('tanggal_pengadaan');
            }
            if (! Schema::hasColumn('sinapra_aset', 'vendor_id')) {
                $table->foreignId('vendor_id')
                    ->nullable()
                    ->after('asal_pengadaan')
                    ->constrained('sinapra_master_vendor')
                    ->nullOnDelete();
                $table->index('vendor_id', 'idx_sinapra_aset_vendor');
            }
            if (! Schema::hasColumn('sinapra_aset', 'jumlah')) {
                $table->unsignedInteger('jumlah')->default(1)->after('vendor_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sinapra_aset')) {
            return;
        }

        Schema::table('sinapra_aset', function (Blueprint $table) {
            if (Schema::hasColumn('sinapra_aset', 'jumlah')) {
                $table->dropColumn('jumlah');
            }
            if (Schema::hasColumn('sinapra_aset', 'vendor_id')) {
                $table->dropForeign(['vendor_id']);
                $table->dropIndex('idx_sinapra_aset_vendor');
                $table->dropColumn('vendor_id');
            }
            if (Schema::hasColumn('sinapra_aset', 'asal_pengadaan')) {
                $table->dropColumn('asal_pengadaan');
            }
            if (Schema::hasColumn('sinapra_aset', 'tanggal_pengadaan')) {
                $table->dropColumn('tanggal_pengadaan');
            }
        });
    }
};
