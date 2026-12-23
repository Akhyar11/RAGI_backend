@php
    $kopGapMm = 4;
    $kopHeightMm = $kopSuratHeightMm ?? 30;
    $pageTopMarginMm = $kopHeightMm + $kopGapMm;
    $pageSideMarginCm = 2;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judulSurat ?? 'Surat Keterangan Tanda Lulus' }} - {{ $pendaftaran->no_pendaftaran }}</title>
    <style>
        @page {
            size: A4 portrait;
            /* Top margin menyisakan ruang untuk kop yang diulang tiap halaman. */
            margin: {{ $pageTopMarginMm }}mm {{ $pageSideMarginCm }}cm 1.5cm {{ $pageSideMarginCm }}cm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Serif', 'Times New Roman', serif;
            font-size: 10.5pt;
            line-height: 1.3;
            color: #000000;
            margin: 0;
            padding: 0;
        }

        /* KOP SURAT: menempel penuh kiri-kanan (full-bleed) & diulang setiap halaman.
           Offset negatif menarik elemen fixed ke tepi halaman (Dompdf: fixed relatif area konten). */
        .kop-fixed {
            position: fixed;
            top: -{{ $pageTopMarginMm }}mm;
            left: -{{ $pageSideMarginCm }}cm;
            width: 210mm;
        }
        .kop-fixed img.kop-image {
            width: 210mm;
            height: auto;
            display: block;
        }
        .kop-fixed .header-kop {
            width: 210mm;
            padding: 0 {{ $pageSideMarginCm }}cm;
            text-align: center;
        }
        .header-kop .inst-name {
            font-size: 14pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin: 0;
        }
        .header-kop .inst-sub {
            font-size: 12pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin: 2px 0 0 0;
        }
        .header-kop .inst-desc {
            font-size: 9pt;
            margin: 3px 0 0 0;
            line-height: 1.35;
        }
        .kop-line-thick {
            border-top: 2px solid #000000;
            margin-top: 4px;
        }
        .kop-line-thin {
            border-top: 1px solid #000000;
            margin-top: 1px;
        }

        /* JUDUL & NOMOR */
        .doc-title-box {
            text-align: center;
            margin: 0 0 10px 0;
        }
        .doc-title {
            font-size: 14pt;
            font-weight: bold;
            text-transform: uppercase;
            text-decoration: underline;
            letter-spacing: 0.5px;
            margin: 0;
        }
        .doc-nomor {
            font-size: 12pt;
            margin: 2px 0 0 0;
        }

        /* ISI SURAT */
        .intro-text {
            text-align: justify;
            margin: 0 0 8px 0;
        }
        .statement {
            text-align: justify;
            margin: 8px 0 6px 0;
        }
        table.biodata-table {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 6px 24px;
        }
        table.biodata-table td {
            padding: 1.5px 4px;
            vertical-align: top;
            font-size: 10.5pt;
        }
        table.biodata-table td.label-col {
            width: 30%;
        }
        table.biodata-table td.colon-col {
            width: 3%;
        }
        table.biodata-table td.val-col {
            width: 67%;
            font-weight: bold;
        }

        /* KEPUTUSAN */
        .decision-box {
            border: 1.5px solid #000000;
            padding: 8px 14px;
            text-align: center;
            margin: 10px 0;
        }
        .decision-box .status-label {
            font-size: 10pt;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin: 0;
        }
        .decision-box .status-main {
            font-size: 15pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin: 4px 0 6px 0;
        }
        .decision-box .prodi-box {
            font-size: 11pt;
            margin: 0;
        }

        /* PETUNJUK */
        .guidelines-box {
            margin: 8px 0 10px 0;
            font-size: 10pt;
        }
        .guidelines-box h4 {
            font-size: 10.5pt;
            font-weight: bold;
            margin: 0 0 4px 0;
            text-transform: uppercase;
        }
        .guidelines-content {
            text-align: justify;
            line-height: 1.3;
        }

        /* TANDA TANGAN */
        .signature-wrap {
            width: 100%;
            margin-top: 14px;
            page-break-inside: avoid;
        }
        .signature-block {
            width: 100mm;
            margin-left: auto;
            text-align: center;
        }
        .signature-block .place-date {
            white-space: nowrap;
            margin: 0 0 2px 0;
        }
        .signature-block .role {
            white-space: nowrap;
            margin: 0 0 2px 0;
        }
        .signature-space {
            height: 24mm;
            margin: 2px 0;
        }
        .signature-qr-note {
            font-size: 8pt;
            margin: 0 0 2px 0;
        }
        .signature-name {
            white-space: nowrap;
            font-weight: bold;
            text-decoration: underline;
            margin: 0;
        }
        .signature-nip {
            font-size: 10pt;
            margin: 1px 0 0 0;
        }

        /* LAMPIRAN 2: RINCIAN BIAYA DAFTAR ULANG */
        .lampiran {
            page-break-before: always;
        }
        .lampiran-title {
            text-align: center;
            font-weight: bold;
            margin: 0 0 2px 0;
        }
        .lampiran-sub {
            text-align: center;
            margin: 0 0 14px 0;
            font-size: 10.5pt;
        }
        .lampiran-info td {
            padding: 1px 4px 1px 0;
            vertical-align: top;
        }
        .biaya-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
        }
        .biaya-table th,
        .biaya-table td {
            border: 1px solid #000000;
            padding: 5px 8px;
        }
        .biaya-table th {
            background: #eeeeee;
            text-align: center;
        }
        .biaya-table .num {
            text-align: right;
            white-space: nowrap;
        }
        .biaya-table .no {
            text-align: center;
            width: 28px;
        }
        .potongan-ket {
            font-size: 8.5pt;
            color: #333333;
            margin-top: 1px;
        }
        .lampiran-note {
            margin-top: 10px;
            font-size: 9pt;
        }

        /* FOOTER */
        .footer-note {
            margin-top: 8px;
            border-top: 1px solid #000000;
            padding-top: 5px;
            font-size: 8.5pt;
            text-align: center;
            line-height: 1.4;
        }
    </style>
</head>
<body>

    <!-- KOP SURAT RESMI (FULL-BLEED, DIULANG SETIAP HALAMAN) -->
    <div class="kop-fixed">
        @if(!empty($kopSuratDataUri))
            <img src="{{ $kopSuratDataUri }}" alt="Kop Surat" class="kop-image">
        @else
            <div class="header-kop">
                <h1 class="inst-name">{{ $kopInstitusi }}</h1>
                <h2 class="inst-sub">{{ $kopSub }}</h2>
                <p class="inst-desc">{!! nl2br(e($kopKontak)) !!}</p>
                <div class="kop-line-thick"></div>
                <div class="kop-line-thin"></div>
            </div>
        @endif
    </div>

    <!-- JUDUL & NOMOR SURAT -->
    <div class="doc-title-box">
        <h3 class="doc-title">{{ $judulSurat }}</h3>
        @if(($tampilkanNomor ?? true) && !empty($nomorSurat))
        <p class="doc-nomor">Nomor: {{ $nomorSurat }}</p>
        @endif
    </div>

    <!-- PENGANTAR -->
    <p class="intro-text">{!! nl2br(e($teksPembuka)) !!}</p>

    <!-- DATA CALON MAHASISWA -->
    <table class="biodata-table">
        <tr>
            <td class="label-col">Nomor Pendaftaran</td>
            <td class="colon-col">:</td>
            <td class="val-col">{{ $pendaftaran->no_pendaftaran }}</td>
        </tr>
        <tr>
            <td class="label-col">Nama Lengkap</td>
            <td class="colon-col">:</td>
            <td class="val-col">{{ strtoupper($pendaftaran->nama_lengkap ?? '-') }}</td>
        </tr>
        <tr>
            <td class="label-col">Jalur Masuk</td>
            <td class="colon-col">:</td>
            <td class="val-col">{{ $jalurNama ?? ($pendaftaran->resolveJalurMasuk()?->nama ?? config('spmb.label_jalur_default')) }}</td>
        </tr>
        <tr>
            <td class="label-col">Gelombang Pendaftaran</td>
            <td class="colon-col">:</td>
            <td class="val-col">{{ $pendaftaran->gelombangPenerimaan?->nama ?? 'Gelombang Utama' }}</td>
        </tr>
    </table>

    <!-- PERNYATAAN -->
    <p class="statement">{!! nl2br(e($teksPernyataan)) !!}</p>

    <!-- KEPUTUSAN KELULUSAN -->
    <div class="decision-box">
        <p class="status-label">{{ $labelKeputusan }}</p>
        <p class="status-main">{{ $teksKeputusan }}</p>
        @if(($hasil ?? 'diterima') !== 'ditolak')
            <p class="prodi-box">{{ $teksProdi }}</p>
        @endif
    </div>

    <!-- PETUNJUK DAFTAR ULANG (hanya untuk keputusan diterima) -->
    @if(($hasil ?? 'diterima') !== 'ditolak' && !empty($petunjukDaftarUlang))
    <div class="guidelines-box">
        <h4>{{ $judulPetunjuk }}</h4>
        <div class="guidelines-content">{!! nl2br(e($petunjukDaftarUlang)) !!}</div>
    </div>
    @endif

    <p class="intro-text">{!! nl2br(e($teksPenutup)) !!}</p>

    <!-- TANDA TANGAN & PENGESAHAN -->
    <div class="signature-wrap">
        <div class="signature-block">
            <p class="place-date">{{ $kotaPenetapan }}, {{ $tanggalPenetapan }}</p>
            <p class="role">{{ $jabatanPenandatangan }}</p>
            <div class="signature-space">
                <img src="{{ $qrDataUri }}" alt="QR keaslian surat" style="width: 24mm; height: 24mm;">
            </div>
            <p class="signature-qr-note">Pindai QR untuk memeriksa keaslian surat</p>
            <p class="signature-name">{{ $namaPenandatangan }}</p>
            @if(!empty($nipPenandatangan))
                <p class="signature-nip">NIP/NIDN: {{ $nipPenandatangan }}</p>
            @endif
        </div>
    </div>

    <!-- FOOTER RESMI -->
    @if(!empty($catatanKaki))
    <div class="footer-note">{{ $catatanKaki }}</div>
    @endif

    <!-- LAMPIRAN 2: RINCIAN BIAYA DAFTAR ULANG (dari Master Biaya SPMB) -->
    @if(!empty($lampiranBiaya))
    <div class="lampiran">
        <p class="lampiran-title">LAMPIRAN 2</p>
        <p class="lampiran-sub">Rincian Biaya Daftar Ulang{{ !empty($nomor_sk) ? ' — Nomor SK: '.$nomor_sk : '' }}</p>

        <table class="lampiran-info">
            <tr><td>Nomor Pendaftaran</td><td>:</td><td>{{ $pendaftaran->no_pendaftaran }}</td></tr>
            <tr><td>Nama Lengkap</td><td>:</td><td>{{ strtoupper($pendaftaran->nama_lengkap ?? '-') }}</td></tr>
            @if(!empty($lampiranBiaya['jalur']))
                <tr><td>Jalur Masuk</td><td>:</td><td>{{ $lampiranBiaya['jalur'] }}</td></tr>
            @endif
            @if(!empty($lampiranBiaya['prodi']))
                <tr><td>Program Studi</td><td>:</td><td>{{ $lampiranBiaya['prodi'] }}</td></tr>
            @endif
        </table>

        @php($adaPotongan = ($lampiranBiaya['total_potongan'] ?? 0) > 0)
        <table class="biaya-table">
            <thead>
                <tr>
                    <th class="no">No</th>
                    <th>Komponen Biaya</th>
                    <th>Biaya (Rp)</th>
                    @if($adaPotongan)
                        <th>Potongan (Rp)</th>
                        <th>Dibayar (Rp)</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach($lampiranBiaya['items'] as $i => $item)
                <tr>
                    <td class="no">{{ $i + 1 }}</td>
                    <td>
                        {{ $item['nama'] }}
                        @foreach($item['sumber_potongan'] ?? [] as $sumber)
                            <div class="potongan-ket">- {{ $sumber['keterangan'] }}: Rp {{ number_format($sumber['nominal'], 0, ',', '.') }}</div>
                        @endforeach
                    </td>
                    <td class="num">{{ number_format($item['nominal'], 0, ',', '.') }}</td>
                    @if($adaPotongan)
                        <td class="num">{{ number_format($item['potongan'] ?? 0, 0, ',', '.') }}</td>
                        <td class="num">{{ number_format($item['bersih'] ?? $item['nominal'], 0, ',', '.') }}</td>
                    @endif
                </tr>
                @endforeach
                <tr>
                    <td colspan="2" style="text-align: right;"><strong>Total</strong></td>
                    <td class="num"><strong>{{ number_format($lampiranBiaya['total'], 0, ',', '.') }}</strong></td>
                    @if($adaPotongan)
                        <td class="num"><strong>{{ number_format($lampiranBiaya['total_potongan'], 0, ',', '.') }}</strong></td>
                        <td class="num"><strong>{{ number_format($lampiranBiaya['total_bayar'], 0, ',', '.') }}</strong></td>
                    @endif
                </tr>
            </tbody>
        </table>

        <p class="lampiran-note">Biaya sesuai Master Biaya SPMB.{{ $adaPotongan ? ' Potongan sesuai diskon gelombang, potongan khusus, dan kode diskon yang berlaku pada rincian Daftar Ulang; total yang dibayar adalah kolom Dibayar.' : ' Tidak ada potongan yang berlaku untuk pendaftar ini.' }}{{ !empty($lampiranBiaya['contoh']) ? ' Baris pada pratinjau ini hanya contoh.' : '' }}</p>
    </div>
    @endif

</body>
</html>
