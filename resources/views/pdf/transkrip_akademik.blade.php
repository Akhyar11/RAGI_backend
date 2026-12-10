<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Transkrip Nilai {{ $mahasiswa->nim }}</title>
<style>
    @page { margin: 28px 36px 48px 36px; }
    body { font-family: DejaVu Serif, serif; font-size: 8.5px; color: #111; }
    .kop-wide img { width: 100%; }
    .kop td { vertical-align: middle; }
    .kop .nama { font-size: 16px; text-transform: uppercase; }
    .kop .info { font-size: 8.5px; line-height: 1.35; }
    h1 { font-size: 15px; text-align: center; font-weight: normal; text-decoration: underline; margin: 18px 0 10px; text-transform: uppercase; }
    table { width: 100%; border-collapse: collapse; }
    .prodi { width: 100%; margin: 0 0 16px 0; }
    .prodi td { padding: 2px 4px; vertical-align: top; }
    .prodi td.k { text-align: right; width: 49%; }
    .prodi td.t { width: 2%; text-align: center; }
    .prodi td.v { text-align: left; }
    .ident { margin-bottom: 8px; }
    .ident td { padding: 1px 3px; vertical-align: top; font-size: 8px; }
    .en { font-style: italic; }
    table.nilai { border: 1px solid #000; }
    table.nilai th { border: 1px solid #000; padding: 3px; font-size: 8.5px; text-transform: uppercase; }
    table.nilai td { border-left: 1px solid #000; border-right: 1px solid #000; padding: 3px 4px; }
    table.nilai tr.awal td { border-top: 1px solid #000; }
    .c { text-align: center; }
    .r { text-align: right; }
    .total td { border: 1px solid #000 !important; padding: 3px 4px; }
    .catatan { margin-top: 14px; line-height: 1.5; }
    .wm { position: fixed; top: 28%; left: 0; width: 100%; text-align: center; opacity: 0.1; }
    .wm img { width: 45%; }
    .footer { position: fixed; bottom: -30px; right: 0; font-size: 8px; font-family: DejaVu Sans, sans-serif; }
    .footer .pg:after { content: counter(page); }
</style>
</head>
<body>
    @if ($kop['logo'])
        <div class="wm"><img src="{{ $kop['logo'] }}" alt=""></div>
    @endif

    @if ($kop['image'] && $kop['wide'])
        <div class="kop-wide"><img src="{{ $kop['image'] }}" alt=""></div>
    @else
        <table class="kop">
            <tr>
                @if ($kop['image'])
                    <td style="width: 70px;"><img src="{{ $kop['image'] }}" style="width: 62px;" alt=""></td>
                @endif
                <td>
                    @if ($kop['nama'])<div class="nama">{{ $kop['nama'] }}</div>@endif
                    <div class="info">
                        @if ($kop['alamat']){!! nl2br(e($kop['alamat'])) !!}<br>@endif
                        @if ($kop['kontak']){{ $kop['kontak'] }}<br>@endif
                        @if ($kop['website']){{ $kop['website'] }}@endif
                    </div>
                </td>
            </tr>
        </table>
    @endif

    <h1>Transkrip Nilai Online</h1>

    <table class="prodi">
        <tr><td class="k">Program Studi<br><span class="en">Study Program</span></td><td class="t">:</td><td class="v">{{ $mahasiswa->programStudi?->nama ?? '-' }}</td></tr>
        <tr><td class="k">Jenjang Pendidikan<br><span class="en">Level of Education</span></td><td class="t">:</td><td class="v">{{ $mahasiswa->programStudi?->jenjang ?? '-' }}</td></tr>
    </table>

    <table class="ident">
        <tr>
            <td style="width: 16%">Nama Mahasiswa<br><span class="en">Name of Student</span></td>
            <td style="width: 38%">: {{ $mahasiswa->nama_lengkap }}</td>
            <td style="width: 14%">Tanggal Lulus<br><span class="en">Date of Graduation</span></td>
            <td>: {{ ($mahasiswa->status ?? '') === 'L' ? 'Lulus' : 'Belum Lulus' }}</td>
        </tr>
        <tr>
            <td>Tempat Tanggal Lahir<br><span class="en">Place and date of birth</span></td>
            <td>: {{ trim(($mahasiswa->tempat_lahir ?? '') . ', ' . ($mahasiswa->tanggal_lahir?->translatedFormat('d F Y') ?? ''), ', ') ?: '-' }}</td>
            <td></td><td></td>
        </tr>
        <tr>
            <td>Nomor Mahasiswa<br><span class="en">Identification Number</span></td>
            <td>: {{ $mahasiswa->nim }}</td>
            <td></td><td></td>
        </tr>
    </table>

    <table class="nilai">
        <thead>
            <tr>
                <th style="width: 5%">No<br><span class="en">No</span></th>
                <th style="width: 14%">Kode<br><span class="en">Code</span></th>
                <th>Mata Kuliah</th>
                <th style="width: 8%">SKS<br><span class="en">Credit</span></th>
                <th style="width: 8%">Nilai<br><span class="en">Grade</span></th>
            </tr>
        </thead>
        <tbody>
        @php($no = 0)
        @php($grup = null)
        @foreach ($items as $item)
            @php($label = $item['semester_label'] ?? '')
            <tr class="{{ $grup !== null && $label !== $grup ? 'awal' : '' }}">
                <td class="c">{{ ++$no }}</td>
                <td class="c">{{ $item['kode_mk'] }}</td>
                <td>{{ \Illuminate\Support\Str::title(mb_strtolower((string) $item['nama_mk'])) }}{{ !empty($item['is_transfer']) ? ' (Konversi)' : '' }}</td>
                <td class="c">{{ $item['sks'] }}</td>
                <td class="c">{{ $item['nilai_huruf'] }}</td>
            </tr>
            @php($grup = $label)
        @endforeach
            <tr class="total"><td colspan="3" class="r">Total SKS</td><td class="c">{{ $ringkasan['total_sks'] }}</td><td></td></tr>
            <tr class="total"><td colspan="3" class="r">Index Prestasi Kumulatif</td><td class="c">{{ number_format((float) $ringkasan['ipk'], 2) }}</td><td></td></tr>
        </tbody>
    </table>

    <div class="catatan">
        Tanggal Diunduh: {{ now()->format('d-m-Y H:i:s') }}<br>
        Transkrip ini semata-mata hanya digunakan untuk kepentingan melihat nilai secara keseluruhan.<br>
        Transkrip Nilai yang resmi berasal dari BAAK.
    </div>

    <div class="footer">Transkrip Online{{ $kop['nama'] ? ' | ' . $kop['nama'] : '' }} [ <span class="pg"></span> ]</div>
</body>
</html>
