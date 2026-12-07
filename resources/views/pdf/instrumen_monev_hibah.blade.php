<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Instrumen Monitoring dan Evaluasi - {{ $proposal->kode_proposal ?? $proposal->id }}</title>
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
            line-height: 1.4;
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
            min-height: 54px;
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
        .title-sub {
            font-weight: normal;
            font-size: 10.5pt;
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
        table.monev-list {
            width: 100%;
            border-collapse: collapse;
            font-size: 10.5pt;
        }
        table.monev-list > tbody > tr > td {
            padding: 2.5px 0;
            vertical-align: top;
        }
        .num-col {
            width: 24px;
            text-align: left;
        }
        .lbl-col {
            width: 175px;
        }
        .colon-col {
            width: 14px;
            text-align: center;
        }
        .opt-row {
            margin: 1px 0 1px 4px;
        }
        .sub-opt {
            margin: 1px 0 1px 18px;
        }
        .strike {
            text-decoration: line-through;
        }
        .selected-opt {
            font-weight: bold;
        }
        table.inner-table {
            width: 96%;
            border-collapse: collapse;
            margin: 5px 0 6px 0;
            font-size: 10pt;
        }
        table.inner-table th,
        table.inner-table td {
            border: 0.8pt solid #000000;
            padding: 4px 7px;
            vertical-align: middle;
        }
        table.inner-table th {
            font-weight: normal;
            text-align: center;
        }
        .text-center {
            text-align: center;
        }
        .justify {
            text-align: justify;
        }
        .sig-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 18px;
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
        }
        .sig-space img {
            max-height: 58px;
            max-width: 140px;
        }
    </style>
</head>
<body>
    {{-- KOP SURAT & DOKUMEN KONTROL SERAGAM DOKUMEN UPPM LAINNYA --}}
    <div class="doc-control-wrap">
        <table class="doc-control">
            <tr><td class="dc-lbl">No. Dokumen</td><td class="dc-val">: F-INDO-PPM-14</td></tr>
            <tr><td class="dc-lbl">No. Revisi</td><td class="dc-val">: 01</td></tr>
            <tr><td class="dc-lbl">Tanggal Revisi</td><td class="dc-val">: -</td></tr>
            <tr><td class="dc-lbl">Tanggal Berlaku</td><td class="dc-val">: 23 Juli 2024</td></tr>
            <tr><td class="dc-lbl">Halaman</td><td class="dc-val">: 1</td></tr>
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
            INSTRUMEN MONITORING DAN EVALUASI<br>
            KEGIATAN PENELITIAN DAN PENGABDIAN MASYARAKAT<br>
            POLITEKNIK INDONUSA SURAKARTA<br>
            <span class="title-sub">Tahun {{ $tahunAnggaran }}</span>
        </div>
        <div class="stamp-float">
            <div class="controlled-box">
                <div class="controlled-top">POLITEKNIK INDONUSA<br>SURAKARTA</div>
                <div class="controlled-bottom">CONTROLLED</div>
            </div>
        </div>
    </div>

    <table class="monev-list">
        <tbody>
            <tr>
                <td class="num-col">1.</td>
                <td colspan="3">
                    Program Penelitian dan Pengabdian kepada Masyarakat:
                    <div class="opt-row {{ $isPengabdian ? 'strike' : 'selected-opt' }}">
                        (a) Program Penelitian Hibah Internal
                    </div>
                    <div class="opt-row {{ $isPengabdian ? 'selected-opt' : 'strike' }}">
                        (b) Program Pengabdian kepada Masyarakat Hibah Internal
                    </div>
                </td>
            </tr>
            <tr>
                <td class="num-col">2.</td>
                <td class="lbl-col">Waktu Pelaksanaan</td>
                <td class="colon-col">:</td>
                <td>{{ $waktuPelaksanaanFormatted }}</td>
            </tr>
            <tr>
                <td class="num-col">3.</td>
                <td class="lbl-col">Ketua Pelaksana</td>
                <td class="colon-col">:</td>
                <td>{{ $ketuaNama }}</td>
            </tr>
            <tr>
                <td class="num-col">4.</td>
                <td class="lbl-col">Program Studi</td>
                <td class="colon-col">:</td>
                <td>{{ $prodiNama }}</td>
            </tr>
            <tr>
                <td class="num-col">5.</td>
                <td class="lbl-col">Bidang keahlian</td>
                <td class="colon-col">:</td>
                <td>{{ $m->bidang_keahlian ?: ($proposal->rumpun_ilmu ?: '-') }}</td>
            </tr>
            <tr>
                <td class="num-col">6.</td>
                <td colspan="3">
                    Judul {{ $kegiatanLabel }}:
                    <div style="margin: 2px 0 4px 0;">{{ $proposal->judul }}</div>
                </td>
            </tr>
            <tr>
                <td class="num-col">7.</td>
                <td colspan="3">
                    Biaya {{ $kegiatanLabel }}
                    <table class="inner-table">
                        <thead>
                            <tr>
                                <th style="width: 12%;">No.</th>
                                <th style="width: 44%;">Biaya yang Diusulkan</th>
                                <th style="width: 44%;">Biaya yang Disetujui</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="text-center">1</td>
                                <td class="text-center">Rp. {{ number_format((float) $proposal->anggaran_diajukan, 0, ',', '.') }}</td>
                                <td class="text-center">Rp. {{ number_format((float) ($kontrak->dana_disetujui ?: $proposal->anggaran_disetujui ?: $proposal->anggaran_diajukan), 0, ',', '.') }}</td>
                            </tr>
                        </tbody>
                    </table>
                </td>
            </tr>
            <tr>
                <td class="num-col">8.</td>
                <td colspan="3">
                    Lokasi {{ $kegiatanLabel }}:
                    <div class="opt-row {{ $m->lokasi_jenis === 'laboratorium' ? 'selected-opt' : '' }}">(a) Laboratorium</div>
                    <div class="opt-row {{ $m->lokasi_jenis === 'lapangan' ? 'selected-opt' : '' }}">(b) Lapangan</div>
                    <div class="opt-row {{ $m->lokasi_jenis === 'lainnya' ? 'selected-opt' : '' }}">
                        (c) Lainnya (Sebutkan): {{ $m->lokasi_lainnya ?: '-' }}
                    </div>
                    <div style="margin-top: 3px;">Nama dan alamat lokasi {{ strtolower($kegiatanLabel) }}:</div>
                    <div style="margin-bottom: 4px;">{{ $lokasiAlamat }}</div>
                </td>
            </tr>
            <tr>
                <td class="num-col">9.</td>
                <td colspan="3">
                    Cara Pemantauan:
                    <div class="opt-row {{ $m->cara_pemantauan === 'kunjungan_laboratorium' ? 'selected-opt' : '' }}">(a) Kunjungan laboratorium</div>
                    <div class="opt-row {{ $m->cara_pemantauan === 'peninjauan_lapangan' ? 'selected-opt' : '' }}">(b) Peninjauan lapangan</div>
                    <div class="opt-row {{ $m->cara_pemantauan === 'wawancara' ? 'selected-opt' : '' }}">(c) Wawancara</div>
                    <div class="opt-row {{ $m->cara_pemantauan === 'lainnya' ? 'selected-opt' : '' }}">
                        (d) Lainnya (sebutkan) : {{ $m->cara_pemantauan_lainnya ?: '…………………………' }}
                    </div>
                </td>
            </tr>
            <tr>
                <td class="num-col">10.</td>
                <td colspan="3">
                    Pelaksanaan {{ $kegiatanLabel }}:
                    <div>Tanggal dimulai : {{ $tglMulaiFormatted }}</div>
                    <div>Tanggal selesai : {{ $tglSelesaiFormatted }}</div>
                </td>
            </tr>
            <tr>
                <td class="num-col">11.</td>
                <td colspan="3">
                    Capaian tahapan {{ $kegiatanLabel }}:
                    <div class="opt-row">(a) Menurut Saudara, telah berada pada tahap berapa {{ strtolower($kegiatanLabel) }} Saudara saat ini?</div>
                    <div class="sub-opt {{ $m->capaian_tahapan === 'persiapan' ? 'selected-opt' : '' }}">(i) Tahap persiapan</div>
                    <div class="sub-opt {{ $m->capaian_tahapan === 'pelaksanaan' ? 'selected-opt' : '' }}">(ii) Tahap pelaksanaan {{ strtolower($kegiatanLabel) }}</div>
                    <div class="sub-opt {{ $m->capaian_tahapan === 'pengolahan_data' ? 'selected-opt' : '' }}">(iii) Tahap pengolahan/analisis data</div>
                    <div class="sub-opt {{ $m->capaian_tahapan === 'penulisan_laporan' ? 'selected-opt' : '' }}">(iv) Tahap penulisan laporan</div>
                    <div class="opt-row">(b) Menurut Saudara, saat ini sudah tercapai berapa % {{ strtolower($kegiatanLabel) }} Saudara?</div>
                    <div class="sub-opt">Jawab: <strong>{{ (int) $m->persentase_capaian }}%</strong></div>
                </td>
            </tr>
            <tr>
                <td class="num-col">12.</td>
                <td colspan="3">
                    Kesesuaian Pelaksanaan {{ $kegiatanLabel }}:
                    <div class="opt-row">
                        (a) Waktu {{ strtolower($kegiatanLabel) }}:
                        <span class="{{ $m->kesesuaian_waktu ? '' : 'strike' }}">sesuai</span> /
                        <span class="{{ $m->kesesuaian_waktu ? 'strike' : '' }}">tidak sesuai</span>
                        Jika tidak sesuai, uraikan alasannya:
                    </div>
                    <div class="sub-opt {{ $m->alasan_tidak_sesuai === 'pencairan_terlambat' ? 'selected-opt' : '' }}">(i) Pencairan dana terlambat</div>
                    <div class="sub-opt {{ $m->alasan_tidak_sesuai === 'pemesanan_lama' ? 'selected-opt' : '' }}">(ii) Pemesanan bahan dan atau alat lama</div>
                    <div class="sub-opt {{ $m->alasan_tidak_sesuai === 'sumber_data' ? 'selected-opt' : '' }}">(iii) Sumber data/informasi sudah didapat/diakses</div>
                    <div class="sub-opt {{ $m->alasan_tidak_sesuai === 'lainnya' ? 'selected-opt' : '' }}">
                        (iv) Lainnya (sebutkan): {{ $m->alasan_lainnya ?: '………………………………' }}
                    </div>
                </td>
            </tr>
            <tr>
                <td class="num-col">13.</td>
                <td colspan="3">
                    Pelaksanaan kerja sama dengan instansi lain:
                    <table class="inner-table">
                        <thead>
                            <tr>
                                <th style="width: 10%;">No</th>
                                <th style="width: 48%;">Nama dan Alamat Instansi</th>
                                <th style="width: 42%;">Bentuk Kerja Sama</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($mitraList as $idx => $mitra)
                                <tr>
                                    <td class="text-center">{{ $idx + 1 }}.</td>
                                    <td>{{ $mitra->nama_mitra }}{{ $mitra->alamat_mitra ? ', ' . $mitra->alamat_mitra : '' }}</td>
                                    <td>{{ $mitra->bidang_masalah ?: ('Mitra ' . $kegiatanLabel) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td class="text-center">1.</td>
                                    <td>{{ $proposal->tempat_pengabdian ?: '-' }}</td>
                                    <td>Mitra {{ $kegiatanLabel }}</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </td>
            </tr>
            <tr>
                <td class="num-col">14.</td>
                <td colspan="3">
                    Publikasi hasil {{ $kegiatanLabel }}:
                    <span class="{{ $m->publikasi_ada ? '' : 'strike' }}">ada</span> /
                    <span class="{{ $m->publikasi_ada ? 'strike' : '' }}">tidak ada</span>
                    <div>Judul artikel : {{ $m->judul_artikel ?: $proposal->judul }}</div>
                    <div class="opt-row">(a) Jurnal : {{ $m->nama_jurnal ?: '' }}</div>
                    <div class="opt-row">(b) Prosiding : {{ $m->nama_prosiding ?: '' }}</div>
                    <div class="opt-row">(c) Tanggal publikasi : {{ $tglPublikasiFormatted }}</div>
                </td>
            </tr>
            <tr>
                <td class="num-col">15.</td>
                <td colspan="3">
                    Potensi HKI:
                    <div class="opt-row {{ $m->potensi_hki === 'hak_cipta' ? 'selected-opt' : '' }}">(a) Hak Cipta</div>
                    <div class="opt-row {{ $m->potensi_hki === 'hak_paten' ? 'selected-opt' : '' }}">(b) Hak Paten</div>
                    <div class="opt-row {{ $m->potensi_hki === 'tidak_ada' ? 'selected-opt' : '' }}">(c) Tidak ada</div>
                </td>
            </tr>
            <tr>
                <td class="num-col">16.</td>
                <td colspan="3">
                    Hasil {{ $kegiatanLabel }} sebagai bahan ajar:
                    <div class="opt-row {{ $m->status_bahan_ajar === 'direncanakan' ? 'selected-opt' : '' }}">(a) Ya, direncanakan</div>
                    <div class="opt-row {{ $m->status_bahan_ajar === 'digunakan' ? 'selected-opt' : '' }}">(b) Ya, telah digunakan</div>
                    <div class="opt-row {{ $m->status_bahan_ajar === 'tidak_ada' ? 'selected-opt' : '' }}">(c) Tidak ada</div>
                </td>
            </tr>
            <tr>
                <td class="num-col">17.</td>
                <td colspan="3">
                    Penilaian umum:
                    <div class="justify" style="margin-top: 2px;">
                        {{ $penilaianUmum }}
                    </div>
                </td>
            </tr>
        </tbody>
    </table>

    <table class="sig-table">
        <tr>
            <td class="sig-left"></td>
            <td class="sig-right">
                <div>Surakarta, {{ $tglMonevFormatted }}</div>
                <div>Pemonev,</div>
                <div class="sig-space">
                    @if (! empty($pemonevTtdBase64))
                        <img src="{{ $pemonevTtdBase64 }}" alt="TTD Pemonev">
                    @endif
                </div>
                <div>({{ $pemonevNama }})</div>
            </td>
        </tr>
    </table>
</body>
</html>
