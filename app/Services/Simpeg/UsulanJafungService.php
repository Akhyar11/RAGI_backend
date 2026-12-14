<?php

namespace App\Services\Simpeg;

use App\Models\Simpeg\Pegawai;
use App\Models\Simpeg\RiwayatJabatan;
use App\Models\Simpeg\UsulanJafung;
use App\Services\Storage\FileStorageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UsulanJafungService
{
    public function __construct(
        protected FileStorageService $files
    ) {}

    /**
     * Simpan data penetapan JAD dan SK baru.
     */
    public function create(array $data): UsulanJafung
    {
        return DB::transaction(function () use ($data) {
            // Cegah duplikasi: dosen yang sama tidak boleh menginput JAD yang sama
            $exists = UsulanJafung::where('pegawai_id', $data['pegawai_id'])
                ->where('jafung_tujuan_id', $data['jafung_tujuan_id'])
                ->exists();
            if ($exists) {
                throw ValidationException::withMessages([
                    'jafung_tujuan_id' => 'Jabatan Akademik ini sudah pernah tercatat untuk dosen yang bersangkutan.',
                ]);
            }

            $file = $data['file_sk_hasil'] ?? null;
            if ($file instanceof UploadedFile) {
                $path = $this->files->store($file, 'simpeg/usulan_jafung', private: true);
                $data['file_sk_hasil'] = $path;
            }

            if (empty($data['jafung_asal_id']) && !empty($data['pegawai_id'])) {
                $pegawai = Pegawai::find($data['pegawai_id']);
                if ($pegawai && $pegawai->jabatan_fungsional_id) {
                    $data['jafung_asal_id'] = $pegawai->jabatan_fungsional_id;
                }
            }

            if (!isset($data['angka_kredit_usulan']) || $data['angka_kredit_usulan'] === null) {
                $jafung = \App\Models\Simpeg\JabatanFungsionalAkademik::find($data['jafung_tujuan_id']);
                $data['angka_kredit_usulan'] = $jafung?->angka_kredit_min ?? 0;
            }

            // Penetapan SK yang diunggah otomatis berstatus disetujui jika tidak ditentukan lain
            if (empty($data['status_usulan'])) {
                $data['status_usulan'] = 'disetujui';
            }

            $usulan = UsulanJafung::create($data);

            // Sinkronkan JAD ke RiwayatJabatan dan tentukan JAD aktif berdasarkan tanggal_mulai_berlaku terbaru
            if ($usulan->status_usulan === 'disetujui' && $usulan->jafung_tujuan_id && $usulan->pegawai_id) {
                $this->upsertRiwayatFromUsulan($usulan);
                $this->syncActiveJadForPegawai((int) $usulan->pegawai_id);
            }

            $usulan->load([
                'pegawai.unitKerja',
                'pegawai.dosen.programStudi',
                'jafungAsal',
                'jafungTujuan',
            ]);

            return $usulan;
        });
    }

    /**
     * Perbarui data penetapan JAD.
     */
    public function update(UsulanJafung $usulan, array $data): UsulanJafung
    {
        return DB::transaction(function () use ($usulan, $data) {
            $pegawaiId = $data['pegawai_id'] ?? $usulan->pegawai_id;
            $jafungTujuanId = $data['jafung_tujuan_id'] ?? $usulan->jafung_tujuan_id;

            // Validasi duplikasi saat update
            if ($jafungTujuanId != $usulan->jafung_tujuan_id || $pegawaiId != $usulan->pegawai_id) {
                $exists = UsulanJafung::where('pegawai_id', $pegawaiId)
                    ->where('jafung_tujuan_id', $jafungTujuanId)
                    ->where('id', '!=', $usulan->id)
                    ->exists();
                if ($exists) {
                    throw ValidationException::withMessages([
                        'jafung_tujuan_id' => 'Jabatan Akademik ini sudah pernah tercatat untuk dosen yang bersangkutan.',
                    ]);
                }
            }

            $file = $data['file_sk_hasil'] ?? null;
            if ($file instanceof UploadedFile) {
                if ($usulan->file_sk_hasil) {
                    $this->files->delete($usulan->file_sk_hasil);
                }
                $path = $this->files->store($file, 'simpeg/usulan_jafung', private: true);
                $data['file_sk_hasil'] = $path;
            }

            $oldPegawaiId = (int) $usulan->pegawai_id;
            $oldJafungTujuanId = $usulan->jafung_tujuan_id;
            $usulan->update($data);

            $effectiveStatus = $data['status_usulan'] ?? $usulan->status_usulan;
            if ($effectiveStatus === 'disetujui' && $usulan->jafung_tujuan_id && $usulan->pegawai_id) {
                if ($oldJafungTujuanId && ($oldJafungTujuanId != $usulan->jafung_tujuan_id || $oldPegawaiId != $usulan->pegawai_id)) {
                    RiwayatJabatan::where('pegawai_id', $oldPegawaiId)
                        ->where('jabatan_fungsional_id', $oldJafungTujuanId)
                        ->delete();
                }

                $this->upsertRiwayatFromUsulan($usulan);
            } elseif ($oldJafungTujuanId) {
                RiwayatJabatan::where('pegawai_id', $oldPegawaiId)
                    ->where('jabatan_fungsional_id', $oldJafungTujuanId)
                    ->delete();
            }

            if ($oldPegawaiId > 0 && $oldPegawaiId !== (int) $usulan->pegawai_id) {
                $this->syncActiveJadForPegawai($oldPegawaiId);
            }
            if ($usulan->pegawai_id) {
                $this->syncActiveJadForPegawai((int) $usulan->pegawai_id);
            }

            $usulan->load([
                'pegawai.unitKerja',
                'pegawai.dosen.programStudi',
                'jafungAsal',
                'jafungTujuan',
            ]);

            return $usulan;
        });
    }

    /**
     * Hapus data penetapan JAD beserta berkas pendukungnya.
     */
    public function delete(UsulanJafung $usulan): bool
    {
        return DB::transaction(function () use ($usulan) {
            if ($usulan->file_sk_hasil) {
                $this->files->delete($usulan->file_sk_hasil);
            }

            $pegawaiId = $usulan->pegawai_id;
            $jafungId = $usulan->jafung_tujuan_id;

            $deleted = (bool) $usulan->delete();

            // Hapus sinkronisasi riwayat jabatan terkait lalu hitung ulang JAD aktif berdasarkan TMT terbaru
            if ($pegawaiId && $jafungId) {
                RiwayatJabatan::where('pegawai_id', $pegawaiId)
                    ->where('jabatan_fungsional_id', $jafungId)
                    ->delete();

                $this->syncActiveJadForPegawai((int) $pegawaiId);
            }

            return $deleted;
        });
    }

    /**
     * Menyelaraskan JAD aktif pegawai berdasarkan SK JAD disetujui dengan tanggal_mulai_berlaku (TMT) paling baru.
     */
    public function syncActiveJadForPegawai(int $pegawaiId): ?UsulanJafung
    {
        $latestJad = UsulanJafung::query()
            ->where('simpeg_usulan_jafung.pegawai_id', $pegawaiId)
            ->where('simpeg_usulan_jafung.status_usulan', 'disetujui')
            ->leftJoin(
                'simpeg_jabatan_fungsional_akademik as jf',
                'jf.id',
                '=',
                'simpeg_usulan_jafung.jafung_tujuan_id'
            )
            ->select('simpeg_usulan_jafung.*')
            ->orderByRaw('CASE WHEN simpeg_usulan_jafung.tanggal_mulai_berlaku IS NULL THEN 1 ELSE 0 END ASC')
            ->orderByDesc('simpeg_usulan_jafung.tanggal_mulai_berlaku')
            ->orderByDesc('jf.urutan')
            ->orderByDesc('jf.angka_kredit_min')
            ->orderByDesc('simpeg_usulan_jafung.id')
            ->first();

        Pegawai::where('id', $pegawaiId)->update([
            'jabatan_fungsional_id' => $latestJad?->jafung_tujuan_id,
        ]);

        RiwayatJabatan::where('pegawai_id', $pegawaiId)
            ->whereNotNull('jabatan_fungsional_id')
            ->update(['is_active' => false]);

        if ($latestJad && $latestJad->jafung_tujuan_id) {
            RiwayatJabatan::where('pegawai_id', $pegawaiId)
                ->where('jabatan_fungsional_id', $latestJad->jafung_tujuan_id)
                ->update(['is_active' => true]);
        }

        return $latestJad;
    }

    private function upsertRiwayatFromUsulan(UsulanJafung $usulan): void
    {
        $tmt = $usulan->tanggal_mulai_berlaku
            ? $usulan->tanggal_mulai_berlaku->format('Y-m-d')
            : ($usulan->created_at ? $usulan->created_at->format('Y-m-d') : now()->toDateString());

        RiwayatJabatan::updateOrCreate(
            [
                'pegawai_id' => $usulan->pegawai_id,
                'jabatan_fungsional_id' => $usulan->jafung_tujuan_id,
            ],
            [
                'mulai_jabatan' => $tmt,
                'selesai_jabatan' => $usulan->tanggal_selesai_berlaku,
                'sk_nomor' => $usulan->nomor_sk,
                'sk_tanggal' => $tmt,
                'file_sk' => $usulan->file_sk_hasil,
            ]
        );
    }
}
