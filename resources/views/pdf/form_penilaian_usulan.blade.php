<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Formulir Penilaian Usulan - {{ $proposal->kode_proposal ?? $proposal->id }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 22mm 16mm 14mm 16mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 10.5pt;
            color: #000000;
            margin: 0;
            padding: 0;
            line-height: 1.35;
        }
        .doc-control-wrap {
            position: absolute;
            top: -18mm;
            right: -11mm;
            width: 46mm;
        }
        .doc-control {
            width: 100%;
            border-collapse: collapse;
            font-size: 7pt;
            line-height: 1.2;
        }
        .doc-control td {
            border: 0.75pt solid #000000;
            padding: 1.5px 4px;
        }
        .dc-lbl {
            width: 48%;
        }
        .dc-val {
            width: 52%;
        }
        .kop-wrapper {
            width: 100%;
            text-align: center;
            margin-bottom: 10px;
        }
        .kop-wrapper img {
            width: 100%;
            height: auto;
            display: block;
            margin: 0 auto;
        }
        .title-section {
            position: relative;
            width: 100%;
            min-height: 50px;
            margin-bottom: 12px;
        }
        .title-center {
            width: 100%;
            text-align: center;
            font-size: 11pt;
            font-weight: bold;
            line-height: 1.3;
            padding-top: 2px;
        }
        .stamp-float {
            position: absolute;
            top: 0;
            right: -8mm;
            text-align: right;
        }
        .controlled-box {
            display: inline-block;
            width: 124px;
            border: 1.8pt solid #1d3c6a;
            border-radius: 8px;
            color: #1d3c6a;
            text-align: center;
            font-family: Arial, Helvetica, sans-serif;
            padding: 4px 0;
        }
        .controlled-top {
            font-size: 7pt;
            font-weight: bold;
            line-height: 1.2;
            padding: 0 6px 4px 6px;
        }
        .controlled-bottom {
            border-top: 1pt solid #1d3c6a;
            font-size: 8.5pt;
            font-weight: bold;
            letter-spacing: 0.5px;
            padding-top: 4px;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            font-size: 10.5pt;
        }
        .meta-table td {
            padding: 1.5px 0;
            vertical-align: top;
        }
        .meta-lbl {
            width: 31%;
        }
        .meta-colon {
            width: 2.5%;
            text-align: center;
        }
        .meta-val {
            width: 66.5%;
        }
        .score-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 10.5pt;
        }
        .score-table th,
        .score-table td {
            border: 0.8pt solid #000000;
            padding: 4px 7px;
            vertical-align: middle;
        }
        .score-table th {
            text-align: center;
            font-weight: bold;
        }
        .text-center {
            text-align: center;
        }
        .footnote {
            font-size: 9.5pt;
            line-height: 1.35;
            margin-bottom: 10px;
        }
        .formula {
            font-size: 10.5pt;
            margin-bottom: 12px;
        }
        .sig-table {
            width: 100%;
            border-collapse: collapse;
            page-break-inside: avoid;
        }
        .sig-left {
            width: 55%;
        }
        .sig-right {
            width: 45%;
            text-align: left;
            font-size: 10.5pt;
        }
        .sig-space {
            height: 62px;
            vertical-align: middle;
        }
        .sig-space img {
            max-height: 58px;
            max-width: 140px;
        }
    </style>
</head>
<body>
    <div class="doc-control-wrap">
        <table class="doc-control">
            <tr>
                <td class="dc-lbl">No. Dokumen</td>
                <td class="dc-val">: {{ $noDokumen }}</td>
            </tr>
            <tr>
                <td class="dc-lbl">No. Revisi</td>
                <td class="dc-val">: 01</td>
            </tr>
            <tr>
                <td class="dc-lbl">Tanggal Revisi</td>
                <td class="dc-val">: -</td>
            </tr>
            <tr>
                <td class="dc-lbl">Tanggal Berlaku</td>
                <td class="dc-val">: 23 Juli 2024</td>
            </tr>
            <tr>
                <td class="dc-lbl">Halaman</td>
                <td class="dc-val">: 1</td>
            </tr>
        </table>
    </div>

    <div class="kop-wrapper">
        @if (! empty($kopSuratBase64))
            <img src="{{ $kopSuratBase64 }}" alt="Kop Surat Politeknik Indonusa Surakarta">
        @else
            <div style="font-weight: bold; font-size: 13pt; color: #1d3c6a;">POLITEKNIK INDONUSA SURAKARTA</div>
            <div style="font-size: 8.5pt;">SK. MENDIKNAS 158 / D / O / 2002</div>
            <div style="font-size: 8pt;">Kampus 1 : Jl. KH. Samanhudi No. 31 Mangkuyudan, Surakarta. Telp. (0271) 743479, 720026</div>
            <div style="font-size: 8pt;">Kampus 2 : Jl. Palem No. 8 Cemani, Sukoharjo. Telp. (0271) 7464173</div>
        @endif
    </div>

    <div class="title-section">
        <div class="title-center">
            FORMULIR PENILAIAN USULAN<br>
            {{ $jenisProgramHeading }}<br>
            POLITEKNIK INDONUSA SURAKARTA
        </div>
        <div class="stamp-float">
            <div class="controlled-box">
                <div class="controlled-top">
                    POLITEKNIK INDONUSA<br>SURAKARTA
                </div>
                <div class="controlled-bottom">CONTROLLED</div>
            </div>
        </div>
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-lbl">Judul Kegiatan</td>
            <td class="meta-colon">:</td>
            <td class="meta-val">{{ $proposal->judul }}</td>
        </tr>
        @if ($isPengabdian || $hasMitra)
            <tr>
                <td class="meta-lbl">Nama Mitra</td>
                <td class="meta-colon">:</td>
                <td class="meta-val">{{ $namaMitra }}</td>
            </tr>
            <tr>
                <td class="meta-lbl">Alamat Mitra</td>
                <td class="meta-colon">:</td>
                <td class="meta-val">{{ $alamatMitra }}</td>
            </tr>
            <tr>
                <td class="meta-lbl">Jarak ke Mitra</td>
                <td class="meta-colon">:</td>
                <td class="meta-val">{{ $jarakMitra }}</td>
            </tr>
        @else
            <tr>
                <td class="meta-lbl">Skema Penelitian</td>
                <td class="meta-colon">:</td>
                <td class="meta-val">{{ $proposal->skema?->nama ?? '-' }}</td>
            </tr>
            <tr>
                <td class="meta-lbl">Rumpun Ilmu</td>
                <td class="meta-colon">:</td>
                <td class="meta-val">{{ $proposal->rumpun_ilmu ?: '-' }}</td>
            </tr>
            <tr>
                <td class="meta-lbl">Target TKT</td>
                <td class="meta-colon">:</td>
                <td class="meta-val">{{ $proposal->target_tkt ? 'TKT ' . $proposal->target_tkt : '-' }}</td>
            </tr>
        @endif
        <tr>
            <td class="meta-lbl">Ketua Tim Pelaksana</td>
            <td class="meta-colon">:</td>
            <td class="meta-val">{{ $ketuaNama }}</td>
        </tr>
        <tr>
            <td class="meta-lbl">NIDN</td>
            <td class="meta-colon">:</td>
            <td class="meta-val">{{ $ketuaNidn }}</td>
        </tr>
        <tr>
            <td class="meta-lbl">Program Studi</td>
            <td class="meta-colon">:</td>
            <td class="meta-val">{{ $prodiNama }}</td>
        </tr>
        <tr>
            <td class="meta-lbl">Jangka Waktu Pelaksanaan</td>
            <td class="meta-colon">:</td>
            <td class="meta-val">{{ $jangkaWaktu }}</td>
        </tr>
        <tr>
            <td class="meta-lbl">Anggota Dosen</td>
            <td class="meta-colon">:</td>
            <td class="meta-val">{{ $jumlahDosen }} orang</td>
        </tr>
        <tr>
            <td class="meta-lbl">Anggota Mahasiswa</td>
            <td class="meta-colon">:</td>
            <td class="meta-val">{{ $jumlahMahasiswa }} orang</td>
        </tr>
        <tr>
            <td class="meta-lbl">Biaya yang Diusulkan</td>
            <td class="meta-colon">:</td>
            <td class="meta-val">Rp. {{ number_format((float) $proposal->anggaran_diajukan, 0, ',', '.') }}</td>
        </tr>
    </table>

    <table class="score-table">
        <thead>
            <tr>
                <th style="width: 7%;">No</th>
                <th style="width: 50%;">Kriteria Penilaian</th>
                <th style="width: 15%;">Bobot (%)</th>
                <th style="width: 13%;">Skor</th>
                <th style="width: 15%;">Nilai</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $idx => $row)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td>{{ $row['kriteria'] }}</td>
                    <td class="text-center">{{ $row['bobot'] }}</td>
                    <td class="text-center">{{ $row['skor'] }}</td>
                    <td class="text-center">{{ $row['nilai'] }}</td>
                </tr>
            @endforeach
            <tr>
                <td></td>
                <td>Jumlah</td>
                <td class="text-center">{{ $totalBobot }}</td>
                <td class="text-center">{{ $totalSkor }}</td>
                <td class="text-center">{{ $totalNilai }}</td>
            </tr>
        </tbody>
    </table>

    <div class="footnote">
        <strong>Keterangan Skor :</strong> 1, 2, 3, 5, 6, 7 (1: sangat buruk sekali; 2: buruk sekali; 3: buruk; 4: cukup; 5: baik; 6: baik sekali; 7: istimewa)
    </div>

    <div class="formula">Nilai = skor x bobot</div>

    <table class="sig-table">
        <tr>
            <td class="sig-left"></td>
            <td class="sig-right">
                <div>Surakarta, {{ $tglPenilaianFormatted }}</div>
                <div>Penilai,</div>
                <div class="sig-space">
                    @if (! empty($penilaiTtdBase64))
                        <img src="{{ $penilaiTtdBase64 }}" alt="Tanda Tangan Penilai">
                    @endif
                </div>
                <div>({{ $namaPenilai }})</div>
            </td>
        </tr>
    </table>
</body>
</html>
