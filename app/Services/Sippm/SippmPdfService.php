<?php

namespace App\Services\Sippm;

use App\Models\Simpeg\TandaTanganPegawai;
use App\Models\Sippm\KontrakKegiatan;
use App\Models\Sippm\MonevHibah;
use App\Models\Sippm\PenilaianRubrikDetail;
use App\Models\Sippm\PengumumanHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\RubrikIndikator;
use App\Models\User;
use App\Services\Storage\FileStorageService;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;

class SippmPdfService
{
    public function __construct(private FileStorageService $files)
    {
    }

    /**
     * Generate binary PDF untuk Formulir Penilaian Usulan (Tahap 2 LPPM).
     */
    public function generateFormPenilaianPdf(ProposalKegiatan $proposal, ?User $evaluator = null): string
    {
        $proposal->loadMissing([
            'skema',
            'periode',
            'ketuaPegawai',
            'programStudi',
            'anggota',
            'mitra',
            'penilaianRubrikDetails.rubrik',
        ]);

        $isPengabdian = $proposal->jenis_kegiatan === 'pengabdian';
        $firstMitra = $proposal->mitra->first();
        $hasMitra = $firstMitra !== null || ! empty($proposal->tempat_pengabdian);

        $namaMitra = $firstMitra?->nama_mitra ?: ($proposal->tempat_pengabdian ?: '-');
        $alamatMitra = $firstMitra?->alamat_mitra ?: ($proposal->alamat_pengabdian ?: '-');
        $jarakMitra = $firstMitra && $firstMitra->jarak_mitra_pt !== null
            ? $this->formatNumberClean((float) $firstMitra->jarak_mitra_pt).' km'
            : '-';

        $ketua = $proposal->ketuaPegawai;
        $ketuaNama = $ketua?->nama_lengkap ?: '-';
        $ketuaNidn = $ketua?->nidn ?: ($ketua?->nip ?: '-');

        $prodi = $proposal->programStudi;
        $prodiNama = $prodi
            ? trim(($prodi->jenjang ? $prodi->jenjang.' ' : '').$prodi->nama)
            : '-';

        $jangkaWaktu = '-';
        if ($proposal->tgl_mulai && $proposal->tgl_selesai) {
            $days = max(1, Carbon::parse($proposal->tgl_mulai)->diffInDays(Carbon::parse($proposal->tgl_selesai)));
            $months = max(1, (int) round($days / 30));
            $jangkaWaktu = $months.' bulan';
        }

        $jumlahDosen = $proposal->anggota
            ->filter(fn ($a) => in_array($a->jenis_tim, ['dosen', 'dosen_eksternal'], true))
            ->count();
        $jumlahMahasiswa = $proposal->anggota
            ->filter(fn ($a) => $a->jenis_tim === 'mahasiswa')
            ->count();

        $details = PenilaianRubrikDetail::query()
            ->with('rubrik')
            ->where('proposal_id', $proposal->id)
            ->where('tipe_reviewer', 'eksternal')
            ->orderBy('rubrik_id')
            ->get();

        if ($details->isEmpty()) {
            $details = PenilaianRubrikDetail::query()
                ->with('rubrik')
                ->where('proposal_id', $proposal->id)
                ->where('tipe_reviewer', 'admin')
                ->orderBy('rubrik_id')
                ->get();
        }

        $rows = [];
        $totalBobot = 0.0;
        $totalSkor = 0.0;
        $totalNilai = 0.0;

        if ($details->isNotEmpty()) {
            foreach ($details as $detail) {
                $bobot = (float) ($detail->rubrik?->bobot ?? 0);
                $skor = (float) $detail->skor;
                $nilai = $skor * $bobot;

                $rows[] = [
                    'kriteria' => $detail->rubrik?->nama_indikator ?? 'Kriteria Penilaian',
                    'bobot' => $this->formatNumberClean($bobot),
                    'skor' => $this->formatNumberClean($skor),
                    'nilai' => $this->formatNumberClean($nilai),
                ];

                $totalBobot += $bobot;
                $totalSkor += $skor;
                $totalNilai += $nilai;
            }
        } else {
            $rubriks = RubrikIndikator::query()
                ->where('tipe_reviewer', 'eksternal')
                ->where('is_active', true)
                ->orderBy('id')
                ->get();

            if ($rubriks->isEmpty()) {
                $rubriks = RubrikIndikator::query()
                    ->where('tipe_reviewer', 'admin')
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->get();
            }

            foreach ($rubriks as $rubrik) {
                $bobot = (float) $rubrik->bobot;
                $skor = (float) ($rubrik->skor_minimal_default ?: 5);
                $nilai = $skor * $bobot;

                $rows[] = [
                    'kriteria' => $rubrik->nama_indikator,
                    'bobot' => $this->formatNumberClean($bobot),
                    'skor' => $this->formatNumberClean($skor),
                    'nilai' => $this->formatNumberClean($nilai),
                ];

                $totalBobot += $bobot;
                $totalSkor += $skor;
                $totalNilai += $nilai;
            }
        }

        $penilaiUser = $evaluator ?: ($proposal->penilai_lppm_user_id ? User::find($proposal->penilai_lppm_user_id) : null);
        $namaPenilai = $proposal->penilai_lppm_nama
            ?: ($penilaiUser?->pegawai?->nama_lengkap ?: ($penilaiUser?->name ?: 'Penilai LPPM'));

        $tglPenilaian = $proposal->tgl_penilaian_lppm ?: now();
        $tglPenilaianFormatted = Carbon::parse($tglPenilaian)->locale('id')->translatedFormat('d F Y');

        $penilaiTtdBase64 = null;
        if ($penilaiUser) {
            $ttd = TandaTanganPegawai::where('user_id', $penilaiUser->id)
                ->where('is_active', true)
                ->latest()
                ->first();
            if ($ttd?->file_path) {
                $penilaiTtdBase64 = $this->files->dataUri($ttd->file_path, private: true);
            }
        }

        $html = view('pdf.form_penilaian_usulan', [
            'proposal' => $proposal,
            'kopSuratBase64' => $this->getKopSuratBase64(),
            'noDokumen' => $isPengabdian ? 'F-INDO-PPM-11' : 'F-INDO-PPM-10',
            'jenisProgramHeading' => $isPengabdian ? 'PROGRAM PENGABDIAN MASYARAKAT' : 'PROGRAM PENELITIAN',
            'isPengabdian' => $isPengabdian,
            'hasMitra' => $hasMitra,
            'namaMitra' => $namaMitra,
            'alamatMitra' => $alamatMitra,
            'jarakMitra' => $jarakMitra,
            'ketuaNama' => $ketuaNama,
            'ketuaNidn' => $ketuaNidn,
            'prodiNama' => $prodiNama,
            'jangkaWaktu' => $jangkaWaktu,
            'jumlahDosen' => $jumlahDosen,
            'jumlahMahasiswa' => $jumlahMahasiswa,
            'rows' => $rows,
            'totalBobot' => $this->formatNumberClean($totalBobot),
            'totalSkor' => $this->formatNumberClean($totalSkor),
            'totalNilai' => $this->formatNumberClean($totalNilai),
            'tglPenilaianFormatted' => $tglPenilaianFormatted,
            'namaPenilai' => $namaPenilai,
            'penilaiTtdBase64' => $penilaiTtdBase64,
        ])->render();

        return $this->renderDompdf($html);
    }

    /**
     * Generate binary PDF Pengumuman Proposal Lolos (Surat Keputusan + Lampiran Tabel Proposal).
     *
     * @param  Collection<int, ProposalKegiatan>  $proposals
     */
    public function generatePengumumanLolosPdf(PengumumanHibah $pengumuman, Collection $proposals): string
    {
        $pengumuman->loadMissing(['programStudi', 'periode']);

        $tglSuratFormatted = Carbon::parse($pengumuman->tgl_surat)->locale('id')->translatedFormat('d F Y');
        $tglRevisi = $pengumuman->tgl_batas_revisi ?: Carbon::parse($pengumuman->tgl_surat)->addDay();
        $tglBatasRevisiFormatted = Carbon::parse($tglRevisi)->locale('id')->translatedFormat('d F Y');

        $prodi = $pengumuman->programStudi;
        $prodiLabel = $prodi
            ? 'Program Studi '.trim(($prodi->jenjang ? $prodi->jenjang.' ' : '').$prodi->nama)
            : null;

        $jenis = $pengumuman->jenis_kegiatan;
        $jenisTeksParagraf = match ($jenis) {
            'penelitian' => 'penelitian',
            'pengabdian' => 'pengabdian masyarakat',
            default => 'penelitian dan pengabdian masyarakat',
        };
        $jenisSingkatParagraf = match ($jenis) {
            'penelitian' => 'penelitian',
            'pengabdian' => 'abdimas',
            default => 'riset/abdimas',
        };
        $lampiranHeading = match ($jenis) {
            'penelitian' => 'LAMPIRAN PROPOSAL LOLOS PENELITIAN',
            'pengabdian' => 'LAMPIRAN PROPOSAL LOLOS PENGABDIAN',
            default => 'LAMPIRAN PROPOSAL LOLOS PENELITIAN DAN PENGABDIAN',
        };

        $tujuanYth = $pengumuman->tujuan_yth
            ?: ('Ibu/Bapak Dosen Pengusul PPM Hibah Institusi '.$pengumuman->tahun_anggaran);

        $mappedProposals = $proposals->map(function (ProposalKegiatan $p): array {
            $status = strtolower((string) $p->status);
            $hasilAkhir = match (true) {
                in_array($status, ['revisi', 'revision'], true) => 'LR',
                in_array($status, ['ditolak', 'rejected'], true) => 'TL',
                default => 'L',
            };

            return [
                'id' => $p->id,
                'nama_pengusul' => $p->ketuaPegawai?->nama_lengkap ?: '-',
                'judul' => $p->judul,
                'hasil_akhir' => $hasilAkhir,
            ];
        })->values();

        $html = view('pdf.pengumuman_lolos', [
            'p' => $pengumuman,
            'kopSuratBase64' => $this->getKopSuratBase64(),
            'tglSuratFormatted' => $tglSuratFormatted,
            'tglBatasRevisiFormatted' => $tglBatasRevisiFormatted,
            'prodiLabel' => $prodiLabel,
            'tujuanYth' => $tujuanYth,
            'jenisTeksParagraf' => $jenisTeksParagraf,
            'jenisSingkatParagraf' => $jenisSingkatParagraf,
            'lampiranHeading' => $lampiranHeading,
            'proposals' => $mappedProposals,
            'direkturTtdBase64' => $this->findTtdBase64ByNidnOrName($pengumuman->nik_direktur, $pengumuman->nama_direktur),
            'ketuaUppmTtdBase64' => $this->findTtdBase64ByNidnOrName($pengumuman->nik_ketua_uppm, $pengumuman->nama_ketua_uppm),
        ])->render();

        return $this->renderDompdf($html);
    }

    /**
     * Generate binary PDF Surat Perjanjian Kontrak Pelaksanaan Kegiatan (Penelitian / Pengabdian).
     */
    public function generateKontrakPdf(KontrakKegiatan $kontrak): string
    {
        $kontrak->loadMissing([
            'proposal.periode',
            'proposal.skema',
            'proposal.ketuaPegawai',
            'proposal.programStudi',
            'proposal.anggota.pegawai',
            'proposal.anggota.mahasiswa',
            'proposal.sumberDana.sumberDana',
        ]);

        $proposal = $kontrak->proposal;
        $isPengabdian = $proposal?->jenis_kegiatan === 'pengabdian';
        $kegiatanJudul = $isPengabdian ? 'Pengabdian Masyarakat' : 'Penelitian';
        $kegiatanFrasa = $isPengabdian ? 'pengabdian masyarakat' : 'penelitian';
        $labelDanaUtama = $isPengabdian ? 'Dana abdimas' : 'Dana penelitian';

        $tglKontrakCarbon = Carbon::parse($kontrak->tgl_kontrak ?: ($kontrak->created_at ?: now()))->locale('id');
        $hariTanggalKontrak = $tglKontrakCarbon->translatedFormat('l, d F Y');
        $tglKontrakFormatted = $tglKontrakCarbon->translatedFormat('d F Y');

        $tglMulai = Carbon::parse($kontrak->tgl_mulai ?: ($proposal?->tgl_mulai ?: now()))->locale('id');
        $tglSelesai = Carbon::parse($kontrak->tgl_selesai ?: ($proposal?->tgl_selesai ?: now()->addMonths(6)))->locale('id');

        $months = max(1, (int) round(max(1, $tglMulai->diffInDays($tglSelesai)) / 30));
        $jangkaWaktu = $months.' bulan';

        $bulanMonev = $tglKontrakCarbon->copy()->addWeeks(5)->locale('id')->translatedFormat('F Y');
        $bulanSeminar = $tglSelesai->copy()->addMonthNoOverflow()->locale('id')->translatedFormat('F Y');
        $bulanLaporanAkhir = $tglSelesai->copy()->addMonthNoOverflow()->locale('id')->translatedFormat('F Y');
        $tglPerpanjanganFormatted = $tglSelesai->copy()->addWeeks(2)->locale('id')->translatedFormat('d F Y');

        // Ambil rincian sumber dana jika diisi di proposal, atau fallback dana_disetujui
        $danaUtama = (float) ($kontrak->dana_disetujui ?: ($proposal?->anggaran_disetujui ?: ($proposal?->anggaran_diajukan ?: 0)));
        $danaPublikasi = 0.0;
        $danaHki = 0.0;
        $danaMitra = 0.0;

        if ($proposal && $proposal->sumberDana->isNotEmpty()) {
            $internalSum = 0.0;
            foreach ($proposal->sumberDana as $sd) {
                $nama = strtolower((string) ($sd->sumberDana?->nama ?? $sd->sumber ?? ''));
                $nom = (float) ($sd->jumlah ?? $sd->nominal ?? 0);
                if (str_contains($nama, 'mitra')) {
                    $danaMitra += $nom;
                } elseif (str_contains($nama, 'hki')) {
                    $danaHki += $nom;
                } elseif (str_contains($nama, 'publikasi')) {
                    $danaPublikasi += $nom;
                } else {
                    $internalSum += $nom;
                }
            }
            if ($danaUtama <= 0 && $internalSum > 0) {
                $danaUtama = $internalSum;
            }
        }

        $totalDana = $danaUtama + $danaPublikasi + $danaHki + $danaMitra;
        $danaTahap1 = round($danaUtama * 0.70);
        $danaTahap2 = round($danaUtama * 0.30);

        $ketua = $proposal?->ketuaPegawai;
        $ketuaNama = $ketua?->nama_lengkap ?: '-';
        $ketuaNidn = $ketua?->nidn ?: ($ketua?->nip ?: '-');

        $anggotaDosen = [];
        $anggotaMahasiswa = [];
        if ($proposal) {
            foreach ($proposal->anggota as $a) {
                if (in_array($a->jenis_tim, ['dosen', 'dosen_eksternal'], true)) {
                    $nama = $a->pegawai?->nama_lengkap ?: $a->nama_eksternal;
                    if ($nama) {
                        $anggotaDosen[] = $nama;
                    }
                } elseif ($a->jenis_tim === 'mahasiswa') {
                    $nama = $a->mahasiswa?->nama_lengkap ?: $a->nama_mahasiswa;
                    if ($nama) {
                        $anggotaMahasiswa[] = $nama;
                    }
                }
            }
        }

        $pihakPertamaNama = $kontrak->pihak_pertama_nama ?: 'Dr. Ratna Susanti, S.S., M.Pd.';
        $pihakPertamaNidn = $kontrak->pihak_pertama_nidn ?: '0617067301';
        $direkturNama = $kontrak->direktur_nama ?: 'Ir. Suci Purwandari, M.M., Ph.D';
        $direkturNidn = $kontrak->direktur_nidn ?: '0630076601';

        $ketuaTtdBase64 = $this->findTtdBase64ByNidnOrName($ketuaNidn, $ketuaNama);

        $html = view('pdf.surat_perjanjian_kontrak', [
            'kontrak' => $kontrak,
            'proposal' => $proposal,
            'kopSuratBase64' => $this->getKopSuratBase64(),
            'isPengabdian' => $isPengabdian,
            'kegiatanJudul' => $kegiatanJudul,
            'kegiatanFrasa' => $kegiatanFrasa,
            'labelDanaUtama' => $labelDanaUtama,
            'hariTanggalKontrak' => $hariTanggalKontrak,
            'tglKontrakFormatted' => $tglKontrakFormatted,
            'tahunAnggaran' => $proposal?->periode?->tahun_anggaran ?: $tglKontrakCarbon->format('Y'),
            'jangkaWaktu' => $jangkaWaktu,
            'tglMulaiFormatted' => $tglMulai->translatedFormat('d F Y'),
            'tglSelesaiFormatted' => $tglSelesai->translatedFormat('d F Y'),
            'bulanMonev' => $bulanMonev,
            'bulanSeminar' => $bulanSeminar,
            'bulanLaporanAkhir' => $bulanLaporanAkhir,
            'tglPerpanjanganFormatted' => $tglPerpanjanganFormatted,
            'pihakPertamaNama' => $pihakPertamaNama,
            'pihakPertamaNidn' => $pihakPertamaNidn,
            'ketuaNama' => $ketuaNama,
            'ketuaNidn' => $ketuaNidn,
            'direkturNama' => $direkturNama,
            'direkturNidn' => $direkturNidn,
            'pihakPertamaTtdBase64' => $this->findTtdBase64ByNidnOrName($pihakPertamaNidn, $pihakPertamaNama),
            'ketuaTtdBase64' => $ketuaTtdBase64,
            'direkturTtdBase64' => $this->findTtdBase64ByNidnOrName($direkturNidn, $direkturNama),
            'anggotaDosen' => $anggotaDosen,
            'anggotaMahasiswa' => $anggotaMahasiswa,
            'danaUtamaFormatted' => number_format($danaUtama, 0, ',', '.'),
            'danaPublikasi' => $danaPublikasi,
            'danaPublikasiFormatted' => number_format($danaPublikasi, 0, ',', '.'),
            'danaHki' => $danaHki,
            'danaHkiFormatted' => number_format($danaHki, 0, ',', '.'),
            'danaMitra' => $danaMitra,
            'danaMitraFormatted' => number_format($danaMitra, 0, ',', '.'),
            'totalDanaFormatted' => number_format($totalDana, 0, ',', '.'),
            'danaTahap1Formatted' => number_format($danaTahap1, 0, ',', '.'),
            'danaTahap1Terbilang' => $this->terbilangRupiah((int) $danaTahap1),
            'danaTahap2Formatted' => number_format($danaTahap2, 0, ',', '.'),
            'danaTahap2Terbilang' => $this->terbilangRupiah((int) $danaTahap2),
        ])->render();

        return $this->renderDompdf($html);
    }

    private function terbilangRupiah(int $nilai): string
    {
        if ($nilai <= 0) {
            return 'Nol Rupiah';
        }

        return trim($this->terbilangKata($nilai)).' Rupiah';
    }

    private function terbilangKata(int $nilai): string
    {
        $satuan = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];

        if ($nilai < 12) {
            return $satuan[$nilai];
        }
        if ($nilai < 20) {
            return $satuan[$nilai - 10].' Belas';
        }
        if ($nilai < 100) {
            return trim($satuan[(int) ($nilai / 10)].' Puluh '.$this->terbilangKata($nilai % 10));
        }
        if ($nilai < 200) {
            return trim('Seratus '.$this->terbilangKata($nilai - 100));
        }
        if ($nilai < 1000) {
            return trim($satuan[(int) ($nilai / 100)].' Ratus '.$this->terbilangKata($nilai % 100));
        }
        if ($nilai < 2000) {
            return trim('Seribu '.$this->terbilangKata($nilai - 1000));
        }
        if ($nilai < 1000000) {
            return trim($this->terbilangKata((int) ($nilai / 1000)).' Ribu '.$this->terbilangKata($nilai % 1000));
        }
        if ($nilai < 1000000000) {
            return trim($this->terbilangKata((int) ($nilai / 1000000)).' Juta '.$this->terbilangKata($nilai % 1000000));
        }
        if ($nilai < 1000000000000) {
            return trim($this->terbilangKata((int) ($nilai / 1000000000)).' Miliar '.$this->terbilangKata($nilai % 1000000000));
        }

        return (string) $nilai;
    }

    public function generateMonevPdf(MonevHibah $monev): string
    {
        $monev->loadMissing([
            'proposal.ketuaPegawai',
            'proposal.programStudi',
            'proposal.periode',
            'proposal.mitra',
            'kontrak',
        ]);

        $proposal = $monev->proposal;
        $kontrak = $monev->kontrak;
        $jenisKegiatan = strtolower((string) ($proposal->jenis_kegiatan ?? ''));
        $isPengabdian = str_contains($jenisKegiatan, 'pengabdian') || str_contains($jenisKegiatan, 'pkm');
        $kegiatanLabel = $isPengabdian ? 'Pengabdian kepada Masyarakat' : 'Penelitian';

        $ketuaNama = $proposal->ketuaPegawai?->nama_lengkap ?? '-';
        $prodiObj = $proposal->programStudi;
        $prodiRawNama = trim((string) ($prodiObj?->nama ?? $prodiObj?->nama_prodi ?? ''));
        $prodiJenjang = trim((string) ($prodiObj?->jenjang ?? ''));
        $prodiNama = $prodiObj
            ? ($prodiJenjang && $prodiRawNama && ! str_starts_with(strtoupper($prodiRawNama), strtoupper($prodiJenjang))
                ? "{$prodiJenjang} {$prodiRawNama}"
                : ($prodiRawNama ?: $prodiJenjang))
            : '-';
        $tahunAnggaran = (string) ($proposal->periode?->tahun_anggaran ?? ($kontrak?->tgl_kontrak ? Carbon::parse($kontrak->tgl_kontrak)->format('Y') : date('Y')));

        $waktuPelaksanaanFormatted = $monev->tanggal_pelaksanaan
            ? Carbon::parse($monev->tanggal_pelaksanaan)->locale('id')->translatedFormat('j F Y')
            : ($kontrak?->tgl_mulai ? Carbon::parse($kontrak->tgl_mulai)->locale('id')->translatedFormat('j F Y') : Carbon::now()->locale('id')->translatedFormat('j F Y'));

        $lokasiParts = array_filter([
            $proposal->tempat_pengabdian ?? null,
            $proposal->alamat_pengabdian ?? null,
        ]);
        $lokasiAlamat = $monev->nama_alamat_lokasi ?: (! empty($lokasiParts) ? implode(', ', $lokasiParts) : '-');

        $tglMulaiSource = $kontrak?->tgl_mulai ?? $proposal->tgl_mulai ?? $proposal->periode?->tgl_buka_proposal;
        $tglSelesaiSource = $kontrak?->tgl_selesai ?? $proposal->tgl_selesai ?? $proposal->periode?->tgl_tutup_laporan;

        $tglMulaiFormatted = $tglMulaiSource
            ? Carbon::parse($tglMulaiSource)->locale('id')->translatedFormat('j F Y')
            : '-';
        $tglSelesaiFormatted = $tglSelesaiSource
            ? Carbon::parse($tglSelesaiSource)->locale('id')->translatedFormat('j F Y')
            : '-';

        $tglPublikasiFormatted = $monev->tanggal_publikasi
            ? Carbon::parse($monev->tanggal_publikasi)->locale('id')->translatedFormat('j F Y')
            : '';

        $tglMonevFormatted = $monev->tanggal_monev
            ? Carbon::parse($monev->tanggal_monev)->locale('id')->translatedFormat('j F Y')
            : Carbon::now()->locale('id')->translatedFormat('j F Y');

        $pemonevNama = $monev->pemonev_nama ?: 'Tim Pemonev UPPM';
        $penilaianUmum = $monev->penilaian_umum
            ?: ('Kegiatan '.strtolower($kegiatanLabel).' sudah dilaksanakan sesuai dengan jadwal yang ditetapkan.');

        $html = view('pdf.instrumen_monev_hibah', [
            'm' => $monev,
            'proposal' => $proposal,
            'kontrak' => $kontrak,
            'kopSuratBase64' => $this->getKopSuratBase64(),
            'tahunAnggaran' => $tahunAnggaran,
            'isPengabdian' => $isPengabdian,
            'kegiatanLabel' => $kegiatanLabel,
            'waktuPelaksanaanFormatted' => $waktuPelaksanaanFormatted,
            'ketuaNama' => $ketuaNama,
            'prodiNama' => $prodiNama,
            'lokasiAlamat' => $lokasiAlamat,
            'tglMulaiFormatted' => $tglMulaiFormatted,
            'tglSelesaiFormatted' => $tglSelesaiFormatted,
            'mitraList' => $proposal->mitra ?? collect(),
            'tglPublikasiFormatted' => $tglPublikasiFormatted,
            'penilaianUmum' => $penilaianUmum,
            'tglMonevFormatted' => $tglMonevFormatted,
            'pemonevNama' => $pemonevNama,
            'pemonevTtdBase64' => $this->findTtdBase64ByNidnOrName(null, $pemonevNama),
        ])->render();

        return $this->renderDompdf($html);
    }

    private function findTtdBase64ByNidnOrName(?string $nidn, ?string $nama): ?string
    {
        if (empty($nidn) && empty($nama)) {
            return null;
        }

        $ttd = TandaTanganPegawai::query()
            ->where('is_active', true)
            ->whereHas('pegawai', function ($q) use ($nidn, $nama): void {
                $q->where(function ($sub) use ($nidn, $nama): void {
                    if ($nidn) {
                        $sub->where('nidn', $nidn)->orWhere('nip', $nidn);
                    }
                    if ($nama) {
                        $sub->orWhere('nama_lengkap', $nama);
                    }
                });
            })
            ->latest()
            ->first();

        return $ttd?->file_path ? $this->files->dataUri($ttd->file_path, private: true) : null;
    }

    private function getKopSuratBase64(): ?string
    {
        $kopPath = public_path('images/kop_surat_kampus.png');
        if (! is_file($kopPath)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode((string) file_get_contents($kopPath));
    }

    private function formatNumberClean(float $number): string
    {
        if (abs($number - round($number)) < 0.001) {
            return (string) (int) round($number);
        }

        return rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');
    }

    private function renderDompdf(string $html): string
    {
        $options = new Options;
        $options->set('isRemoteEnabled', true);
        $options->set('defaultFont', 'Times-Roman');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
