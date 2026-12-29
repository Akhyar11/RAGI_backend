<?php

namespace App\Http\Controllers\API\Spmb;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Spmb\PendaftaranCalonMhs;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanSpmbController extends Controller
{
    private const STATUS_SUDAH_BAYAR = [
        PendaftaranCalonMhs::STATUS_PEMBAYARAN_LUNAS,
        PendaftaranCalonMhs::STATUS_PEMBAYARAN_GRATIS,
    ];

    public function statistik(Request $request)
    {
        abort_unless($request->user()?->hasPermission('spmb.laporan.read'), 403);

        // 1. Pendaftar per Status
        $perStatus = PendaftaranCalonMhs::select('status', DB::raw('count(*) as total'))
            ->groupBy('status')
            ->get();

        // 2. Lulus per Prodi (Tabel Relasi Join ke master program studi)
        $perProdi = DB::table('spmb_hasil_seleksi')
            ->join('siakad_program_studi', 'spmb_hasil_seleksi.program_studi_diterima_id', '=', 'siakad_program_studi.id')
            ->where('spmb_hasil_seleksi.status', \App\Models\Spmb\HasilSeleksi::STATUS_LULUS)
            ->select('siakad_program_studi.nama as nama_prodi', 'program_studi_diterima_id', DB::raw('count(*) as total_lulus'))
            ->groupBy('program_studi_diterima_id', 'siakad_program_studi.nama')
            ->get();

        // 3. Pendaftar per Gelombang
        $perGelombang = PendaftaranCalonMhs::join('spmb_gelombang_penerimaan', 'spmb_pendaftaran_calon_mhs.gelombang_id', '=', 'spmb_gelombang_penerimaan.id')
            ->select('spmb_gelombang_penerimaan.nama as nama_gelombang', DB::raw('count(spmb_pendaftaran_calon_mhs.id) as total'))
            ->groupBy('spmb_gelombang_penerimaan.nama')
            ->get();

        // 4. Data Funnel Pendaftar (Funneling conversion)
        $totalPendaftar = PendaftaranCalonMhs::count();
        $totalBayar = PendaftaranCalonMhs::whereIn('status_pembayaran', self::STATUS_SUDAH_BAYAR)->count();
        $totalVerifikasi = PendaftaranCalonMhs::whereIn('status', [
            PendaftaranCalonMhs::STATUS_LULUS_ADMINISTRASI,
            PendaftaranCalonMhs::STATUS_MAHASISWA_BARU,
        ])->count();
        $totalLulus = DB::table('spmb_hasil_seleksi')->where('status', \App\Models\Spmb\HasilSeleksi::STATUS_LULUS)->count();
        $totalDaftarUlang = DB::table('spmb_hasil_seleksi')->where('status_daftar_ulang', 'lunas')->count();

        $funnelData = [
            ['label' => 'Total Pendaftar', 'value' => $totalPendaftar],
            ['label' => 'Sudah Membayar', 'value' => $totalBayar],
            ['label' => 'Lolos Administrasi', 'value' => $totalVerifikasi],
            ['label' => 'Lolos Seleksi', 'value' => $totalLulus],
            ['label' => 'Daftar Ulang Lunas', 'value' => $totalDaftarUlang],
        ];

        return response()->json([
            'status' => 'success',
            'data' => [
                'per_status' => $perStatus,
                'lulus_per_prodi' => $perProdi,
                'per_gelombang' => $perGelombang,
                'funnel_data' => $funnelData,
                ...$this->analitik(),
            ]
        ]);
    }

    /**
     * Agregat tambahan untuk grafik. Pengelompokan waktu dilakukan di PHP
     * agar tidak bergantung pada fungsi tanggal milik driver database.
     */
    private function analitik(): array
    {
        $harian = [];
        $waktu = [];

        foreach (PendaftaranCalonMhs::query()->select('created_at', 'status_pembayaran')->toBase()->cursor() as $row) {
            if (! $row->created_at) {
                continue;
            }

            $tanggal = Carbon::parse($row->created_at);
            $key = $tanggal->toDateString();
            $harian[$key] ??= ['tanggal' => $key, 'total' => 0, 'bayar' => 0];
            $harian[$key]['total']++;
            $harian[$key]['bayar'] += in_array($row->status_pembayaran, self::STATUS_SUDAH_BAYAR, true) ? 1 : 0;

            $slot = $tanggal->dayOfWeekIso.'-'.$tanggal->hour;
            $waktu[$slot] ??= ['hari' => $tanggal->dayOfWeekIso, 'jam' => $tanggal->hour, 'total' => 0];
            $waktu[$slot]['total']++;
        }
        ksort($harian);

        $pilihan = fn (string $kolom) => PendaftaranCalonMhs::query()
            ->whereNotNull($kolom)
            ->selectRaw("{$kolom} as id, count(*) as total")
            ->groupBy($kolom)
            ->pluck('total', 'id');

        $pilihan1 = $pilihan('program_studi_id');
        $pilihan2 = $pilihan('program_studi_pilihan2_id');
        $peminat = DB::table('siakad_program_studi')
            ->whereIn('id', $pilihan1->keys()->merge($pilihan2->keys())->unique())
            ->pluck('nama', 'id')
            ->map(fn ($nama, $id) => [
                'nama_prodi' => $nama,
                'pilihan1' => (int) ($pilihan1[$id] ?? 0),
                'pilihan2' => (int) ($pilihan2[$id] ?? 0),
            ])
            ->sortByDesc(fn ($item) => [$item['pilihan1'], $item['pilihan2']])
            ->values();

        $sebaran = fn (string $kolom) => PendaftaranCalonMhs::query()
            ->selectRaw("{$kolom} as label, count(*) as total")
            ->groupBy($kolom)
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['label' => $row->label, 'total' => (int) $row->total]);

        $perJalur = PendaftaranCalonMhs::query()
            ->join('spmb_jalur_masuk', 'spmb_pendaftaran_calon_mhs.jalur_masuk_id', '=', 'spmb_jalur_masuk.id')
            ->selectRaw('spmb_jalur_masuk.nama as label, count(*) as total')
            ->groupBy('spmb_jalur_masuk.id', 'spmb_jalur_masuk.nama')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => ['label' => $row->label, 'total' => (int) $row->total]);

        return [
            'per_kode_diskon' => $this->rekapKodeDiskon(),
            'tren_harian' => array_values($harian),
            'waktu_daftar' => array_values($waktu),
            'peminat_prodi' => $peminat,
            'per_jalur' => $perJalur,
            'per_pembayaran' => $sebaran('status_pembayaran'),
            'per_jenis_kelamin' => $sebaran('jenis_kelamin'),
            'per_sumber_info' => $sebaran('info_daftar'),
            'per_asal_sekolah' => $sebaran('asal_sekolah'),
        ];
    }

    /** Pemakaian tiap kode diskon; pendaftaran yang sudah dihapus tidak dihitung. */
    private function rekapKodeDiskon()
    {
        $pemakaian = DB::table('spmb_kode_diskon_penggunaan as pakai')
            ->join('spmb_pendaftaran_calon_mhs as daftar', 'daftar.id', '=', 'pakai.pendaftaran_id')
            ->whereNull('daftar.deleted_at')
            ->select('pakai.kode_diskon_id', 'pakai.nominal_diskon', 'daftar.status_pembayaran')
            ->get()
            ->groupBy('kode_diskon_id');

        return DB::table('spmb_kode_diskon')
            ->select('id', 'kode', 'nama', 'batas_penggunaan', 'is_active', 'deleted_at')
            ->get()
            // Kode terhapus tetap tampil bila pernah dipakai.
            ->filter(fn ($kode) => ! $kode->deleted_at || $pemakaian->has($kode->id))
            ->map(function ($kode) use ($pemakaian) {
                $baris = $pemakaian->get($kode->id, collect());

                return [
                    'kode' => $kode->kode,
                    'nama' => $kode->nama,
                    'aktif' => $kode->is_active && ! $kode->deleted_at,
                    'batas_penggunaan' => $kode->batas_penggunaan === null ? null : (int) $kode->batas_penggunaan,
                    'dipakai' => $baris->count(),
                    'sudah_bayar' => $baris->whereIn('status_pembayaran', self::STATUS_SUDAH_BAYAR)->count(),
                    'total_potongan' => (float) $baris->sum('nominal_diskon'),
                ];
            })
            ->sortByDesc('dipakai')
            ->values();
    }

    public function exportCsv(Request $request)
    {
        abort_unless($request->user()?->hasPermission('spmb.laporan.export'), 403);

        $response = new StreamedResponse(function() {
            $handle = fopen('php://output', 'w');
            
            // Header CSV
            fputcsv($handle, [
                'No Pendaftaran', 'Nama Lengkap', 'NIK', 'Nomor Paspor', 'Kewarganegaraan', 'Asal Sekolah',
                'Status Pendaftaran', 'Status Pembayaran', 'Status Kelulusan', 'Status Daftar Ulang'
            ]);

            // Data
            PendaftaranCalonMhs::with(['hasilSeleksi'])
                ->chunk(500, function($pendaftars) use ($handle) {
                    foreach ($pendaftars as $p) {
                        fputcsv($handle, [
                            $p->no_pendaftaran,
                            $p->nama_lengkap,
                            $p->nik,
                            $p->nomor_paspor,
                            $p->kewarganegaraan,
                            $p->asal_sekolah,
                            $p->status,
                            $p->status_pembayaran,
                            $p->hasilSeleksi->status ?? 'belum_ada',
                            $p->hasilSeleksi->status_daftar_ulang ?? 'belum'
                        ]);
                    }
                });

            fclose($handle);
        });

        $response->headers->set('Content-Type', 'text/csv');
        $response->headers->set('Content-Disposition', 'attachment; filename="Laporan_Pendaftar_SPMB.csv"');

        return $response;
    }
}
