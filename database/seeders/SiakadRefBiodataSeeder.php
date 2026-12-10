<?php

namespace Database\Seeders;

use App\Models\Siakad\RefBiodata;
use Illuminate\Database\Seeder;

/**
 * Master opsi biodata mahasiswa (referensi Neo Feeder). Idempoten: dapat dijalankan berulang.
 * Kebutuhan khusus memakai bitmask Neo Feeder (nilai = bit; 0 berarti tidak ada).
 */
class SiakadRefBiodataSeeder extends Seeder
{
    /** @var array<string, list<array{0: string, 1: string}>> tipe => [[kode, nama], ...] */
    private const REFERENSI = [
        'pendidikan' => [
            ['0', 'Tidak sekolah'],
            ['1', 'PAUD'],
            ['2', 'TK / sederajat'],
            ['3', 'Putus SD'],
            ['4', 'SD / sederajat'],
            ['5', 'SMP / sederajat'],
            ['6', 'SMA / sederajat'],
            ['7', 'Paket A'],
            ['8', 'Paket B'],
            ['9', 'Paket C'],
            ['20', 'D1'],
            ['21', 'D2'],
            ['22', 'D3'],
            ['23', 'D4'],
            ['30', 'S1'],
            ['31', 'Profesi'],
            ['32', 'Sp-1'],
            ['35', 'S2'],
            ['36', 'S2 Terapan'],
            ['37', 'Sp-2'],
            ['40', 'S3'],
            ['41', 'S3 Terapan'],
            ['90', 'Non formal'],
            ['91', 'Informal'],
            ['99', 'Lainnya'],
        ],
        'pekerjaan' => [
            ['1', 'Tidak bekerja'],
            ['2', 'Nelayan'],
            ['3', 'Petani'],
            ['4', 'Peternak'],
            ['5', 'PNS/TNI/Polri'],
            ['6', 'Karyawan Swasta'],
            ['7', 'Pedagang Kecil'],
            ['8', 'Pedagang Besar'],
            ['9', 'Wiraswasta'],
            ['10', 'Wirausaha'],
            ['11', 'Buruh'],
            ['12', 'Pensiunan'],
            ['13', 'Peneliti'],
            ['14', 'Tim Ahli / Konsultan'],
            ['15', 'Magang'],
            ['16', 'Tenaga Pengajar / Instruktur / Fasiltator'],
            ['17', 'Pimpinan / Manajerial'],
            ['98', 'Sudah Meninggal'],
            ['99', 'Lainnya'],
        ],
        'penghasilan' => [
            ['11', 'Kurang dari Rp. 500,000'],
            ['12', 'Rp. 500,000 - Rp. 999,999'],
            ['13', 'Rp. 1,000,000 - Rp. 1,999,999'],
            ['14', 'Rp. 2,000,000 - Rp. 4,999,999'],
            ['15', 'Rp. 5,000,000 - Rp. 20,000,000'],
            ['16', 'Lebih dari Rp. 20,000,000'],
        ],
        'jenis_tinggal' => [
            ['1', 'Bersama orang tua'],
            ['2', 'Wali'],
            ['3', 'Kost'],
            ['4', 'Asrama'],
            ['5', 'Panti asuhan'],
            ['10', 'Rumah sendiri'],
            ['99', 'Lainnya'],
        ],
        'alat_transportasi' => [
            ['1', 'Jalan kaki'],
            ['3', 'Angkutan umum/bus/pete-pete'],
            ['4', 'Mobil/bus antar jemput'],
            ['5', 'Kereta api'],
            ['6', 'Ojek'],
            ['7', 'Andong/bendi/sado/dokar/delman/becak'],
            ['8', 'Perahu penyeberangan/rakit/getek'],
            ['11', 'Kuda'],
            ['12', 'Sepeda'],
            ['13', 'Sepeda motor'],
            ['14', 'Mobil pribadi'],
            ['99', 'Lainnya'],
        ],
        'agama' => [
            ['1', 'Islam'],
            ['2', 'Kristen'],
            ['3', 'Katolik'],
            ['4', 'Hindu'],
            ['5', 'Budha'],
            ['6', 'Khonghucu'],
            ['7', 'Penghayat Kepercayaan Terhadap Tuhan YME'],
            ['99', 'Lainnya'],
        ],
    ];

    /** @var array<string, array{0: string, 1: int}> kode => [nama, bit] */
    private const KEBUTUHAN_KHUSUS = [
        'A' => ['Tuna netra', 1],
        'B' => ['Tuna rungu', 2],
        'C' => ['Tuna grahita ringan', 4],
        'C1' => ['Tuna grahita ringan', 8],
        'D' => ['Tuna daksa ringan', 16],
        'D1' => ['Tuna daksa sedang', 32],
        'E' => ['Tuna laras', 64],
        'F' => ['Tuna wicara', 128],
        'H' => ['Hiperaktif', 256],
        'I' => ['Cerdas Istimewa', 512],
        'J' => ['Bakat Istimewa', 1024],
        'K' => ['Kesulitan Belajar', 2048],
        'N' => ['Narkoba', 4096],
        'O' => ['Indigo', 8192],
        'P' => ['Down Syndrome', 16384],
        'Q' => ['Autis', 32768],
    ];

    public function run(): void
    {
        foreach (self::REFERENSI as $tipe => $rows) {
            foreach ($rows as $urutan => [$kode, $nama]) {
                RefBiodata::updateOrCreate(
                    ['tipe' => $tipe, 'kode' => $kode],
                    ['nama' => $nama, 'nilai' => null, 'urutan' => $urutan + 1, 'is_active' => true]
                );
            }
        }

        $urutan = 0;
        foreach (self::KEBUTUHAN_KHUSUS as $kode => [$nama, $bit]) {
            RefBiodata::updateOrCreate(
                ['tipe' => 'kebutuhan_khusus', 'kode' => $kode],
                ['nama' => $nama, 'nilai' => $bit, 'urutan' => ++$urutan, 'is_active' => true]
            );
        }
    }
}
