<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Lembar Disposisi - {{ $surat->nomor_agenda }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 14mm 16mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif;
            font-size: 10.5pt;
            color: #000000;
            margin: 0;
            padding: 0;
            line-height: 1.4;
        }
        table.disposisi-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        table.disposisi-table td,
        table.disposisi-table th {
            border: 1pt solid #000000;
            vertical-align: top;
            padding: 8px 12px;
        }
        .header-cell {
            text-align: center;
            font-size: 13pt;
            font-weight: bold;
            letter-spacing: 0.6px;
            padding: 9px 12px !important;
        }
        .sifat-cell {
            padding: 8px 12px !important;
        }
        table.sifat-inner {
            width: 100%;
            border-collapse: collapse;
        }
        table.sifat-inner td {
            border: none !important;
            padding: 2px 4px !important;
            width: 33.33%;
            text-align: center;
            vertical-align: middle;
            font-size: 10.5pt;
        }
        .sifat-label {
            display: inline-block;
            vertical-align: middle;
            margin-right: 8px;
        }
        .oval-box {
            display: inline-block;
            width: 36px;
            height: 18px;
            border: 1pt solid #000000;
            border-radius: 50%;
            text-align: center;
            vertical-align: middle;
            line-height: 17px;
            font-size: 11pt;
        }
        .cell-label {
            font-size: 10pt;
            margin-bottom: 6px;
        }
        .cell-value {
            font-size: 10.5pt;
            padding-left: 4px;
            min-height: 20px;
        }
        .row-dates td {
            height: 56px;
        }
        .row-meta td {
            height: 110px;
        }
        .row-command td {
            height: 118px;
        }
        .row-notes td {
            height: 82px;
        }
        table.meta-inner {
            width: 100%;
            border-collapse: collapse;
        }
        table.meta-inner td {
            border: none !important;
            padding: 2.5px 2px !important;
            vertical-align: top;
            font-size: 10pt;
            height: auto !important;
        }
        .meta-lbl {
            width: 82px;
            white-space: nowrap;
        }
        .meta-colon {
            width: 12px;
            text-align: center;
        }
        .meta-val {
            word-wrap: break-word;
        }
        .ttd-area {
            text-align: center;
            padding-top: 4px;
        }
        .ttd-img {
            max-height: 56px;
            max-width: 160px;
            display: block;
            margin: 0 auto 4px auto;
        }
        .ttd-stamp {
            display: inline-block;
            border: 0.8pt dashed #444444;
            padding: 4px 10px;
            font-size: 8.5pt;
            margin: 6px auto 6px auto;
        }
        .ttd-name {
            font-size: 9.5pt;
            font-weight: bold;
        }
        .ttd-date {
            font-size: 8pt;
            color: #333333;
        }
        .cell-body {
            font-size: 10pt;
            padding-left: 4px;
            white-space: pre-line;
            word-wrap: break-word;
        }
        .recipient-list {
            margin: 0;
            padding-left: 18px;
        }
        .recipient-list li {
            margin-bottom: 2px;
        }
        .recipient-sub {
            font-size: 8.5pt;
            color: #333333;
        }
        .doc-footer {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
            font-size: 8pt;
            color: #444444;
        }
        .doc-footer td {
            border: none;
            padding: 0;
        }
    </style>
</head>
<body>
    <table class="disposisi-table">
        <tr>
            <th colspan="2" class="header-cell">LEMBAR DISPOSISI</th>
        </tr>
        <tr>
            <td colspan="2" class="sifat-cell">
                <table class="sifat-inner">
                    <tr>
                        <td>
                            <span class="sifat-label">Penting</span>
                            <span class="oval-box">{!! $isPenting ? '&#10003;' : '&nbsp;' !!}</span>
                        </td>
                        <td>
                            <span class="sifat-label">Rutin</span>
                            <span class="oval-box">{!! $isRutin ? '&#10003;' : '&nbsp;' !!}</span>
                        </td>
                        <td>
                            <span class="sifat-label">Biasa</span>
                            <span class="oval-box">{!! $isBiasa ? '&#10003;' : '&nbsp;' !!}</span>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
        <tr class="row-dates">
            <td style="width: 50%;">
                <div class="cell-label">Tanggal Menerima surat :</div>
                <div class="cell-value">{{ $tanggalTerimaFormatted }}</div>
            </td>
            <td style="width: 50%;">
                <div class="cell-label">Hari / Tanggal Kegiatan :</div>
                <div class="cell-value">{{ $hariTanggalKegiatan ?: '-' }}</div>
            </td>
        </tr>
        <tr class="row-meta">
            <td style="width: 50%;">
                <table class="meta-inner">
                    <tr>
                        <td class="meta-lbl">Hal</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val">{{ $surat->perihal }}</td>
                    </tr>
                    <tr>
                        <td class="meta-lbl">No Surat</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val">{{ $surat->nomor_surat_asal }}</td>
                    </tr>
                    <tr>
                        <td class="meta-lbl">Asal Surat</td>
                        <td class="meta-colon">:</td>
                        <td class="meta-val">{{ $surat->asal_surat }}</td>
                    </tr>
                </table>
            </td>
            <td style="width: 50%;">
                <div class="cell-label">Tanda Tangan Direktur :</div>
                <div class="ttd-area">
                    @if (! empty($direkturTtdBase64))
                        <img src="{{ $direkturTtdBase64 }}" class="ttd-img" alt="Tanda Tangan Direktur">
                    @else
                        <div class="ttd-stamp">&#10003; Disetujui secara elektronik</div>
                    @endif
                    <div class="ttd-name">{{ $direkturNama }}</div>
                    @if (! empty($disposisiAtFormatted))
                        <div class="ttd-date">Disetujui: {{ $disposisiAtFormatted }}</div>
                    @endif
                </div>
            </td>
        </tr>
        <tr class="row-command">
            <td style="width: 50%;">
                <div class="cell-label">Perintah / Informasi :</div>
                <div class="cell-body">{{ $perintahInformasi !== '' ? $perintahInformasi : '-' }}</div>
            </td>
            <td style="width: 50%;">
                <div class="cell-label">Diteruskan kepada :</div>
                <div class="cell-body" style="white-space: normal;">
                    @if ($recipients->count() === 1)
                        @php $p = $recipients->first(); @endphp
                        <div>{{ $p->nama_lengkap }}</div>
                        @if (! empty($p->unitKerja?->nama))
                            <div class="recipient-sub">{{ $p->unitKerja->nama }}</div>
                        @endif
                    @elseif ($recipients->count() > 1)
                        <ol class="recipient-list">
                            @foreach ($recipients as $p)
                                <li>
                                    {{ $p->nama_lengkap }}
                                    @if (! empty($p->unitKerja?->nama))
                                        <span class="recipient-sub">({{ $p->unitKerja->nama }})</span>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    @else
                        -
                    @endif
                </div>
            </td>
        </tr>
        <tr class="row-notes">
            <td style="width: 50%;">
                <div class="cell-label">Catatan Lain :</div>
                <div class="cell-body">{{ $catatanLain !== '' ? $catatanLain : '' }}</div>
            </td>
            <td style="width: 50%;">
                <div class="cell-label">&nbsp;</div>
            </td>
        </tr>
    </table>

    <table class="doc-footer">
        <tr>
            <td style="text-align: left;">No. Agenda: {{ $surat->nomor_agenda }}</td>
            <td style="text-align: right;">Dokumen Lembar Disposisi • Sistem ARSIP Politeknik Indonusa Surakarta</td>
        </tr>
    </table>
</body>
</html>
