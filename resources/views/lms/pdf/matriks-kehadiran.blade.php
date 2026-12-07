<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judul }} - {{ $kelas->kode_kelas }}</title>
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body {
            font-family: 'DejaVu Sans', 'Helvetica', sans-serif;
            font-size: 7.5pt;
            color: #111827;
            margin: 0;
        }
        h1 { font-size: 13pt; margin: 0 0 1mm 0; text-align: center; text-transform: uppercase; }
        .subtitle { text-align: center; font-size: 7.5pt; color: #4b5563; margin-bottom: 4mm; }
        .info-table { width: 100%; border-collapse: collapse; margin-bottom: 3.5mm; }
        .info-table td { padding: 1mm 2mm; border: 1px solid #d1d5db; }
        .info-table .label { width: 16%; background: #f3f4f6; font-weight: bold; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th, table.data td { border: 1px solid #9ca3af; padding: 1mm 1.2mm; }
        table.data th { background: #f3f4f6; font-size: 7pt; text-align: center; }
        table.data td.center { text-align: center; }
        .ok { color: #166534; font-weight: bold; }
        .no { color: #b91c1c; font-weight: bold; }
        .legend { margin-top: 3mm; font-size: 7pt; color: #4b5563; }
    </style>
</head>
<body>
    <h1>{{ $judul }}</h1>
    <div class="subtitle">Matriks Kehadiran P1&ndash;P{{ count($pertemuanCols) }} &mdash; {{ $kelas->kode_kelas }} ({{ $kelas->mataKuliah?->nama ?? '-' }})</div>

    <table class="info-table">
        <tr>
            <td class="label">Program Studi</td>
            <td>{{ $kelas->programStudi?->nama ?? '-' }}</td>
            <td class="label">Tahun Akademik</td>
            <td>{{ $kelas->tahunAkademik?->nama ?? '-' }}</td>
            <td class="label">Batas Min. Ujian</td>
            <td>{{ $batasMinHadir }}%</td>
        </tr>
        <tr>
            <td class="label">Dosen Pengampu</td>
            <td colspan="3">{{ $dosenPengampu ?: '-' }}</td>
            <td class="label">Tanggal Cetak</td>
            <td>{{ $tanggalCetak }}</td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 3%;">No</th>
                <th style="width: 10%;">NIM</th>
                <th style="width: 18%;">Nama Mahasiswa</th>
                @foreach($pertemuanCols as $col)
                    <th>P{{ $col }}</th>
                @endforeach
                <th style="width: 5%;">H</th>
                <th style="width: 6%;">%</th>
                <th style="width: 9%;">Syarat Ujian</th>
            </tr>
        </thead>
        <tbody>
        @forelse($rows as $idx => $r)
            <tr>
                <td class="center">{{ $idx + 1 }}</td>
                <td>{{ $r['nim'] }}</td>
                <td>{{ $r['nama_lengkap'] }}</td>
                @foreach($pertemuanCols as $col)
                    <td class="center">{{ $r['simbol'][$col] ?? '-' }}</td>
                @endforeach
                <td class="center">{{ $r['hadir'] }}/{{ $r['total_pertemuan'] }}</td>
                <td class="center">{{ $r['persen_kehadiran'] }}%</td>
                <td class="center {{ $r['memenuhi_syarat'] ? 'ok' : 'no' }}">
                    {{ $r['memenuhi_syarat'] ? 'Memenuhi' : 'Kurang' }}
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ 6 + count($pertemuanCols) }}" class="center">Belum ada peserta terdaftar pada kelas ini.</td>
            </tr>
        @endforelse
        </tbody>
    </table>

    <div class="legend">
        Keterangan: <strong>H</strong> = Hadir, <strong>S</strong> = Sakit, <strong>I</strong> = Izin, <strong>A</strong> = Alfa, <strong>-</strong> = Belum ada catatan.
        @if(!empty($kelasGabungan))
            | Anggota Kelas Gabungan ({{ $kelasGabungan['kode_grup'] }}): {{ collect($kelasGabungan['siblings'])->pluck('kode_kelas')->implode(', ') }}.
        @endif
    </div>
</body>
</html>
