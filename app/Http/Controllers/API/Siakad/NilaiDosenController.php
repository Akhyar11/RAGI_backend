<?php

namespace App\Http\Controllers\API\Siakad;

use App\Http\Controllers\Controller;
use App\Models\Siakad\DistribusiMengajar;
use App\Models\Siakad\Dosen;
use App\Models\Siakad\MasterKelas;
use App\Services\AuditLogService;
use App\Services\Siakad\NilaiDosenExcel;
use App\Services\Siakad\NilaiDosenService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class NilaiDosenController extends Controller
{
    public function __construct(
        private NilaiDosenService $service,
        private NilaiDosenExcel $excel,
    ) {}

    public function kelas(Request $request, $distribusiId)
    {
        [$distribusi, $boleh] = $this->akses($request, (int) $distribusiId);

        $data = MasterKelas::whereIn('id', $boleh)->orderBy('nama_kelas')->get(['id', 'nama_kelas'])
            ->map(fn ($k) => [
                'id' => $k->id,
                'nama_kelas' => $k->nama_kelas,
                'jumlah_peserta' => $this->service->peserta($distribusi, $k->id)->count(),
            ])->values();

        return response()->json(['status' => 'success', 'message' => 'Daftar kelas berhasil diambil.', 'data' => $data]);
    }

    public function show(Request $request, $distribusiId, $kelasId)
    {
        [$distribusi, $kelas] = $this->kelasDiampu($request, (int) $distribusiId, (int) $kelasId);
        $komponen = $this->service->komponen($distribusi, $kelas->id);
        $peserta = $this->service->peserta($distribusi, $kelas->id);
        $nilai = $this->service->nilaiTersimpan($komponen, $peserta);
        $mk = $distribusi->mataKuliah;

        return response()->json(['status' => 'success', 'message' => 'Data nilai berhasil diambil.', 'data' => [
            'mata_kuliah' => [
                'kode_mk' => $mk?->kode_mk,
                'nama' => $mk?->nama,
                'kategori' => $mk?->kategori,
                'kelas' => $kelas->nama_kelas,
                'sks' => (int) $mk?->total_sks,
                'sks_teori' => (int) $mk?->sks_teori,
                'sks_praktik' => (int) $mk?->sks_praktik,
                'semester' => $distribusi->semester,
                'tahun_akademik' => $distribusi->tahunAkademik?->nama,
            ],
            'ada_rps' => (bool) $this->service->rps($distribusi),
            'total_bobot' => $this->service->totalBobot($komponen),
            'bobot_lengkap' => $this->service->bobotLengkap($komponen),
            'komponen' => $komponen->map(fn ($k) => [
                'id' => $k->id,
                'cpmk_id' => (int) $k->cpmk_id,
                'kode_cpmk' => $k->cpmk?->kode_cpmk ?? '-',
                'kode_cpl' => $k->cpmk?->cpl?->kode_cpl ?? '-',
                'nama_komponen' => $k->nama_komponen,
                'uraian' => $k->uraian_penilaian,
                'bobot' => (float) $k->bobot,
                'minggu_ke' => $k->urutan,
            ])->values(),
            'peserta' => $peserta->map(function ($kd) use ($komponen, $nilai) {
                $skor = $nilai[$kd->id] ?? [];

                return [
                    'krs_detail_id' => $kd->id,
                    'nim' => $kd->krs->mahasiswa->nim,
                    'nama' => $kd->krs->mahasiswa->nama_lengkap,
                    'skor' => (object) $skor,
                    'rekap' => (object) $this->service->rekap($komponen, $skor)['cpmk'],
                    'nilai_angka' => $kd->nilai ? (float) $kd->nilai->nilai_akhir : null,
                    'nilai_huruf' => $kd->nilai?->nilai_huruf,
                    'is_final' => (bool) $kd->nilai?->is_final,
                ];
            })->values(),
        ]]);
    }

    public function update(Request $request, $distribusiId, $kelasId)
    {
        $data = $request->validate([
            'is_final' => 'nullable|boolean',
            'grades' => 'present|array',
            'grades.*.krs_detail_id' => 'required|integer',
            'grades.*.scores' => 'present|array',
            'grades.*.scores.*' => 'nullable|numeric|min:0|max:100',
        ]);
        [$distribusi, $kelas] = $this->kelasDiampu($request, (int) $distribusiId, (int) $kelasId);
        $this->pastikanBisaDiisi($request, $distribusi, $kelas->id);

        $masukan = [];
        foreach ($data['grades'] as $g) {
            $masukan[(int) $g['krs_detail_id']] = array_map(
                fn ($v) => $v === null || $v === '' ? null : (float) $v,
                $g['scores']
            );
        }
        $final = (bool) ($data['is_final'] ?? false);
        $lama = $this->nilaiSekarang($distribusi, $kelas->id);
        $hasil = $this->service->simpan($distribusi, $kelas->id, $masukan, $final, $request->user()->id);
        $this->catat($request, $final ? 'PUBLISH_GRADES' : 'SAVE_GRADES', $distribusi, $kelas, $hasil, $lama);

        return response()->json([
            'status' => 'success',
            'message' => $final ? "Nilai {$hasil['disimpan']} mahasiswa dipublikasikan (final)." : "Nilai {$hasil['disimpan']} mahasiswa disimpan.",
            'data' => $hasil,
        ]);
    }

    public function destroy(Request $request, $distribusiId, $kelasId)
    {
        [$distribusi, $kelas] = $this->kelasDiampu($request, (int) $distribusiId, (int) $kelasId);
        $this->pastikanPeriodeBuka($request, $distribusi);
        $lama = $this->nilaiSekarang($distribusi, $kelas->id);
        $jumlah = $this->service->kosongkan($distribusi, $kelas->id);
        $this->catat($request, 'CLEAR_GRADES', $distribusi, $kelas, ['mahasiswa' => $jumlah], $lama);

        return response()->json(['status' => 'success', 'message' => "Nilai {$jumlah} mahasiswa dikosongkan.", 'data' => null]);
    }

    public function template(Request $request, $distribusiId, $kelasId)
    {
        [$distribusi, $kelas] = $this->kelasDiampu($request, (int) $distribusiId, (int) $kelasId);
        $this->pastikanBobot($distribusi, $kelas->id);

        return $this->excel->template($distribusi, $kelas);
    }

    public function upload(Request $request, $distribusiId, $kelasId)
    {
        $request->validate(['file' => 'required|file|mimes:xlsx|max:5120']);
        [$distribusi, $kelas] = $this->kelasDiampu($request, (int) $distribusiId, (int) $kelasId);
        $this->pastikanBisaDiisi($request, $distribusi, $kelas->id);

        $baca = $this->excel->baca($request->file('file')->getRealPath(), $distribusi, $kelas);
        if ($baca['galat']) {
            return response()->json([
                'status' => 'error',
                'message' => implode(' ', array_slice($baca['galat'], 0, 5)),
                'errors' => ['file' => $baca['galat']],
            ], 422);
        }
        $lama = $this->nilaiSekarang($distribusi, $kelas->id);
        $hasil = $this->service->simpan($distribusi, $kelas->id, $baca['nilai'], false, $request->user()->id);
        $this->catat($request, 'UPLOAD_GRADES', $distribusi, $kelas, $hasil, $lama);

        $pesan = "Nilai telah diupload untuk {$hasil['disimpan']} mahasiswa.";
        if ($hasil['terkunci']) {
            $pesan .= " {$hasil['terkunci']} mahasiswa sudah final dan tidak diubah.";
        }

        return response()->json(['status' => 'success', 'message' => $pesan, 'data' => $hasil]);
    }

    public function export(Request $request, $distribusiId, $kelasId)
    {
        [$distribusi, $kelas] = $this->kelasDiampu($request, (int) $distribusiId, (int) $kelasId);

        $this->catat($request, 'EXPORT_GRADES', $distribusi, $kelas, []);

        return $this->excel->daak($distribusi, $kelas);
    }

    private function pengelola(Request $request): bool
    {
        return $request->user()->hasPermission('siakad.nilai.manage');
    }

    /** @return array{0: DistribusiMengajar, 1: int[]} */
    private function akses(Request $request, int $distribusiId): array
    {
        // Dosen hanya memegang izin baca; hak menulis dibatasi oleh penugasan kelas di bawah.
        Gate::authorize('siakad.nilai.read');

        $distribusi = DistribusiMengajar::with(['mataKuliah', 'tahunAkademik'])->findOrFail($distribusiId);
        $dosenId = Dosen::where('user_id', $request->user()->id)->value('id');
        $boleh = $this->service->kelasBoleh($distribusi, $dosenId ? (int) $dosenId : null, $this->pengelola($request));
        abort_if(! $boleh && ! $this->pengelola($request), 403, 'Anda tidak mengampu kelas pada mata kuliah ini.');

        return [$distribusi, $boleh];
    }

    private function kelasDiampu(Request $request, int $distribusiId, int $kelasId): array
    {
        [$distribusi, $boleh] = $this->akses($request, $distribusiId);
        abort_unless(in_array($kelasId, $boleh, true), 403, 'Anda hanya dapat membuka kelas yang Anda ampu.');

        return [$distribusi, MasterKelas::findOrFail($kelasId)];
    }

    private function pastikanBobot(DistribusiMengajar $distribusi, int $kelasId): void
    {
        $komponen = $this->service->komponen($distribusi, $kelasId);
        abort_unless(
            $this->service->bobotLengkap($komponen),
            422,
            'Total bobot RPS belum 100% (saat ini: '.$this->service->totalBobot($komponen).'%). Sesuaikan RPS terlebih dahulu.'
        );
    }

    private function pastikanPeriodeBuka(Request $request, DistribusiMengajar $distribusi): void
    {
        $selesai = $distribusi->tahunAkademik?->input_nilai_selesai;
        abort_if(
            ! $request->user()->isAdmin() && $selesai && now()->greaterThan(Carbon::parse($selesai)),
            403,
            'Batas waktu pengisian nilai periode ini sudah ditutup. Hubungi BAAK.'
        );
    }

    private function pastikanBisaDiisi(Request $request, DistribusiMengajar $distribusi, int $kelasId): void
    {
        $this->pastikanPeriodeBuka($request, $distribusi);
        $this->pastikanBobot($distribusi, $kelasId);
    }

    /** @return array<int, array<int, float>> */
    private function nilaiSekarang(DistribusiMengajar $distribusi, int $kelasId): array
    {
        return $this->service->nilaiTersimpan(
            $this->service->komponen($distribusi, $kelasId),
            $this->service->peserta($distribusi, $kelasId)
        );
    }

    private function catat(Request $request, string $aksi, DistribusiMengajar $distribusi, MasterKelas $kelas, array $isi, ?array $lama = null): void
    {
        try {
            AuditLogService::record(
                'siakad',
                $aksi,
                'siakad_komponen_penilaian',
                $distribusi->id,
                $lama,
                $isi + ['kelas' => $kelas->nama_kelas],
                $request
            );
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat audit log nilai dosen: '.$e->getMessage());
        }
    }
}
