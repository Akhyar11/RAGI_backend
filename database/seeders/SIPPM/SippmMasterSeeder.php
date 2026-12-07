<?php

namespace Database\Seeders\SIPPM;

use App\Models\Sippm\MasterJenisLuaran;
use App\Models\Sippm\MasterJenisMitra;
use App\Models\Sippm\MasterKategoriLuaran;
use App\Models\Sippm\MasterSumberDana;
use App\Models\Sippm\MasterTipeMitra;
use App\Models\Sippm\RubrikIndikator;
use Illuminate\Database\Seeder;

class SippmMasterSeeder extends Seeder
{
    /**
     * Seed default master referensi SIPPM secara idempoten.
     */
    public function run(): void
    {
        $tipeMitra = [
            ['kode' => 'TM-SASARAN', 'nama' => 'Mitra Sasaran / Masyarakat / UMKM', 'deskripsi' => 'Kelompok masyarakat, UMKM, desa, atau komunitas sasaran pengabdian.'],
            ['kode' => 'TM-INDUSTRI', 'nama' => 'Mitra Industri / Dunia Usaha (DUDI)', 'deskripsi' => 'Perusahaan swasta, BUMN, atau pelaku usaha industri.'],
            ['kode' => 'TM-PEMDA', 'nama' => 'Mitra Pemerintah / Instansi Publik', 'deskripsi' => 'Pemerintah daerah, dinas, kementerian, atau lembaga layanan publik.'],
            ['kode' => 'TM-AKADEMIK', 'nama' => 'Mitra Perguruan Tinggi / Sekolah', 'deskripsi' => 'Institusi pendidikan tinggi, sekolah, atau lembaga riset.'],
        ];

        foreach ($tipeMitra as $item) {
            MasterTipeMitra::updateOrCreate(
                ['kode' => $item['kode']],
                ['nama' => $item['nama'], 'deskripsi' => $item['deskripsi'], 'is_active' => true]
            );
        }

        $jenisMitra = [
            ['kode' => 'JM-LOKAL', 'nama' => 'Mitra Lokal', 'deskripsi' => 'Mitra berada di tingkat kota/kabupaten/provinsi setempat.'],
            ['kode' => 'JM-NASIONAL', 'nama' => 'Mitra Nasional', 'deskripsi' => 'Mitra berskala nasional lintas wilayah Indonesia.'],
            ['kode' => 'JM-INTERNASIONAL', 'nama' => 'Mitra Internasional', 'deskripsi' => 'Mitra lembaga atau industri dari luar negeri.'],
        ];

        foreach ($jenisMitra as $item) {
            MasterJenisMitra::updateOrCreate(
                ['kode' => $item['kode']],
                ['nama' => $item['nama'], 'deskripsi' => $item['deskripsi'], 'is_active' => true]
            );
        }

        $kategoriLuaran = [
            [
                'kode' => 'KL-JURNAL-LOKAL',
                'nama' => 'Publikasi Jurnal Lokal',
                'deskripsi' => 'Artikel pada jurnal ilmiah lokal ber-ISSN.',
                'jenis' => [
                    ['kode' => 'JL-JL-ART', 'nama' => 'Artikel Penelitian'],
                    ['kode' => 'JL-JL-REV', 'nama' => 'Artikel Review'],
                    ['kode' => 'JL-JL-CASE', 'nama' => 'Case Report'],
                ],
            ],
            [
                'kode' => 'KL-JURNAL-NAS',
                'nama' => 'Publikasi Jurnal Nasional',
                'deskripsi' => 'Artikel pada jurnal nasional terakreditasi SINTA.',
                'jenis' => [
                    ['kode' => 'JL-JN-ART', 'nama' => 'Artikel Penelitian'],
                    ['kode' => 'JL-JN-REV', 'nama' => 'Artikel Review'],
                    ['kode' => 'JL-JN-CASE', 'nama' => 'Case Report'],
                ],
            ],
            [
                'kode' => 'KL-JURNAL-INT',
                'nama' => 'Publikasi Jurnal Internasional',
                'deskripsi' => 'Artikel pada jurnal internasional bereputasi (Scopus / WoS).',
                'jenis' => [
                    ['kode' => 'JL-JI-ART', 'nama' => 'Artikel Penelitian'],
                    ['kode' => 'JL-JI-REV', 'nama' => 'Artikel Review'],
                    ['kode' => 'JL-JI-CASE', 'nama' => 'Case Report'],
                ],
            ],
            [
                'kode' => 'KL-PROSIDING',
                'nama' => 'Prosiding Seminar Ilmiah',
                'deskripsi' => 'Artikel dipresentasikan dalam seminar nasional/internasional.',
                'jenis' => [
                    ['kode' => 'JL-PR-NAS', 'nama' => 'Prosiding Seminar Nasional'],
                    ['kode' => 'JL-PR-INT', 'nama' => 'Prosiding Seminar Internasional'],
                ],
            ],
            [
                'kode' => 'KL-HKI',
                'nama' => 'Hak Kekayaan Intelektual (HKI)',
                'deskripsi' => 'Luaran perlindungan hukum karya intelektual.',
                'jenis' => [
                    ['kode' => 'JL-HKI-CIPTA', 'nama' => 'Hak Cipta'],
                    ['kode' => 'JL-HKI-PATEN', 'nama' => 'Paten / Paten Sederhana'],
                    ['kode' => 'JL-HKI-DESAIN', 'nama' => 'Desain Industri'],
                ],
            ],
            [
                'kode' => 'KL-BUKU',
                'nama' => 'Buku / Monograf',
                'deskripsi' => 'Luaran penerbitan buku ber-ISBN.',
                'jenis' => [
                    ['kode' => 'JL-BK-AJAR', 'nama' => 'Buku Ajar'],
                    ['kode' => 'JL-BK-MONO', 'nama' => 'Buku Monograf'],
                    ['kode' => 'JL-BK-CHAP', 'nama' => 'Book Chapter'],
                ],
            ],
        ];

        foreach ($kategoriLuaran as $kat) {
            $kategori = MasterKategoriLuaran::updateOrCreate(
                ['kode' => $kat['kode']],
                ['nama' => $kat['nama'], 'deskripsi' => $kat['deskripsi'], 'is_active' => true]
            );

            foreach ($kat['jenis'] as $jns) {
                MasterJenisLuaran::updateOrCreate(
                    ['kategori_luaran_id' => $kategori->id, 'nama' => $jns['nama']],
                    ['kode' => $jns['kode'], 'is_active' => true]
                );
            }
        }

        $sumberDana = [
            ['kode' => 'SD-INTERNAL', 'nama' => 'Internal Perguruan Tinggi (LPPM)', 'deskripsi' => 'Pendanaan hibah internal institusi kampus.'],
            ['kode' => 'SD-DIKTI', 'nama' => 'Kemendikbudristek / DRTPM (BIMA)', 'deskripsi' => 'Pendanaan hibah kompetitif nasional kementerian.'],
            ['kode' => 'SD-MITRA', 'nama' => 'Mitra Industri / Instansi', 'deskripsi' => 'Kontribusi pendanaan dari mitra kerjasama (cash/in-kind).'],
            ['kode' => 'SD-MANDIRI', 'nama' => 'Mandiri Pengusul', 'deskripsi' => 'Pendanaan mandiri oleh tim peneliti/pengabdi.'],
        ];

        foreach ($sumberDana as $item) {
            MasterSumberDana::updateOrCreate(
                ['kode' => $item['kode']],
                ['nama' => $item['nama'], 'deskripsi' => $item['deskripsi'], 'is_active' => true]
            );
        }

        if (! RubrikIndikator::where('tipe_reviewer', 'admin')->exists()) {
            $adminRubriks = [
                ['nama_indikator' => 'Analisis Situasi dan Permasalahan', 'bobot' => 20, 'deskripsi' => 'Kejelasan identifikasi masalah mitra dan urgensi kegiatan.'],
                ['nama_indikator' => 'Solusi Permasalahan', 'bobot' => 15, 'deskripsi' => 'Ketepatan dan inovasi solusi yang ditawarkan terhadap persoalan.'],
                ['nama_indikator' => 'Metode Pelaksanaan', 'bobot' => 20, 'deskripsi' => 'Kejelasan tahapan, metode pendekatan, dan keterlibatan mitra.'],
                ['nama_indikator' => 'Luaran dan Target Capaian', 'bobot' => 15, 'deskripsi' => 'Kesesuaian rencana luaran wajib dan target capaian kegiatan.'],
                ['nama_indikator' => 'Justifikasi Anggaran', 'bobot' => 10, 'deskripsi' => 'Kewajaran rincian biaya dengan kebutuhan pelaksanaan kegiatan.'],
                ['nama_indikator' => 'Gambaran Iptek pada Mitra', 'bobot' => 20, 'deskripsi' => 'Dampak transfer teknologi/iptek dan keberlanjutan pada mitra.'],
            ];

            foreach ($adminRubriks as $item) {
                RubrikIndikator::create([
                    'tipe_reviewer' => 'admin',
                    'nama_indikator' => $item['nama_indikator'],
                    'deskripsi' => $item['deskripsi'],
                    'bobot' => $item['bobot'],
                    'skor_minimal_default' => 4,
                    'is_active' => true,
                ]);
            }
        }
    }
}
