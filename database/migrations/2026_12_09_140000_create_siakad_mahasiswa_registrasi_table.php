<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satu mahasiswa (orang) dapat memiliki banyak registrasi Neo Feeder (mutasi, alih bentuk, pindah prodi).
 * Tabel ini menyimpan seluruh id_registrasi_mahasiswa; siakad_mahasiswa.id_feeder_riwayat tetap menunjuk registrasi utama.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('siakad_mahasiswa_registrasi')) {
            Schema::create('siakad_mahasiswa_registrasi', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('mahasiswa_id')->constrained('siakad_mahasiswa')->cascadeOnDelete();
                $table->string('id_registrasi_feeder', 100)->unique();
                $table->string('nim', 50)->nullable();
                $table->string('id_prodi_feeder', 100)->nullable();
                $table->foreignId('program_studi_id')->nullable()->constrained('siakad_program_studi')->nullOnDelete();
                $table->string('id_periode_masuk', 10)->nullable();
                $table->string('status_feeder', 10)->nullable();
                $table->boolean('is_utama')->default(false);
                $table->timestamps();

                $table->index(['mahasiswa_id', 'is_utama']);
            });
        }

        // Isi dari registrasi tunggal yang sudah tersimpan; id_feeder_riwayat sebelumnya tidak unik, jadi ambil satu baris per nilai.
        $now = now();
        DB::table('siakad_mahasiswa')
            ->whereNotNull('id_feeder_riwayat')->where('id_feeder_riwayat', '!=', '')
            ->orderBy('id')
            ->select(['id', 'nim', 'program_studi_id', 'id_feeder_riwayat'])
            ->chunkById(500, function ($students) use ($now): void {
                $rows = [];
                foreach ($students as $student) {
                    $rows[$student->id_feeder_riwayat] ??= [
                        'mahasiswa_id' => $student->id,
                        'id_registrasi_feeder' => $student->id_feeder_riwayat,
                        'nim' => $student->nim,
                        'program_studi_id' => $student->program_studi_id,
                        'is_utama' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                DB::table('siakad_mahasiswa_registrasi')->insertOrIgnore(array_values($rows));
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('siakad_mahasiswa_registrasi');
    }
};
