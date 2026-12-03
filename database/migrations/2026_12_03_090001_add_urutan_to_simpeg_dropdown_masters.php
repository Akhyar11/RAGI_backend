<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daftar tabel master SIMPEG yang ditampilkan pada dropdown.
     *
     * @var array<int, string>
     */
    private array $tables = [
        'simpeg_master_jenis_sertifikasi',
        'simpeg_master_jenis_tes',
        'simpeg_master_jenis_pelatihan',
        'simpeg_master_peran_pelatihan',
        'simpeg_master_tingkat_kegiatan',
        'simpeg_master_jenis_cuti',
        'simpeg_jabatan',
        'simpeg_unit_kerja',
    ];

    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            if (! Schema::hasColumn($tableName, 'urutan')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->unsignedInteger('urutan')->default(0)->index();
                });

                // Inisialisasi urutan awal berdasarkan abjad nama yang sudah ada
                $rows = DB::table($tableName)
                    ->orderBy('nama')
                    ->orderBy('id')
                    ->pluck('id');

                $order = 1;
                foreach ($rows as $rowId) {
                    DB::table($tableName)
                        ->where('id', $rowId)
                        ->update(['urutan' => $order++]);
                }
            }
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->tables) as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'urutan')) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    $indexName = "{$tableName}_urutan_index";
                    $sm = Schema::getConnection()->getSchemaBuilder();
                    if ($sm->hasIndex($tableName, $indexName)) {
                        $table->dropIndex($indexName);
                    }
                    $table->dropColumn('urutan');
                });
            }
        }
    }
};
