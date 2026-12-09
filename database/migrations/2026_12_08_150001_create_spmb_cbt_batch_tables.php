<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spmb_cbt_batch', function (Blueprint $table) {
            $table->id();
            $table->string('judul', 255);
            $table->text('deskripsi')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('dibuat_oleh')->nullable()->constrained('core_users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('spmb_cbt_soal', function (Blueprint $table) {
            $table->foreignId('batch_id')->nullable()->after('id')->constrained('spmb_cbt_batch')->nullOnDelete();
            $table->integer('urutan')->default(0)->after('batch_id');
        });

        Schema::create('spmb_cbt_ujian_batch', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cbt_ujian_id')->constrained('spmb_cbt_ujian')->cascadeOnDelete();
            $table->foreignId('cbt_batch_id')->constrained('spmb_cbt_batch')->cascadeOnDelete();
            $table->integer('urutan')->default(0);
            $table->unique(['cbt_ujian_id', 'cbt_batch_id'], 'uq_cbt_ujian_batch');
        });

        // Soal yang sudah ada sebelum konsep batch dikumpulkan ke satu batch.
        if (DB::table('spmb_cbt_soal')->whereNull('deleted_at')->exists()) {
            $batchId = DB::table('spmb_cbt_batch')->insertGetId([
                'judul' => 'Soal Lama',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('spmb_cbt_soal')->whereNull('deleted_at')->update(['batch_id' => $batchId]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('spmb_cbt_ujian_batch');
        Schema::table('spmb_cbt_soal', function (Blueprint $table) {
            $table->dropConstrainedForeignId('batch_id');
            $table->dropColumn('urutan');
        });
        Schema::dropIfExists('spmb_cbt_batch');
    }
};
