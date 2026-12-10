<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Biodata keluarga mahasiswa selengkap Neo Feeder (No. KK, KPS, data ayah/ibu/wali, kebutuhan khusus)
 * dan tabel master opsi referensinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('siakad_mahasiswa', function (Blueprint $table): void {
            if (!Schema::hasColumn('siakad_mahasiswa', 'nomor_kk')) {
                $table->string('nomor_kk', 30)->nullable()->after('nik');
            }
            if (!Schema::hasColumn('siakad_mahasiswa', 'handphone')) {
                $table->string('handphone', 30)->nullable()->after('telepon');
            }
            if (!Schema::hasColumn('siakad_mahasiswa', 'penerima_kps')) {
                $table->boolean('penerima_kps')->default(false)->after('handphone');
                $table->string('nomor_kps', 50)->nullable()->after('penerima_kps');
            }
            foreach (['ayah', 'ibu', 'wali'] as $anggota) {
                if (!Schema::hasColumn('siakad_mahasiswa', "tanggal_lahir_{$anggota}")) {
                    $table->date("tanggal_lahir_{$anggota}")->nullable();
                    $table->string("pendidikan_{$anggota}", 100)->nullable();
                    $table->string("pekerjaan_{$anggota}", 100)->nullable();
                    $table->string("penghasilan_{$anggota}", 100)->nullable();
                }
            }
            foreach (['mahasiswa', 'ayah', 'ibu'] as $pihak) {
                if (!Schema::hasColumn('siakad_mahasiswa', "kebutuhan_khusus_{$pihak}")) {
                    $table->unsignedInteger("kebutuhan_khusus_{$pihak}")->default(0);
                }
            }
        });

        if (!Schema::hasTable('siakad_ref_biodata')) {
            Schema::create('siakad_ref_biodata', function (Blueprint $table): void {
                $table->id();
                $table->string('tipe', 30);
                $table->string('kode', 30);
                $table->string('nama', 150);
                $table->unsignedInteger('nilai')->nullable();
                $table->unsignedSmallInteger('urutan')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['tipe', 'kode']);
                $table->index(['tipe', 'is_active', 'urutan']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('siakad_ref_biodata');
        Schema::table('siakad_mahasiswa', function (Blueprint $table): void {
            $columns = ['nomor_kk', 'handphone', 'penerima_kps', 'nomor_kps'];
            foreach (['ayah', 'ibu', 'wali'] as $anggota) {
                array_push($columns, "tanggal_lahir_{$anggota}", "pendidikan_{$anggota}", "pekerjaan_{$anggota}", "penghasilan_{$anggota}");
            }
            foreach (['mahasiswa', 'ayah', 'ibu'] as $pihak) {
                $columns[] = "kebutuhan_khusus_{$pihak}";
            }
            $table->dropColumn(array_values(array_filter($columns, fn ($c) => Schema::hasColumn('siakad_mahasiswa', $c))));
        });
    }
};
