<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sippm_iku5_bundles')) {
            Schema::create('sippm_iku5_bundles', function (Blueprint $table) {
                $table->id();
                $table->string('tahun_akademik', 15)->unique();
                $table->string('nama_bundle', 150);
                $table->text('keterangan')->nullable();
                $table->string('status', 20)->default('draft')->index();
                $table->timestamp('published_at')->nullable();
                $table->foreignId('published_by')->nullable()->constrained('core_users')->onDelete('set null');
                $table->foreignId('created_by')->nullable()->constrained('core_users')->onDelete('set null');
                $table->foreignId('updated_by')->nullable()->constrained('core_users')->onDelete('set null');
                $table->timestamps();
            });
        }

        Schema::table('sippm_standar_iku5_prodi', function (Blueprint $table) {
            if (! Schema::hasColumn('sippm_standar_iku5_prodi', 'bundle_id')) {
                $table->foreignId('bundle_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('sippm_iku5_bundles')
                    ->onDelete('cascade');
            }
            if (! Schema::hasColumn('sippm_standar_iku5_prodi', 'is_configured')) {
                $table->boolean('is_configured')->default(false)->after('min_capaian_iku');
            }

            $table->unique(['bundle_id', 'program_studi_id'], 'sippm_iku5_bundle_prodi_unique');
        });

        // Migrasi data eksisting tanpa bundle_id ke bundle published agar tetap sinkron
        $orphanYears = DB::table('sippm_standar_iku5_prodi')
            ->whereNull('bundle_id')
            ->distinct()
            ->pluck('tahun_akademik');

        foreach ($orphanYears as $tahun) {
            $bundleId = DB::table('sippm_iku5_bundles')
                ->where('tahun_akademik', $tahun)
                ->value('id');

            if (! $bundleId) {
                $bundleId = DB::table('sippm_iku5_bundles')->insertGetId([
                    'tahun_akademik' => $tahun,
                    'nama_bundle' => "Target IKU 5 TA {$tahun}",
                    'status' => 'published',
                    'published_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('sippm_standar_iku5_prodi')
                ->whereNull('bundle_id')
                ->where('tahun_akademik', $tahun)
                ->update([
                    'bundle_id' => $bundleId,
                    'is_configured' => true,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        Schema::table('sippm_standar_iku5_prodi', function (Blueprint $table) use ($driver) {
            $table->dropUnique('sippm_iku5_bundle_prodi_unique');
            if (Schema::hasColumn('sippm_standar_iku5_prodi', 'is_configured')) {
                $table->dropColumn('is_configured');
            }
            if (Schema::hasColumn('sippm_standar_iku5_prodi', 'bundle_id')) {
                if ($driver !== 'sqlite') {
                    $table->dropForeign(['bundle_id']);
                }
                $table->dropColumn('bundle_id');
            }
        });

        Schema::dropIfExists('sippm_iku5_bundles');
    }
};
