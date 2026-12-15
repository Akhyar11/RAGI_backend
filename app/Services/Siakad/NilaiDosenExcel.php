<?php

namespace App\Services\Siakad;

use App\Models\Siakad\DistribusiMengajar;
use App\Models\Siakad\MasterKelas;
use App\Models\Siakad\SkalaNilai;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Template upload dan "Export DAAK" dengan tata letak yang sama seperti OBE. */
class NilaiDosenExcel
{
    private const BARIS_KEPALA = 5;

    private const BARIS_DATA = 11;

    public function __construct(private NilaiDosenService $service) {}

    public function template(DistribusiMengajar $distribusi, MasterKelas $kelas): StreamedResponse
    {
        $komponen = $this->service->komponen($distribusi, $kelas->id);
        $peserta = $this->service->peserta($distribusi, $kelas->id);
        $nilai = $this->service->nilaiTersimpan($komponen, $peserta);
        $mk = $distribusi->mataKuliah;

        $buku = new Spreadsheet;
        $lembar = $buku->getActiveSheet();
        $info = [
            ['Kode', $mk?->kode_mk], ['Mata Kuliah', $mk?->nama],
            ['Semester', $distribusi->semester], ['Tahun', $distribusi->tahunAkademik?->nama],
        ];
        foreach ($info as $i => [$label, $isi]) {
            $this->teks($lembar, 1, $i + 1, $label);
            $this->teks($lembar, 2, $i + 1, $isi);
        }
        foreach ([1 => 'NIM', 2 => 'Nama'] as $kolom => $judul) {
            $huruf = Coordinate::stringFromColumnIndex($kolom);
            $lembar->mergeCells($huruf.self::BARIS_KEPALA.':'.$huruf.(self::BARIS_DATA - 1));
            $this->teks($lembar, $kolom, self::BARIS_KEPALA, $judul);
        }
        foreach ($komponen as $i => $k) {
            $kepala = [
                $k->cpmk?->cpl?->kode_cpl, $k->cpmk?->kode_cpmk, $k->subCpmk?->kode_sub_cpmk,
                $k->nama_komponen === '-' ? null : $k->nama_komponen, $k->uraian_penilaian,
            ];
            foreach ($kepala as $n => $isi) {
                $this->teks($lembar, $i + 3, self::BARIS_KEPALA + $n, $isi);
            }
            $lembar->setCellValue([$i + 3, self::BARIS_DATA - 1], (float) $k->bobot);
        }
        $akhir = $komponen->count() + 3;
        $this->teks($lembar, $akhir, self::BARIS_DATA - 1, 'Nilai Angka');
        $this->teks($lembar, $akhir + 1, self::BARIS_DATA - 1, 'Nilai Huruf');

        $skala = $this->skala($distribusi->program_studi_id);
        foreach ($peserta as $n => $kd) {
            $baris = self::BARIS_DATA + $n;
            $this->teks($lembar, 1, $baris, $kd->krs->mahasiswa->nim);
            $this->teks($lembar, 2, $baris, $kd->krs->mahasiswa->nama_lengkap);
            foreach ($komponen as $i => $k) {
                $lembar->setCellValue([$i + 3, $baris], $nilai[$kd->id][$k->id] ?? '-');
            }
            $lembar->setCellValue([$akhir, $baris], $this->rumusAngka($komponen->count(), $baris));
            $lembar->setCellValue([$akhir + 1, $baris], $this->rumusHuruf($skala, Coordinate::stringFromColumnIndex($akhir).$baris));
        }

        return $this->unduh($buku, 'template_nilai_'.$mk?->kode_mk.'_'.$kelas->nama_kelas);
    }

    /** @return array{nilai: array<int, array<int, ?float>>, galat: string[]} */
    public function baca(string $path, DistribusiMengajar $distribusi, MasterKelas $kelas): array
    {
        $komponen = $this->service->komponen($distribusi, $kelas->id);
        $peserta = $this->service->peserta($distribusi, $kelas->id)->keyBy(fn ($d) => (string) $d->krs->mahasiswa->nim);

        $pembaca = new Xlsx;
        $pembaca->setReadDataOnly(true);
        $baris = $pembaca->load($path)->getActiveSheet()->toArray(null, false, false, false);

        // Kelas tidak dicantumkan di template; salah kelas tertangkap oleh pemeriksaan NIM di bawah.
        $cocok = trim((string) ($baris[0][1] ?? '')) === trim((string) $distribusi->mataKuliah?->kode_mk);
        foreach ($komponen as $i => $k) {
            $cocok = $cocok && abs((float) ($baris[self::BARIS_DATA - 2][$i + 2] ?? -1) - (float) $k->bobot) < 0.001;
        }
        if (! $cocok) {
            return ['nilai' => [], 'galat' => ['Berkas tidak sesuai dengan template kelas ini. Unduh template terbaru lalu isi ulang.']];
        }

        $nilai = [];
        $galat = [];
        foreach (array_slice($baris, self::BARIS_DATA - 1, null, true) as $n => $isi) {
            $nim = trim((string) ($isi[0] ?? ''));
            if ($nim === '') {
                continue;
            }
            if (! isset($peserta[$nim])) {
                $galat[] = 'Baris '.($n + 1).": NIM {$nim} bukan peserta kelas ini.";

                continue;
            }
            foreach ($komponen as $i => $k) {
                $sel = str_replace(',', '.', trim((string) ($isi[$i + 2] ?? '')));
                if ($sel === '' || $sel === '-') {
                    $nilai[$peserta[$nim]->id][$k->id] = null;
                } elseif (is_numeric($sel) && $sel >= 0 && $sel <= 100) {
                    $nilai[$peserta[$nim]->id][$k->id] = (float) $sel;
                } else {
                    $galat[] = 'Baris '.($n + 1).': nilai harus angka 0 sampai 100.';
                }
            }
        }
        if (! $nilai && ! $galat) {
            $galat[] = 'Tidak ada data mahasiswa. Data dimulai dari baris ke-11 dengan kolom NIM terisi.';
        }

        return ['nilai' => $nilai, 'galat' => $galat];
    }

    public function daak(DistribusiMengajar $distribusi, MasterKelas $kelas): StreamedResponse
    {
        $peserta = $this->service->peserta($distribusi, $kelas->id)->filter(fn ($d) => $d->nilai)->values();
        $mk = $distribusi->mataKuliah;
        $tahun = $distribusi->tahunAkademik?->nama;

        $buku = new Spreadsheet;
        $lembar = $buku->getActiveSheet();
        $lembar->setTitle('Nilai Akhir');
        $this->teks($lembar, 1, 1, 'DAFTAR PESERTA MATAKULIAH (NILAI AKHIR) ');
        $info = [
            ['Tahun Ajaran', $tahun], ['Semester', $distribusi->semester % 2 ? '1' : '2'],
            ['Mata Kuliah', $mk?->nama.' ('.$mk?->kode_mk.')'], ['Kelas', $kelas->nama_kelas],
        ];
        foreach ($info as $i => [$label, $isi]) {
            $this->teks($lembar, 1, $i + 2, $label);
            $this->teks($lembar, 2, $i + 2, ':');
            $this->teks($lembar, 3, $i + 2, $isi);
        }
        foreach (['No', 'Kode', 'NPM', 'Nama', 'Nama Kelas', 'Nilai Huruf', 'Nilai Angka'] as $i => $judul) {
            $this->teks($lembar, $i + 1, 7, $judul);
        }
        foreach ($peserta as $n => $kd) {
            $baris = 8 + $n;
            $lembar->setCellValue([1, $baris], $n + 1);
            $isi = [$mk?->kode_mk, $kd->krs->mahasiswa->nim, $kd->krs->mahasiswa->nama_lengkap, $kelas->nama_kelas, $kd->nilai->nilai_huruf];
            foreach ($isi as $i => $v) {
                $this->teks($lembar, $i + 2, $baris, $v);
            }
            $lembar->setCellValue([7, $baris], (float) $kd->nilai->nilai_akhir);
        }
        foreach (['C' => 18, 'D' => 36, 'E' => 14] as $kolom => $lebar) {
            $lembar->getColumnDimension($kolom)->setWidth($lebar);
        }

        return $this->unduh($buku, strtolower('nilai_'.$mk?->kode_mk.'_'.$mk?->nama.'_'.$kelas->nama_kelas.'_'.$tahun));
    }

    /** Nilai Angka = jumlah (nilai x bobot); sel "-" atau kosong dihitung 0. */
    private function rumusAngka(int $jumlahKomponen, int $baris): string
    {
        $rumus = '=0';
        for ($i = 0; $i < $jumlahKomponen; $i++) {
            $huruf = Coordinate::stringFromColumnIndex($i + 3);
            $rumus .= "+N({$huruf}{$baris})*(N({$huruf}".(self::BARIS_DATA - 1).')/100)';
        }

        return $rumus;
    }

    /**
     * Rentang huruf dengan urutan prioritas yang sama seperti konversi di server:
     * skala prodi, skala standar, lalu skala bawaan.
     *
     * @return array<int, array{string, float, float}>
     */
    private function skala(?int $prodiId): array
    {
        $aktif = fn () => SkalaNilai::where('is_active', true)->orderByDesc('bobot_indeks');
        $baris = $prodiId ? $aktif()->where('program_studi_id', $prodiId)->get() : collect();
        $baris = $baris->concat($aktif()->whereNull('program_studi_id')->get());

        return $baris->map(fn ($s) => [$s->nilai_huruf, (float) $s->batas_bawah, (float) $s->batas_atas])->all();
    }

    private function rumusHuruf(array $skala, string $sel): string
    {
        $angka = "ROUND({$sel},2)";
        $rumus = '';
        foreach ($skala as [$huruf, $bawah, $atas]) {
            $huruf = str_replace('"', '""', $huruf);
            $rumus .= "IF(AND({$angka}>={$bawah},{$angka}<={$atas}),\"{$huruf}\",";
        }
        // Di luar semua rentang: batas bawaan NilaiKomponenSyncService::convertGrade().
        $bawaan = ['A' => 85, 'A-' => 80, 'B+' => 75, 'B' => 70, 'B-' => 65, 'C+' => 60, 'C' => 55, 'D' => 40];
        foreach ($bawaan as $huruf => $bawah) {
            $rumus .= "IF({$angka}>={$bawah},\"{$huruf}\",";
        }

        return '='.$rumus.'"E"'.str_repeat(')', count($skala) + count($bawaan));
    }

    /** Teks ditulis eksplisit agar isi berawalan "=" tidak dijalankan sebagai rumus. */
    private function teks(Worksheet $lembar, int $kolom, int $baris, mixed $isi): void
    {
        $lembar->setCellValueExplicit([$kolom, $baris], (string) $isi, DataType::TYPE_STRING);
    }

    private function unduh(Spreadsheet $buku, string $nama): StreamedResponse
    {
        $nama = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $nama).'.xlsx';

        return response()->streamDownload(
            fn () => (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($buku))->save('php://output'),
            $nama,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }
}
