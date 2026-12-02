<?php

namespace App\Services\Simpeg;

use App\Models\Simpeg\JabatanFungsionalAkademik;
use App\Models\Simpeg\MasterGolonganPangkat;
use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\UsulanJafung;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JabatanFungsionalService
{
    public function create(array $data): JabatanFungsionalAkademik
    {
        return DB::transaction(function () use ($data) {
            if (empty($data['golongan_pangkat_id']) && ! empty($data['golongan'])) {
                $data['golongan_pangkat_id'] = MasterGolonganPangkat::where('kode', $data['golongan'])->value('id');
            }

            if (! isset($data['urutan']) || $data['urutan'] === null) {
                $data['urutan'] = ((int) JabatanFungsionalAkademik::max('urutan')) + 1;
            }

            return JabatanFungsionalAkademik::create($data);
        });
    }

    public function update(JabatanFungsionalAkademik $jafung, array $data): JabatanFungsionalAkademik
    {
        return DB::transaction(function () use ($jafung, $data) {
            if (empty($data['golongan_pangkat_id']) && ! empty($data['golongan'])) {
                $data['golongan_pangkat_id'] = MasterGolonganPangkat::where('kode', $data['golongan'])->value('id');
            }

            $jafung->update($data);

            return $jafung->fresh();
        });
    }

    public function delete(JabatanFungsionalAkademik $jafung): void
    {
        $usedInPegawai = Pegawai::where('jabatan_fungsional_id', $jafung->id)->exists();
        $usedInRiwayat = $jafung->riwayatJabatan()->exists();
        $usedInUsulan = UsulanJafung::where('jafung_asal_id', $jafung->id)
            ->orWhere('jafung_tujuan_id', $jafung->id)
            ->exists();

        if ($usedInPegawai || $usedInRiwayat || $usedInUsulan) {
            throw ValidationException::withMessages([
                'jabatan_fungsional' => "Jabatan Akademik '{$jafung->nama}' tidak dapat dihapus karena masih digunakan oleh data pegawai, riwayat jabatan, atau SK penetapan JAD.",
            ]);
        }

        DB::transaction(function () use ($jafung) {
            $jafung->delete();
        });
    }
}
