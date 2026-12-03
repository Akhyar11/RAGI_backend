<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judul }} - {{ $kelas->kode_kelas }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', 'Helvetica', sans-serif;
            font-size: 8.5pt;
            color: #111827;
            margin: 0;
        }
        h1 { font-size: 14pt; margin: 0 0 1.5mm 0; text-align: center; text-transform: uppercase; }
        .subtitle { text-align: center; font-size: 8pt; color: #4b5563; margin-bottom: 5mm; }
        .info-table { width: 100%; border-collapse: collapse; margin-bottom: 4mm; }
        .info-table td { padding: 1.5mm 2mm; border: 1px solid #d1d5db; vertical-align: top; }
        .info-table .label { width: 22%; background: #f3f4f6; font-weight: bold; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 2mm; }
        table.data th, table.data td { border: 1px solid #9ca3af; padding: 1.5mm 2mm; text-align: left; vertical-align: top; }
        table.data th { background: #f3f4f6; font-size: 7.5pt; text-transform: uppercase; text-align: center; }
        table.data td.center { text-align: center; }
        .footer { margin-top: 6mm; font-size: 7.5pt; color: #4b5563; border-top: 1px solid #d1d5db; padding-top: 2mm; }
        .signature { margin-top: 8mm; text-align: right; font-size: 8.5pt; }
        .signature .name { margin-top: 12mm; font-weight: bold; text-decoration: underline; }
    </style>
</head>
<body>
    <h1>{{ $judul }}</h1>
    <div class="subtitle">Berita Acara Perkuliahan (BAP) &mdash; Sistem Informasi Terpadu Kampus</div>

    <table class="info-table">
        <tr>
            <td class="label">Kode / Nama Kelas</td>
            <td>{{ $kelas->kode_kelas }} &mdash; {{ $kelas->nama_kelas }}</td>
            <td class="label">Program Studi</td>
            <td>{{ $kelas->programStudi?->nama ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Mata Kuliah</td>
            <td>{{ $kelas->mataKuliah?->nama ?? '-' }} ({{ $kelas->mataKuliah?->kode_mk ?? '-' }}, {{ $kelas->mataKuliah?->total_sks ?? '-' }} SKS)</td>
            <td class="label">Tahun Akademik</td>
            <td>{{ $kelas->tahunAkademik?->nama ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Dosen Pengampu</td>
            <td>{{ $dosenPengampu ?: '-' }}</td>
            <td class="label">Ruang / Jadwal</td>
            <td>{{ $kelas->ruangan?->nama ?? '-' }} ({{ $kelas->hari ?? '-' }} {{ $kelas->jam_mulai ? substr($kelas->jam_mulai, 0, 5) : '' }})</td>
        </tr>
        @if(!empty($kelasGabungan))
        <tr>
            <td class="label">Kelas Gabungan</td>
            <td colspan="3">
                <strong>{{ $kelasGabungan['kode_grup'] }} &mdash; {{ $kelasGabungan['nama_grup'] }}</strong>:
                {{ collect($kelasGabungan['siblings'])->pluck('kode_kelas')->implode(', ') }}
            </td>
        </tr>
        @endif
    </table>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 5%;">Ke</th>
                <th style="width: 12%;">Tanggal</th>
                <th style="width: 11%;">Waktu</th>
                <th style="width: 31%;">Materi / Pokok Bahasan</th>
                <th style="width: 13%;">Kegiatan / Mode</th>
                <th style="width: 12%;">Ruangan</th>
                <th style="width: 8%;">Hadir</th>
                <th style="width: 8%;">Paraf</th>
            </tr>
        </thead>
        <tbody>
        @forelse ($pertemuans as $row)
            <tr>
                <td class="center">{{ $row['pertemuan_ke'] }}</td>
                <td class="center">{{ $row['tanggal'] }}</td>
                <td class="center">{{ $row['waktu'] }}</td>
                <td>
                    <strong>{{ $row['materi'] ?: '-' }}</strong>
                    @if(!empty($row['catatan']))
                        <br><span style="color:#4b5563;font-size:7.5pt;">{{ $row['catatan'] }}</span>
                    @endif
                </td>
                <td class="center">{{ $row['jenis_kegiatan'] }}<br>({{ $row['mode_presensi'] }})</td>
                <td>{{ $row['ruangan'] }}</td>
                <td class="center">{{ $row['hadir_count'] }}/{{ $row['total_absen_count'] }}</td>
                <td class="center">{{ $row['status_label'] }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="8" class="center">Belum ada catatan pertemuan / jurnal perkuliahan.</td>
            </tr>
        @endforelse
        </tbody>
    </table>

    <div class="signature">
        <div>Dicetak pada {{ $tanggalCetak }}</div>
        <div>Dosen Pengampu Utama,</div>
        <div class="name">{{ $dosenUtama ?: '_________________________' }}</div>
    </div>

    <div class="footer">
        Dokumen Berita Acara Perkuliahan resmi dihasilkan dari catatan realisasi pertemuan pada database SIAKAD/LMS.
    </div>
</body>
</html>
