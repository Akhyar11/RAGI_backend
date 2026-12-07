<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $judul }}</title>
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
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 4mm; }
        table.data th, table.data td { border: 1px solid #9ca3af; padding: 1.2mm 1.5mm; }
        table.data th { background: #f3f4f6; font-size: 7pt; text-align: center; }
        table.data td.center { text-align: center; }
        .bad { color: #b91c1c; font-weight: bold; }
        .good { color: #166534; }
        .legend-title { font-weight: bold; font-size: 8pt; margin-bottom: 1.5mm; }
        table.legend { width: 100%; border-collapse: collapse; font-size: 7pt; }
        table.legend th, table.legend td { border: 1px solid #d1d5db; padding: 1mm 1.5mm; text-align: left; }
        table.legend th { background: #f9fafb; }
    </style>
</head>
<body>
    <h1>{{ $judul }}</h1>
    <div class="subtitle">
        Program Studi: {{ $prodi?->nama ?? 'Semua Prodi Terakses' }}
        &bull; Periode: {{ $tahunAkademik->nama }}
        @if($angkatan) &bull; Angkatan: {{ $angkatan }} @endif
        &bull; Dicetak: {{ $tanggalCetak }}
    </div>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 3%;">No</th>
                <th style="width: 10%;">NIM</th>
                <th style="width: 18%;">Nama Mahasiswa</th>
                <th style="width: 15%;">Dosen PA</th>
                @foreach($mkColumns as $col)
                    <th>{{ $col['huruf'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
        @forelse($rows as $idx => $mhs)
            <tr>
                <td class="center">{{ $idx + 1 }}</td>
                <td>{{ $mhs['nim'] }}</td>
                <td>{{ $mhs['nama_lengkap'] }}</td>
                <td>{{ $mhs['dosen_pa'] ?: '-' }}</td>
                @foreach($mkColumns as $col)
                    @php $val = $mhs['nilai_mk'][$col['kelas_id']] ?? null; @endphp
                    <td class="center {{ $val !== null ? ($val['memenuhi'] ? 'good' : 'bad') : '' }}">
                        {{ $val !== null ? $val['persen'] . '%' : '-' }}
                    </td>
                @endforeach
            </tr>
        @empty
            <tr>
                <td colspan="{{ 4 + count($mkColumns) }}" class="center">Belum ada mahasiswa/KRS pada filter yang dipilih.</td>
            </tr>
        @endforelse
        </tbody>
    </table>

    @if(count($mkColumns) > 0)
    <div class="legend-title">Keterangan Kode Mata Kuliah / Kelas:</div>
    <table class="legend">
        <thead>
            <tr>
                <th style="width: 6%;">Kode</th>
                <th style="width: 14%;">Kode Kelas</th>
                <th style="width: 14%;">Kode MK</th>
                <th>Nama Mata Kuliah</th>
                <th style="width: 12%;">Pertemuan</th>
            </tr>
        </thead>
        <tbody>
        @foreach($mkColumns as $col)
            <tr>
                <td><strong>{{ $col['huruf'] }}</strong></td>
                <td>{{ $col['kode_kelas'] }}</td>
                <td>{{ $col['kode_mk'] }}</td>
                <td>{{ $col['nama_mk'] }}</td>
                <td>{{ $col['total_pertemuan'] }} sesi</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @endif
</body>
</html>
