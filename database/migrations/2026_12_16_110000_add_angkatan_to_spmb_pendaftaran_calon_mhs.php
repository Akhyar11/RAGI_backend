<?php

use App\Models\Siakad\TahunAkademik;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('spmb_pendaftaran_calon_mhs', function (Blueprint $table) {
            $table->unsignedSmallInteger('angkatan')->nullable()->index();
        });

        // Pendaftar yang belum dikonversi ikut tahun akademik yang aktif saat migrasi.
        DB::table('spmb_pendaftaran_calon_mhs')->where('status', '!=', 'mahasiswa_baru')
            ->update(['angkatan' => TahunAkademik::angkatanPmb()]);

        // Yang sudah dikonversi: ikuti angkatan mahasiswanya (lewat NIM), atau tahun daftarnya.
        DB::table('spmb_pendaftaran_calon_mhs')->whereNull('angkatan')
            ->select('id', 'nim', 'created_at')
            ->chunkById(500, function ($rows) {
                $angkatan = DB::table('siakad_mahasiswa')->whereIn('nim', $rows->pluck('nim')->filter())->pluck('angkatan', 'nim');
                foreach ($rows as $row) {
                    DB::table('spmb_pendaftaran_calon_mhs')->where('id', $row->id)->update([
                        'angkatan' => $angkatan[$row->nim] ?? ($row->created_at ? (int) substr($row->created_at, 0, 4) : null),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('spmb_pendaftaran_calon_mhs', function (Blueprint $table) {
            $table->dropColumn('angkatan');
        });
    }
};
