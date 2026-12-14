<?php

use App\Services\Simpeg\UsulanJafungService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('simpeg_usulan_jafung') || ! Schema::hasTable('simpeg_pegawai')) {
            return;
        }

        $pegawaiIds = DB::table('simpeg_usulan_jafung')
            ->whereNotNull('pegawai_id')
            ->distinct()
            ->pluck('pegawai_id');

        if ($pegawaiIds->isEmpty()) {
            return;
        }

        $service = app(UsulanJafungService::class);
        foreach ($pegawaiIds as $pegawaiId) {
            $service->syncActiveJadForPegawai((int) $pegawaiId);
        }
    }

    public function down(): void
    {
        // Sinkronisasi data tidak mengubah skema tabel.
    }
};
