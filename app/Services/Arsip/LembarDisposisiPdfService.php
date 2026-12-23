<?php

namespace App\Services\Arsip;

use App\Models\Arsip\SuratMasuk;
use App\Models\Simpeg\TandaTanganPegawai;
use App\Services\Storage\FileStorageService;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;

class LembarDisposisiPdfService
{
    private const HARI_INDONESIA = [
        0 => 'Minggu',
        1 => 'Senin',
        2 => 'Selasa',
        3 => 'Rabu',
        4 => 'Kamis',
        5 => 'Jumat',
        6 => 'Sabtu',
    ];

    public function __construct(
        protected FileStorageService $files
    ) {}

    /**
     * Menghasilkan binary PDF Lembar Disposisi berdasarkan data surat masuk yang telah disetujui Pimpinan.
     */
    public function generateBytes(SuratMasuk $surat): string
    {
        $surat->loadMissing([
            'disposisiPegawai:id,nama_lengkap,nip,nidn,unit_kerja_id,jabatan_fungsional_id',
            'disposisiPegawai.unitKerja:id,nama',
            'disposisiPegawais:id,nama_lengkap,nip,nidn,unit_kerja_id,jabatan_fungsional_id',
            'disposisiPegawais.unitKerja:id,nama',
            'disposisiBy:id,name,email',
            'disposisiBy.pegawai:id,user_id,nama_lengkap',
        ]);

        $sifat = strtolower(trim((string) ($surat->sifat_surat ?? SuratMasuk::SIFAT_BIASA)));
        $isPenting = in_array($sifat, [
            SuratMasuk::SIFAT_PENTING,
            SuratMasuk::SIFAT_SEGERA,
            SuratMasuk::SIFAT_RAHASIA,
        ], true);
        $isRutin = $sifat === SuratMasuk::SIFAT_RUTIN;
        $isBiasa = $sifat === SuratMasuk::SIFAT_BIASA;

        $tanggalTerimaFormatted = $surat->tanggal_terima
            ? Carbon::parse($surat->tanggal_terima)->format('j / n / Y')
            : '-';

        $hariTanggalKegiatan = null;
        if ($surat->tanggal_acara) {
            $tglAcara = Carbon::parse($surat->tanggal_acara);
            $hariNama = self::HARI_INDONESIA[$tglAcara->dayOfWeek] ?? '';
            $hariTanggalKegiatan = trim("{$hariNama} / " . $tglAcara->format('j-n-Y'), ' /');

            $jamMulai = $surat->jam_mulai_acara ? substr((string) $surat->jam_mulai_acara, 0, 5) : null;
            $jamSelesai = $surat->jam_selesai_acara ? substr((string) $surat->jam_selesai_acara, 0, 5) : null;
            if ($jamMulai) {
                $jamPart = $jamSelesai ? "{$jamMulai} - {$jamSelesai}" : $jamMulai;
                $hariTanggalKegiatan .= " ({$jamPart} WIB)";
            }
        }

        $recipients = $surat->disposisiPegawais->isNotEmpty()
            ? $surat->disposisiPegawais
            : collect([$surat->disposisiPegawai])->filter();

        $direkturNama = $surat->disposisiBy?->pegawai?->nama_lengkap
            ?: ($surat->disposisiBy?->name ?: 'Direktur');

        $disposisiAtFormatted = $surat->disposisi_at
            ? $surat->disposisi_at->copy()->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d/m/Y H:i')
            : null;

        $direkturTtdBase64 = $this->resolveDirekturTtdBase64($surat);

        $html = view('pdf.lembar_disposisi', [
            'surat' => $surat,
            'isPenting' => $isPenting,
            'isRutin' => $isRutin,
            'isBiasa' => $isBiasa,
            'tanggalTerimaFormatted' => $tanggalTerimaFormatted,
            'hariTanggalKegiatan' => $hariTanggalKegiatan,
            'recipients' => $recipients,
            'direkturNama' => $direkturNama,
            'disposisiAtFormatted' => $disposisiAtFormatted,
            'direkturTtdBase64' => $direkturTtdBase64,
            'perintahInformasi' => trim((string) ($surat->disposisi_catatan ?? '')),
            'catatanLain' => trim((string) ($surat->disposisi_catatan_lain ?? '')),
        ])->render();

        $options = new Options();
        $options->set('isRemoteEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    private function resolveDirekturTtdBase64(SuratMasuk $surat): ?string
    {
        if (! empty($surat->disposisi_ttd_path)) {
            $directTtd = $this->files->dataUri($surat->disposisi_ttd_path, private: true);
            if ($directTtd !== null) {
                return $directTtd;
            }
        }

        if (! $surat->disposisi_by) {
            return null;
        }

        $ttd = TandaTanganPegawai::query()
            ->where('is_active', true)
            ->where('user_id', $surat->disposisi_by)
            ->latest()
            ->first();

        if (! $ttd && $surat->disposisiBy?->pegawai?->id) {
            $ttd = TandaTanganPegawai::query()
                ->where('is_active', true)
                ->where('pegawai_id', $surat->disposisiBy->pegawai->id)
                ->latest()
                ->first();
        }

        if (! $ttd?->file_path) {
            return null;
        }

        return $this->files->dataUri($ttd->file_path, private: true);
    }
}
