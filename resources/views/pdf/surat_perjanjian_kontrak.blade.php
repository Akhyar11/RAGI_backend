<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Perjanjian Kontrak - {{ $kontrak->nomor_kontrak }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 43mm 16mm 18mm 16mm;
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
            line-height: 1.4;
        }
        .pdf-header {
            position: fixed;
            top: -35mm;
            left: 0;
            right: 0;
            height: 32mm;
            text-align: center;
        }
        .pdf-header img {
            width: 100%;
            height: auto;
            display: block;
            margin: 0 auto;
        }
        .center-bold {
            text-align: center;
            font-weight: bold;
        }
        .unit-header {
            text-align: center;
            font-weight: bold;
            font-size: 10.5pt;
            line-height: 1.3;
            margin-bottom: 12px;
        }
        .doc-title {
            text-align: center;
            font-weight: bold;
            font-size: 11pt;
            line-height: 1.35;
            margin-bottom: 14px;
        }
        .justify {
            text-align: justify;
        }
        .pasal-heading {
            text-align: center;
            font-weight: bold;
            margin-top: 12px;
            margin-bottom: 5px;
            page-break-after: avoid;
        }
        .pasal-title {
            text-align: center;
            font-weight: bold;
            margin: 6px 0;
        }
        ol.num-list {
            margin: 4px 0 6px 0;
            padding-left: 20px;
        }
        ol.num-list li {
            margin-bottom: 3px;
            text-align: justify;
        }
        ol.alpha-list {
            margin: 3px 0 4px 0;
            padding-left: 18px;
            list-style-type: lower-alpha;
        }
        table.kv-table {
            border-collapse: collapse;
            width: 100%;
            margin: 3px 0 5px 18px;
        }
        table.kv-table td {
            padding: 1px 0;
            vertical-align: top;
            font-size: 10.5pt;
        }
        .kv-lbl {
            width: 185px;
        }
        .kv-colon {
            width: 14px;
            text-align: center;
        }
        table.letter-list {
            border-collapse: collapse;
            width: 95%;
            margin: 3px 0 6px 18px;
        }
        table.letter-list td {
            padding: 1px 0;
            vertical-align: top;
        }
        .sig-block {
            margin-top: 14px;
            page-break-inside: avoid;
        }
        .date-right {
            text-align: right;
            margin-bottom: 8px;
            padding-right: 12%;
        }
        table.sig-two-col {
            width: 100%;
            border-collapse: collapse;
        }
        table.sig-two-col td {
            width: 50%;
            vertical-align: top;
            padding-left: 8px;
        }
        .sig-space {
            height: 62px;
        }
        .sig-space img {
            max-height: 58px;
            max-width: 150px;
        }
        .sig-name {
            font-weight: bold;
            text-decoration: underline;
        }
        .sig-center-dir {
            text-align: center;
            margin-top: 14px;
            page-break-inside: avoid;
        }
        .link-blue {
            color: #1d4ed8;
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="pdf-header">
        @if (! empty($kopSuratBase64))
            <img src="{{ $kopSuratBase64 }}" alt="Kop Surat Politeknik Indonusa Surakarta">
        @else
            <div style="font-weight: bold; font-size: 13pt;">POLITEKNIK INDONUSA SURAKARTA</div>
            <div style="border-top: 2pt solid #000; margin-top: 4px;"></div>
        @endif
    </div>

    <div class="unit-header">
        UNIT PENELITIAN DAN PENGABDIAN MASYARAKAT<br>
        POLITEKNIK INDONUSA SURAKARTA<br>
        Alamat: Jalan KH. Samanhudi No 31 Mangkuyudan Surakarta
    </div>

    <div class="doc-title">
        SURAT PERJANJIAN KONTRAK {{ $isPengabdian ? 'PENGABDIAN MASYARAKAT' : 'PENELITIAN' }}<br>
        Nomor: {{ $kontrak->nomor_kontrak }}
    </div>

    <p class="justify" style="margin: 0 0 6px 0;">
        Pada hari ini, <strong><u>{{ $hariTanggalKontrak }}</u></strong>., kami yang bertanda tangan di bawah ini:
    </p>

    <ol class="num-list">
        <li>
            <strong>{{ $pihakPertamaNama }},</strong> selaku Ketua Unit Penelitian dan Pengabdian Masyarakat (UPPM) untuk dan atas nama Politeknik Indonusa Surakarta, selanjutnya disebut <strong>PIHAK PERTAMA</strong>;
        </li>
        <li>
            <strong>{{ $ketuaNama }},</strong> selaku ketua {{ $kegiatanFrasa }}, selanjutnya disebut <strong>PIHAK KEDUA</strong>;
        </li>
    </ol>

    <p class="justify" style="margin: 6px 0 8px 0;">
        menyatakan bersepakat untuk membuat perjanjian kontrak pelaksanaan {{ $kegiatanFrasa }} hibah institusi tahun anggaran {{ $tahunAnggaran }} sebagai berikut.
    </p>

    <div class="pasal-heading">
        Pasal 1<br>
        Judul {{ $kegiatanJudul }}
    </div>
    <p class="justify" style="margin: 0 0 4px 0;">
        PIHAK PERTAMA dalam jabatannya tersebut di atas, memberikan penugasan kepada PIHAK KEDUA untuk melaksanakan {{ $kegiatanFrasa }} yang berjudul:
    </p>
    <div class="pasal-title">{{ $proposal->judul }}</div>

    <div class="pasal-heading">
        Pasal 2<br>
        Waktu dan Biaya Kegiatan
    </div>
    <ol class="num-list">
        <li>
            Waktu {{ $kegiatanFrasa }} adalah <strong>{{ $jangkaWaktu }}</strong>, terhitung tanggal {{ $tglMulaiFormatted }} hingga {{ $tglSelesaiFormatted }}.
        </li>
        <li>
            Biaya pelaksanaan {{ $kegiatanFrasa }} ini bersumber dari Politeknik Indonusa Surakarta Tahun Anggaran {{ $tahunAnggaran }} dengan nilai kontrak sebesar:
            <table class="kv-table">
                <tr>
                    <td class="kv-lbl">a. {{ $labelDanaUtama }}</td>
                    <td class="kv-colon">:</td>
                    <td><strong>Rp. {{ $danaUtamaFormatted }}</strong></td>
                </tr>
                <tr>
                    <td class="kv-lbl">b. Dana Publikasi</td>
                    <td class="kv-colon">:</td>
                    <td>{{ $danaPublikasi > 0 ? 'Rp. ' . $danaPublikasiFormatted : '' }}</td>
                </tr>
                <tr>
                    <td class="kv-lbl">c. Dana HKI</td>
                    <td class="kv-colon">:</td>
                    <td>{{ $danaHki > 0 ? 'Rp. ' . $danaHkiFormatted : '' }}</td>
                </tr>
                <tr>
                    <td class="kv-lbl">d. Dana Mitra</td>
                    <td class="kv-colon">:</td>
                    <td>{{ $danaMitra > 0 ? 'Rp. ' . $danaMitraFormatted : '' }}</td>
                </tr>
            </table>
        </li>
    </ol>

    <div class="pasal-heading">
        Pasal 3<br>
        Personalia {{ $kegiatanJudul }}
    </div>
    <p style="margin: 2px 0;">Susunan personalia {{ $kegiatanFrasa }} ini sebagai berikut.</p>
    <table class="kv-table" style="margin-left: 6px;">
        <tr>
            <td class="kv-lbl">1. Ketua Pelaksana</td>
            <td class="kv-colon">:</td>
            <td>{{ $ketuaNama }}</td>
        </tr>
        <tr>
            <td class="kv-lbl">2. Anggota Dosen</td>
            <td class="kv-colon">:</td>
            <td>
                @if (count($anggotaDosen) > 0)
                    @foreach ($anggotaDosen as $idx => $namaDosen)
                        <div>{{ $idx + 1 }}. {{ $namaDosen }}</div>
                    @endforeach
                @else
                    -
                @endif
            </td>
        </tr>
        <tr>
            <td class="kv-lbl"><strong>3.</strong> Anggota Mahasiswa</td>
            <td class="kv-colon">:</td>
            <td>
                @if (count($anggotaMahasiswa) > 0)
                    @foreach ($anggotaMahasiswa as $idx => $namaMhs)
                        <div>@if (count($anggotaMahasiswa) > 1){{ $idx + 1 }}. @endif{{ $namaMhs }}</div>
                    @endforeach
                @else
                    -
                @endif
            </td>
        </tr>
    </table>

    <div class="pasal-heading">
        Pasal 4<br>
        Jenis Pendanaan
    </div>
    <p class="justify" style="margin: 2px 0 4px 0;">
        Bantuan dana hibah Politeknik Indonusa Surakarta melalui Unit Penelitian dan Pengabdian Masyarakat (UPPM) sebesar <strong>Rp. {{ $totalDanaFormatted }}</strong> yang terdiri atas pendanaan:
    </p>
    <table class="kv-table" style="margin-left: 12px;">
        <tr>
            <td class="kv-lbl">1. {{ $labelDanaUtama }}</td>
            <td class="kv-colon">:</td>
            <td><strong>Rp. {{ $danaUtamaFormatted }}</strong></td>
        </tr>
        <tr>
            <td class="kv-lbl">2. Dana publikasi artikel</td>
            <td class="kv-colon">:</td>
            <td>{{ $danaPublikasi > 0 ? 'Rp. ' . $danaPublikasiFormatted : '' }}</td>
        </tr>
        <tr>
            <td class="kv-lbl">3. Dana HKI</td>
            <td class="kv-colon">:</td>
            <td>{{ $danaHki > 0 ? 'Rp. ' . $danaHkiFormatted : '' }}</td>
        </tr>
        <tr>
            <td class="kv-lbl">4. Dana mitra</td>
            <td class="kv-colon">:</td>
            <td>{{ $danaMitra > 0 ? 'Rp. ' . $danaMitraFormatted : '' }}</td>
        </tr>
    </table>
    <p class="justify" style="margin: 6px 0;">
        Dana publikasi yang dimaksud dalam nomor 2 di atas adalah publikasi pada <strong>{{ $isPengabdian ? 'jurnal nasional khusus pengabdian masyarakat' : 'jurnal nasional terakreditasi / jurnal internasional' }}</strong>.
    </p>

    <div class="pasal-heading">
        Pasal 5<br>
        Cara Pembayaran
    </div>
    <p class="justify" style="margin: 2px 0 4px 0;">
        Pemberian bantuan dana melalui UPPM Politeknik Indonusa Surakarta untuk kegiatan sebagaimana dimaksud pada pasal 4 dengan ketentuan sebagai berikut.
    </p>
    <ol class="num-list">
        <li>
            Pembayaran Tahap Pertama sebesar 70% dari {{ strtolower($labelDanaUtama) }} yaitu 70% x Rp. {{ $danaUtamaFormatted }} = Rp.{{ $danaTahap1Formatted }} ({{ $danaTahap1Terbilang }})
        </li>
        <li>
            Pembayaran Tahap Kedua meliputi:
            <ol class="alpha-list">
                <li>sebesar 30% dari {{ strtolower($labelDanaUtama) }} yaitu 30% x Rp. {{ $danaUtamaFormatted }} = Rp.{{ $danaTahap2Formatted }} ({{ $danaTahap2Terbilang }})</li>
                <li>dana publikasi pada {{ $isPengabdian ? 'jurnal nasional khusus pengabdian masyarakat' : 'jurnal ilmiah' }} dibayarkan melalui mekanisme jika sudah publish atau terbit LoA melalui jalur reguler secara at cost.</li>
            </ol>
        </li>
    </ol>
    <p class="justify" style="margin: 4px 0;">
        Pembayaran tahap kedua dibayarkan setelah PIHAK KEDUA menyerahkan laporan akhir hasil {{ $kegiatanFrasa }}, melaksanakan seminar hasil, dan mempublikasikan artikel sebagai luaran kegiatan {{ $kegiatanFrasa }} di {{ $isPengabdian ? 'jurnal nasional khusus pengabdian masyarakat' : 'jurnal ilmiah' }}.
    </p>

    <div class="pasal-heading">
        Pasal 6<br>
        Keaslian Judul {{ $kegiatanJudul }} dan Ketidakterikatan dengan Pihak Lain
    </div>
    <ol class="num-list">
        <li>PIHAK KEDUA bertanggung jawab atas keaslian judul {{ $kegiatanFrasa }} sebagaimana disebutkan dalam pasal 1 Surat Perjanjian Kontrak {{ $kegiatanJudul }} ini (bukan duplikat/jiplakan/plagiat) dari pelaksanaan orang lain.</li>
        <li>PIHAK KEDUA menjamin bahwa judul {{ $kegiatanFrasa }} tersebut bebas dari ikatan dengan pihak lain atau tidak sedang didanai oleh pihak lain.</li>
        <li>PIHAK KEDUA menjamin bahwa judul {{ $kegiatanFrasa }} tersebut bukan merupakan {{ $kegiatanFrasa }} yang SEDANG ATAU SUDAH selesai dikerjakan, baik didanai oleh pihak lain maupun oleh sendiri.</li>
        <li>PIHAK PERTAMA tidak bertanggungjawab terhadap tindakan plagiat yang dilakukan oleh PIHAK KEDUA.</li>
        <li>Apabila di kemudian hari diketahui ketidakbenaran pernyataan ini, maka kontrak {{ $kegiatanFrasa }} <strong>DINYATAKAN BATAL</strong>, dan <strong>PIHAK KEDUA wajib</strong> mengembalikan dana yang telah diterima kepada Politeknik Indonusa Surakarta.</li>
    </ol>

    <div class="pasal-heading">
        Pasal 7<br>
        Monitoring dan Evaluasi {{ $kegiatanJudul }}
    </div>
    <ol class="num-list">
        <li>
            PIHAK PERTAMA berhak untuk:
            <ol class="alpha-list">
                <li>Melakukan pengawasan administrasi, monitoring, dan evaluasi terhadap pelaksanaan {{ $kegiatanFrasa }}.</li>
                <li>Memberikan sanksi jika dalam pelaksanaan {{ $kegiatanFrasa }} terjadi pelanggaran terhadap isi perjanjian oleh pelaksana.</li>
                <li>Bentuk sanksi disesuaikan dengan tingkat pelanggaran yang dilakukan.</li>
            </ol>
        </li>
        <li>Pemantauan kemajuan {{ $kegiatanFrasa }} dikoordinasikan oleh PIHAK PERTAMA.</li>
        <li>Pelaksanaan kemajuan {{ $kegiatanFrasa }} dijadwalkan pada minggu kelima setelah Kontrak {{ $kegiatanJudul }} ditandatangani, yaitu pada bulan {{ $bulanMonev }}.</li>
    </ol>

    <div class="pasal-heading">
        Pasal 8<br>
        Seminar Hasil {{ $kegiatanJudul }}
    </div>
    <ol class="num-list">
        <li>Penyelenggaraan Seminar Hasil {{ $kegiatanJudul }} menjadi tanggung jawab PIHAK PERTAMA dan <strong>wajib</strong> diikuti oleh PIHAK KEDUA.</li>
        <li>Jika PIHAK KEDUA berhalangan hadir dalam seminar hasil {{ $kegiatanFrasa }} yang diselenggarakan oleh PIHAK PERTAMA, maka PIHAK KEDUA WAJIB melaksanakan seminar hasil dengan diwakilkan anggota atau melakukan pada jadwal dan biaya tersendiri.</li>
        <li>Seminar hasil dilaksanakan pada minggu pertama bulan {{ $bulanSeminar }}.</li>
    </ol>

    <div class="pasal-heading">
        Pasal 9<br>
        Laporan Akhir {{ $kegiatanJudul }}
    </div>
    <ol class="num-list">
        <li>PIHAK KEDUA wajib mengirimkan laporan akhir hasil {{ $kegiatanFrasa }} kepada PIHAK PERTAMA yang telah ditandatangani lengkap pada lembar pengesahan, paling lambat akhir bulan {{ $bulanLaporanAkhir }} dalam bentuk softfile ke website: <span class="link-blue">sippm.poltekindonusa.ac.id</span></li>
        <li>
            Berkas-berkas pendukung Laporan Akhir meliputi:
            <table class="letter-list">
                <tr><td style="width: 24px;">(a)</td><td>File Laporan Akhir Hasil {{ $kegiatanJudul }} yang telah diberi pengesahan</td></tr>
                <tr><td>(b)</td><td>File Laporan Penggunaan Dana</td></tr>
                <tr><td>(c)</td><td>File Artikel publikasi di jurnal ilmiah</td></tr>
                <tr><td>(d)</td><td>Scan publikasi di media massa (jika ada)</td></tr>
                <tr><td>(e)</td><td>Scan dokumen HKI (jika ada)</td></tr>
            </table>
        </li>
        <li>Artikel sebagai luaran hasil {{ $kegiatanFrasa }} diserahkan dalam bentuk pdf disertai URL jurnal yang dituju sebagai publikasi dan diunggah ke <span class="link-blue">sippm.poltekindonusa.ac.id</span></li>
        <li>yang selanjutnya diunggah ke SIMPEG sebagai Kinerja {{ $kegiatanJudul }} oleh PIHAK PERTAMA.</li>
        <li>Softcopy sertifikat HKI diserahkan atau diunggah di <span class="link-blue">sippm.poltekindonusa.ac.id</span></li>
        <li>yang selanjutnya diunggah ke SIMPEG sebagai Kinerja {{ $kegiatanJudul }} oleh PIHAK PERTAMA</li>
        <li>Format laporan akhir hasil {{ $kegiatanFrasa }} mengacu pada ketentuan yang telah ditetapkan oleh UPPM pada tahun pelaksanaan.</li>
    </ol>

    <div class="pasal-heading">
        Pasal 10<br>
        Hak Kepemilikan Atas Barang/Peralatan {{ $kegiatanJudul }}
    </div>
    <p class="justify" style="margin: 2px 0 4px 0;">
        Segala barang atau alat yang dihasilkan atas biaya {{ $kegiatanFrasa }} menjadi hak pelaksana yang bersangkutan (sesuai kerjasama kegiatan {{ $kegiatanFrasa }} yang berlangsung). Pengaturan kepemilikannya sebagai berikut.
    </p>
    <ol class="num-list">
        <li>Barang atau alat berupa alat perekam, akses internet, dan sejenisnya pada dasarnya tidak dianggarkan dalam biaya {{ $kegiatanFrasa }} selama masih dapat menggunakan fasilitas UPPM Politeknik Indonusa Surakarta.</li>
        <li>Kamera, alat perekam, flashdisk, dan semacamnya yang dapat dipakai ulang, buku, jurnal, CD, VCD, DVD, dan sejenisnya yang merupakan <em>software</em>, program, alat atau referensi {{ $kegiatanFrasa }} yang didapatkan (dibeli) dari anggaran {{ $kegiatanFrasa }} menjadi milik pelaksana kegiatan.</li>
        <li><em>Software</em> dan/atau <em>Hardware</em> yang merupakan hasil {{ $kegiatanFrasa }} harus disertakan dalam Laporan Akhir dan merupakan bagian yang tak terpisahkan dari pekerjaan {{ $kegiatanFrasa }}.</li>
    </ol>

    <div class="pasal-heading">
        Pasal 11<br>
        Sanksi
    </div>
    <p class="justify" style="margin: 2px 0 4px 0;">
        Segala kelalaian baik disengaja maupun tidak, sehingga menyebabkan keterlambatan menyerahkan laporan akhir hasil {{ $kegiatanFrasa }} dan belum terpenuhi luaran yang dijanjikan dalam proposal (artikel dan atau HKI) sampai dengan batas waktu dalam pasal 8 yang telah ditentukan akan mendapatkan sanksi sebagai berikut.
    </p>
    <ol class="num-list">
        <li>Tidak diperbolehkan mengajukan usulan {{ $kegiatanFrasa }} reguler pada periode tahun anggaran berikutnya bagi ketua maupun anggota.</li>
        <li>PIHAK KEDUA diberi kesempatan perpanjangan waktu selama dua (2) minggu sampai tanggal <strong>{{ $tglPerpanjanganFormatted }}</strong> untuk menyelesaikan dan menyerahkan laporan akhir dan luaran ke PIHAK PERTAMA.</li>
        <li>Jika setelah masa perpanjangan tersebut PIHAK KEDUA tidak dapat menyelesaikan {{ $kegiatanFrasa }}, PIHAK KEDUA diwajibkan mengembalikan dana yang sudah diterima kepada Politeknik Indonusa Surakarta melalui UPPM Politeknik Indonusa Surakarta secara tunai.</li>
    </ol>

    <div class="pasal-heading">
        Pasal 12<br>
        Penutup
    </div>
    <p class="justify" style="margin: 2px 0 12px 0;">
        Perjanjian ini berlaku sejak ditandatangani dan disetujui oleh PIHAK PERTAMA dan PIHAK KEDUA.
    </p>

    <div class="sig-block">
        <div class="date-right">Surakarta, {{ $tglKontrakFormatted }}</div>
        <table class="sig-two-col">
            <tr>
                <td>
                    <div>PIHAK PERTAMA,</div>
                    <div class="sig-space">
                        @if (! empty($pihakPertamaTtdBase64))
                            <img src="{{ $pihakPertamaTtdBase64 }}" alt="TTD Pihak Pertama">
                        @endif
                    </div>
                    <div class="sig-name">{{ $pihakPertamaNama }}</div>
                    <div>NIDN. {{ $pihakPertamaNidn ?: '-' }}</div>
                </td>
                <td>
                    <div>PIHAK KEDUA,</div>
                    <div class="sig-space">
                        @if (! empty($ketuaTtdBase64))
                            <img src="{{ $ketuaTtdBase64 }}" alt="TTD Pihak Kedua">
                        @endif
                    </div>
                    <div class="sig-name">{{ $ketuaNama }}</div>
                    <div>NIDN. {{ $ketuaNidn ?: '-' }}</div>
                </td>
            </tr>
        </table>

        <div class="sig-center-dir">
            <div>Menyetujui,</div>
            <div>Direktur Politeknik Indonusa Surakarta</div>
            <div class="sig-space" style="margin: 0 auto;">
                @if (! empty($direkturTtdBase64))
                    <img src="{{ $direkturTtdBase64 }}" alt="TTD Direktur">
                @endif
            </div>
            <div class="sig-name">{{ $direkturNama }}</div>
            <div>NIDN. {{ $direkturNidn ?: '-' }}</div>
        </div>
    </div>
</body>
</html>
