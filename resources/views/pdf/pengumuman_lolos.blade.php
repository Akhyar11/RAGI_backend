<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Pengumuman Proposal Lolos - {{ $p->nomor_surat }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm 16mm 18mm 16mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'Times New Roman', Times, serif;
            font-size: 11pt;
            color: #000000;
            margin: 0;
            padding: 0;
            line-height: 1.45;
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
        .date-right {
            text-align: right;
            margin-bottom: 14px;
            font-size: 11pt;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            font-size: 11pt;
        }
        .meta-table td {
            padding: 1px 0;
            vertical-align: top;
        }
        .meta-lbl {
            width: 58px;
        }
        .meta-colon {
            width: 16px;
        }
        .addressee {
            margin-bottom: 16px;
            font-size: 11pt;
            line-height: 1.4;
        }
        .greeting {
            margin-bottom: 8px;
            font-size: 11pt;
        }
        .body-paragraph {
            text-align: justify;
            text-indent: 32px;
            line-height: 1.5;
            margin: 0 0 10px 0;
            font-size: 11pt;
        }
        .closing {
            margin-top: 8px;
            margin-bottom: 24px;
            font-size: 11pt;
        }
        .sig-table {
            width: 100%;
            border-collapse: collapse;
            page-break-inside: avoid;
        }
        .sig-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            font-size: 11pt;
        }
        .sig-space {
            height: 70px;
            vertical-align: middle;
        }
        .sig-space img {
            max-height: 64px;
            max-width: 150px;
        }
        .name-underlined {
            text-decoration: underline;
        }
        .page-break {
            page-break-before: always;
        }
        .lampiran-heading {
            font-size: 11.5pt;
            font-weight: bold;
            margin: 10px 0 12px 0;
            text-transform: uppercase;
        }
        .lampiran-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 10.5pt;
        }
        .lampiran-table th,
        .lampiran-table td {
            border: 0.8pt solid #000000;
            padding: 5px 7px;
            vertical-align: middle;
        }
        .lampiran-table th {
            text-align: center;
            font-weight: normal;
            background-color: #ffffff;
        }
        .text-center {
            text-align: center;
        }
        .text-left {
            text-align: left;
        }
    </style>
</head>
<body>
    {{-- HALAMAN 1: SURAT PENGUMUMAN --}}
    <div class="kop-wrapper">
        @if (! empty($kopSuratBase64))
            <img src="{{ $kopSuratBase64 }}" alt="Kop Surat Politeknik Indonusa Surakarta">
        @else
            <div style="font-weight: bold; font-size: 14pt;">POLITEKNIK INDONUSA SURAKARTA</div>
            <div style="border-top: 2pt solid #000; margin-top: 6px;"></div>
        @endif
    </div>

    <div class="date-right">Surakarta, {{ $tglSuratFormatted }}</div>

    <table class="meta-table">
        <tr>
            <td class="meta-lbl">Nomor</td>
            <td class="meta-colon">:</td>
            <td>{{ $p->nomor_surat }}</td>
        </tr>
        <tr>
            <td class="meta-lbl">Hal</td>
            <td class="meta-colon">:</td>
            <td>{{ $p->hal_surat }}</td>
        </tr>
        @if (! empty($prodiLabel))
            <tr>
                <td class="meta-lbl"></td>
                <td class="meta-colon"></td>
                <td>{{ $prodiLabel }}</td>
            </tr>
        @endif
    </table>

    <div class="addressee">
        <div>Yth.</div>
        <div>{{ $tujuanYth }}</div>
        @if (! empty($prodiLabel))
            <div>{{ $prodiLabel }}</div>
        @endif
    </div>

    <div class="greeting">Assalamualaikum warohmatullahi wa barakatuh</div>

    <p class="body-paragraph">
        Dengan ini Unit Penelitian dan Pengabdian Masyarakat (UPPM) menyampaikan terima kasih atas partisipasi aktif dari Bapak/Ibu Dosen yang telah mengirimkan proposal {{ $jenisTeksParagraf }}. Berdasarkan hasil review, maka dengan ini UPPM menyampaikan hasil keputusan Direktur Politeknik Indonusa Surakarta mengenai nama pengusul dan judul proposal yang disetujui untuk didanai. (Terlampir).
    </p>

    <p class="body-paragraph">
        Kami informasikan juga bahwa pendanaan proposal {{ $jenisSingkatParagraf }} ini meliputi: pendanaan riset/abdimas dan pendanaan publikasi (jurnal atau HKI, dll). Jadi, total dana yang diterima merupakan dana untuk keduanya, baik riset/abdimas maupun luaran publikasi. Adapun hasil akhir penilaian proposal yang diajukan ada 3 kategori, <strong>yaitu Lolos (L), Lolos Revisi (LR),</strong> dan <strong>Tidak Lolos (TL)</strong>. Bagi yang dinyatakan TL, diberikan waktu untuk melakukan revisi hingga tanggal {{ $tglBatasRevisiFormatted }} dan dikirim ke https://sippm.poltekindonusa.ac.id/. Jika tidak dilakukan revisi, hasil akhir menjadi TL. Demikian untuk diketahui dan dapat ditindaklanjuti. Atas perhatian dan kerja samanya, diucapkan terima kasih.
    </p>

    <div class="closing">Wassalamualaikum warohmatullahi wabarakatuh.</div>

    <table class="sig-table">
        <tr>
            <td>
                <div>Mengetahui,</div>
                <div>Direktur,</div>
                <div class="sig-space">
                    @if (! empty($direkturTtdBase64))
                        <img src="{{ $direkturTtdBase64 }}" alt="TTD Direktur">
                    @endif
                </div>
                <div class="name-underlined">{{ $p->nama_direktur }}</div>
                <div>NIDN {{ $p->nik_direktur ?: '-' }}</div>
            </td>
            <td>
                <div>&nbsp;</div>
                <div>Ketua UPPM,</div>
                <div class="sig-space">
                    @if (! empty($ketuaUppmTtdBase64))
                        <img src="{{ $ketuaUppmTtdBase64 }}" alt="TTD Ketua UPPM">
                    @endif
                </div>
                <div class="name-underlined">{{ $p->nama_ketua_uppm }}</div>
                <div>NIDN {{ $p->nik_ketua_uppm ?: '-' }}</div>
            </td>
        </tr>
    </table>

    {{-- HALAMAN 2: LAMPIRAN PROPOSAL LOLOS --}}
    <div class="page-break"></div>

    <div class="kop-wrapper">
        @if (! empty($kopSuratBase64))
            <img src="{{ $kopSuratBase64 }}" alt="Kop Surat Politeknik Indonusa Surakarta">
        @else
            <div style="font-weight: bold; font-size: 14pt;">POLITEKNIK INDONUSA SURAKARTA</div>
            <div style="border-top: 2pt solid #000; margin-top: 6px;"></div>
        @endif
    </div>

    <div class="lampiran-heading">{{ $lampiranHeading }}</div>

    <table class="lampiran-table">
        <thead>
            <tr>
                <th style="width: 6%;">No</th>
                <th style="width: 28%;">Nama Pengusul</th>
                <th style="width: 52%;">Judul Proposal</th>
                <th style="width: 14%;">Hasil Akhir</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($proposals as $idx => $item)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}.</td>
                    <td class="text-left">{{ $item['nama_pengusul'] }}</td>
                    <td class="text-left">{{ $item['judul'] }}</td>
                    <td class="text-center">{{ $item['hasil_akhir'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="text-center">Belum ada proposal lolos untuk kriteria ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
