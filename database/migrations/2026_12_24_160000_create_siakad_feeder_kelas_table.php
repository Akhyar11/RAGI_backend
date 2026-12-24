<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('siakad_feeder_kelas', function (Blueprint $table) {
            $table->id();
            // Kunci alami dari Distribusi Mengajar, supaya ID tetap bertahan bila distribusi dibuat ulang.
            $table->unsignedBigInteger('tahun_akademik_id');
            $table->unsignedBigInteger('mata_kuliah_id');
            $table->unsignedBigInteger('master_kelas_id');
            $table->string('id_feeder', 64)->nullable()->unique();
            $table->string('sidik_kelas', 40)->nullable();
            $table->string('sidik_dosen', 40)->nullable();
            // { dosen_id: id_aktivitas_mengajar }
            $table->json('dosen_feeder')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['tahun_akademik_id', 'mata_kuliah_id', 'master_kelas_id'], 'siakad_feeder_kelas_unik');
        });

        // ID yang sudah ditautkan lewat jadwal kelas dipindahkan.
        $lama = DB::table('siakad_jadwal_kelas as j')
            ->join('siakad_kelas_rombel as r', 'r.kelas_id', '=', 'j.id')
            ->whereNull('j.deleted_at')
            ->get(['j.tahun_akademik_id', 'j.mata_kuliah_id', 'r.master_kelas_id', 'r.id_feeder as id_rombel', 'j.id_feeder as id_jadwal', 'j.id as kelas_id']);
        $jumlahRombel = $lama->countBy('kelas_id');
        foreach ($lama as $row) {
            $id = $row->id_rombel ?: ($jumlahRombel[$row->kelas_id] === 1 ? $row->id_jadwal : null);
            if (! $id) {
                continue;
            }
            $mataKuliahId = $this->mataKuliahRombel($row);
            $tersimpan = $mataKuliahId !== null && DB::table('siakad_feeder_kelas')->insertOrIgnore([
                'tahun_akademik_id' => $row->tahun_akademik_id, 'mata_kuliah_id' => $mataKuliahId,
                'master_kelas_id' => $row->master_kelas_id, 'id_feeder' => $id, 'created_at' => now(), 'updated_at' => now(),
            ]) > 0;
            if (! $tersimpan) {
                // Dipulihkan lewat Tarik ID setelah distribusinya benar.
                Log::warning('ID kelas Feeder lama tidak dipindahkan', ['kelas_id' => $row->kelas_id, 'master_kelas_id' => $row->master_kelas_id, 'id_feeder' => $id]);
            }
        }
    }

    /** Kelas gabungan: rombel prodi lain memakai mata kuliah bernama sama pada distribusi prodinya; tidak ditebak. */
    private function mataKuliahRombel(object $row): ?int
    {
        $nama = fn ($id) => mb_strtolower(trim((string) DB::table('siakad_mata_kuliah')->where('id', $id)->value('nama')));
        $milikRombel = DB::table('siakad_distribusi_mengajar')
            ->where('tahun_akademik_id', $row->tahun_akademik_id)->where('is_active', true)->get(['mata_kuliah_id', 'kelas_ids'])
            ->filter(fn ($d) => in_array((int) $row->master_kelas_id, array_map('intval', json_decode($d->kelas_ids ?? '[]', true) ?: []), true))
            ->pluck('mata_kuliah_id');
        if ($milikRombel->contains($row->mata_kuliah_id)) {
            return (int) $row->mata_kuliah_id;
        }
        $cocok = $milikRombel->filter(fn ($id) => $nama($id) === $nama($row->mata_kuliah_id))->unique();

        return $cocok->count() === 1 ? (int) $cocok->first() : null;
    }

    public function down(): void
    {
        Schema::dropIfExists('siakad_feeder_kelas');
    }
};
