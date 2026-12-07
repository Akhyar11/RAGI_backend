<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambahkan kolom sister_id_sdm (UUID SDM SISTER Kemdiktisaintek) pada simpeg_pegawai.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('simpeg_pegawai', 'sister_id_sdm')) {
            Schema::table('simpeg_pegawai', function (Blueprint $table) {
                $after = Schema::hasColumn('simpeg_pegawai', 'orcid_id') ? 'orcid_id' : 'nuptk';
                $table->string('sister_id_sdm', 64)->nullable()->unique()->after($after);
            });
        }
    }

    /**
     * Rollback penambahan kolom sister_id_sdm.
     */
    public function down(): void
    {
        if (Schema::hasColumn('simpeg_pegawai', 'sister_id_sdm')) {
            Schema::table('simpeg_pegawai', function (Blueprint $table) {
                $table->dropUnique(['sister_id_sdm']);
                $table->dropColumn('sister_id_sdm');
            });
        }
    }
};
