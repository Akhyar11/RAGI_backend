<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'core_users_phone_unique';

    /**
     * Nomor HP kosong dijadikan NULL, lalu diberi unique index. Jika masih ada nomor ganda pada data lama,
     * index tidak dibuat (migrasi tidak gagal); validasi aplikasi tetap menolak nomor ganda yang baru.
     */
    public function up(): void
    {
        DB::table('core_users')->where('phone', '')->update(['phone' => null]);

        $duplicates = DB::table('core_users')
            ->select('phone', DB::raw('count(*) as total'))
            ->whereNotNull('phone')
            ->groupBy('phone')
            ->having('total', '>', 1)
            ->pluck('total', 'phone');

        if ($duplicates->isNotEmpty()) {
            Log::warning('Unique index core_users.phone dilewati: masih ada nomor HP ganda. Rapikan dulu lalu buat index secara manual.', [
                'jumlah_nomor_ganda' => $duplicates->count(),
            ]);

            return;
        }

        Schema::table('core_users', function ($table) {
            $table->unique('phone', self::INDEX);
        });
    }

    public function down(): void
    {
        Schema::table('core_users', function ($table) {
            $table->dropUnique(self::INDEX);
        });
    }
};
