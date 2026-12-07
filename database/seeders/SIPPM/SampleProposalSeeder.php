<?php

namespace Database\Seeders\SIPPM;

use App\Models\Siakad\Mahasiswa;
use App\Models\Siakad\MataKuliah;
use App\Models\Siakad\ProgramStudi;
use App\Models\Simpeg\Pegawai;
use App\Models\Sippm\MasterJenisLuaran;
use App\Models\Sippm\MasterJenisMitra;
use App\Models\Sippm\MasterKategoriLuaran;
use App\Models\Sippm\MasterSumberDana;
use App\Models\Sippm\MasterTipeMitra;
use App\Models\Sippm\PeriodeHibah;
use App\Models\Sippm\ProposalKegiatan;
use App\Models\Sippm\SkemaKegiatan;
use App\Services\Sippm\ProposalService;
use App\Services\Storage\FileStorageService;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Database\Seeder;

class SampleProposalSeeder extends Seeder
{
    public function run(): void
    {
        $proposalService = app(ProposalService::class);
        $fileStorage = app(FileStorageService::class);

        $periode = PeriodeHibah::where('is_active', true)->orderBy('id')->first();
        if ($periode) {
            if (! $periode->tgl_buka_proposal || ! $periode->tgl_tutup_proposal) {
                $periode->update([
                    'tgl_buka_proposal' => now()->subDays(10)->toDateString(),
                    'tgl_tutup_proposal' => now()->addDays(45)->toDateString(),
                ]);
            }
        } else {
            $periode = PeriodeHibah::create([
                'tahun_anggaran' => '2026/2027',
                'nama_gelombang' => 'Hibah Institusi 2026/2027',
                'tgl_buka_proposal' => now()->subDays(10)->toDateString(),
                'tgl_tutup_proposal' => now()->addDays(45)->toDateString(),
                'is_active' => true,
            ]);
        }

        $skemaPenelitian = SkemaKegiatan::where('tipe', 'penelitian')->first()
            ?? SkemaKegiatan::create([
                'kode' => 'SKM-PEN-INT',
                'nama' => 'Penelitian Terapan Internal',
                'tipe' => 'penelitian',
                'sumber_dana' => 'internal',
                'maksimal_anggaran' => 25000000,
                'is_active' => true,
            ]);

        $skemaPengabdian = SkemaKegiatan::where('tipe', 'pengabdian')->first()
            ?? SkemaKegiatan::create([
                'kode' => 'SKM-PKM-INT',
                'nama' => 'Pengabdian Kepada Masyarakat Internal',
                'tipe' => 'pengabdian',
                'sumber_dana' => 'internal',
                'maksimal_anggaran' => 15000000,
                'is_active' => true,
            ]);

        $prodiHotel = ProgramStudi::where('kode_prodi', 'HTL')->first()
            ?? ProgramStudi::orderBy('id')->first();
        $prodiTrpl = ProgramStudi::where('kode_prodi', 'TRPL')->first()
            ?? ProgramStudi::orderBy('id', 'desc')->first();

        $pegawaiKetua1 = Pegawai::find(2) ?? Pegawai::first();
        $pegawaiAnggota1 = Pegawai::find(5) ?? Pegawai::where('id', '!=', $pegawaiKetua1?->id)->first();
        $pegawaiKetua2 = Pegawai::find(1015) ?? Pegawai::where('id', '!=', $pegawaiKetua1?->id)->latest('id')->first();

        if (! $pegawaiKetua1 || ! $prodiHotel || ! $prodiTrpl) {
            return;
        }

        $mhs1 = Mahasiswa::find(1) ?? Mahasiswa::first();
        $mhs2 = Mahasiswa::find(2) ?? Mahasiswa::where('id', '!=', $mhs1?->id)->first();
        $mk1 = MataKuliah::find(1) ?? MataKuliah::first();
        $mk2 = MataKuliah::find(2) ?? MataKuliah::where('id', '!=', $mk1?->id)->first();

        $tipeMitraUmkm = MasterTipeMitra::value('id');
        $tipeMitraIndustri = MasterTipeMitra::orderBy('id', 'desc')->value('id');
        $jenisMitraLokal = MasterJenisMitra::value('id');
        $katJurnalNas = MasterKategoriLuaran::where('kode', 'KL-JURNAL-NAS')->value('id') ?? MasterKategoriLuaran::value('id');
        $jnsArtikelNas = MasterJenisLuaran::where('kategori_luaran_id', $katJurnalNas)->value('id') ?? MasterJenisLuaran::value('id');
        $katHki = MasterKategoriLuaran::where('kode', 'KL-HKI')->value('id') ?? $katJurnalNas;
        $jnsHakCipta = MasterJenisLuaran::where('kategori_luaran_id', $katHki)->value('id') ?? $jnsArtikelNas;
        $sumberDanaInternal = MasterSumberDana::where('kode', 'SD-INTERNAL')->value('id') ?? MasterSumberDana::value('id');

        // 1. PROPOSAL PENGABDIAN LENGKAP (D3 Perhotelan)
        $judulPengabdian = 'Pendampingan Digitalisasi Pemasaran dan Pencatatan Keuangan bagi UMKM Kuliner Soloraya';
        if (! ProposalKegiatan::where('judul', $judulPengabdian)->exists()) {
            $pdfPkmPath = $fileStorage->storeContents(
                $this->makeSampleProposalPdf('Proposal Pengabdian Masyarakat', $judulPengabdian, $pegawaiKetua1->nama_lengkap),
                'sippm/proposals',
                'pdf'
            );

            $pkm = $proposalService->createProposal([
                'periode_id' => $periode->id,
                'skema_id' => $skemaPengabdian->id,
                'ketua_pegawai_id' => $pegawaiKetua1->id,
                'program_studi_id' => $prodiHotel->id,
                'jenis_kegiatan' => 'pengabdian',
                'judul' => $judulPengabdian,
                'abstrak' => 'Program pengabdian kepada masyarakat ini bertujuan mendampingi pelaku UMKM kuliner di Soloraya dalam mengadopsi pemasaran digital berbasis media sosial, branding kemasan produk, serta pencatatan transaksi keuangan sederhana agar omzet dan daya saing usaha meningkat berkelanjutan.',
                'rumpun_ilmu' => 'Pariwisata, Perhotelan & Pemberdayaan UMKM',
                'target_tkt' => 3,
                'anggaran_diajukan' => 4500000,
                'tgl_mulai' => '2026-09-01',
                'tgl_selesai' => '2027-02-28',
                'tempat_pengabdian' => 'Sentra UMKM Kuliner Laweyan',
                'alamat_pengabdian' => 'Jl. Slamet Riyadi No. 120, Laweyan',
                'provinsi' => 'Jawa Tengah',
                'kabupaten_kota' => 'Kota Surakarta',
                'kecamatan' => 'Laweyan',
                'kelurahan_desa' => 'Bumi',
                'file_proposal' => $pdfPkmPath,
                'status' => 'diajukan',
                'anggota' => array_values(array_filter([
                    $pegawaiAnggota1 ? [
                        'jenis_tim' => 'dosen',
                        'pegawai_id' => $pegawaiAnggota1->id,
                        'peran_dalam_tim' => 'anggota',
                        'tugas_kegiatan' => 'Koordinator pelatihan pemasaran digital dan konten promosi UMKM.',
                    ] : null,
                    ($pegawaiKetua2 && $pegawaiKetua2->id !== $pegawaiKetua1->id && $pegawaiKetua2->id !== $pegawaiAnggota1?->id) ? [
                        'jenis_tim' => 'dosen',
                        'pegawai_id' => $pegawaiKetua2->id,
                        'peran_dalam_tim' => 'anggota',
                        'tugas_kegiatan' => 'Pendampingan pembukuan keuangan sederhana berbasis aplikasi.',
                    ] : null,
                    $mhs1 ? [
                        'jenis_tim' => 'mahasiswa',
                        'mahasiswa_id' => $mhs1->id,
                        'nim_mahasiswa' => $mhs1->nim,
                        'nama_mahasiswa' => $mhs1->nama_lengkap,
                        'program_studi_id' => $mhs1->program_studi_id,
                        'mata_kuliah_id' => $mk1?->id,
                        'peran_dalam_tim' => 'anggota',
                        'tugas_kegiatan' => 'Dokumentasi lapangan dan pendampingan teknis peserta UMKM.',
                    ] : null,
                ])),
                'mitra' => [
                    [
                        'tipe_mitra_id' => $tipeMitraUmkm,
                        'jenis_mitra_id' => $jenisMitraLokal,
                        'nama_mitra' => 'Paguyuban UMKM Kuliner Soloraya',
                        'nama_pimpinan' => 'H. Budi Santoso',
                        'jabatan_pimpinan' => 'Ketua Paguyuban',
                        'alamat_mitra' => 'Jl. Slamet Riyadi No. 120, Surakarta',
                        'jarak_mitra_pt' => 15,
                        'kontribusi_pendanaan' => 500000,
                        'bidang_masalah' => 'Belum optimalnya pemasaran digital, branding produk, dan pembukuan keuangan usaha.',
                    ],
                ],
                'target_luaran' => [
                    [
                        'kategori_luaran_id' => $katJurnalNas,
                        'jenis_luaran_id' => $jnsArtikelNas,
                        'deskripsi' => 'Publikasi Artikel pada Jurnal Nasional Pengabdian Masyarakat Terakreditasi SINTA 4',
                    ],
                ],
                'sumber_dana' => [
                    [
                        'sumber_dana_id' => $sumberDanaInternal,
                        'jumlah' => 4500000,
                        'keterangan' => 'Hibah Institusi UPPM Politeknik Indonusa Surakarta',
                    ],
                ],
                'mata_kuliah_integrasi' => $mk1 ? [
                    [
                        'mata_kuliah_id' => $mk1->id,
                        'program_studi_id' => $prodiHotel->id,
                        'kode_mata_kuliah' => $mk1->kode_mk,
                        'nama_mata_kuliah' => 'Kewirausahaan & Pemasaran Digital Jasa',
                        'deskripsi' => 'Studi kasus dan praktik lapangan pendampingan UMKM',
                    ],
                ] : [],
            ]);

            $pkm->update(['file_proposal' => $pdfPkmPath]);
        }

        // 2. PROPOSAL PENELITIAN LENGKAP (D4 TRPL)
        $judulPenelitian = 'Pengembangan Sistem Rekomendasi Rencana Studi Adaptif Berbasis Machine Learning untuk Mahasiswa Vokasi';
        if (! ProposalKegiatan::where('judul', $judulPenelitian)->exists()) {
            $ketuaPen = $pegawaiKetua2 ?: $pegawaiKetua1;
            $pdfPenPath = $fileStorage->storeContents(
                $this->makeSampleProposalPdf('Proposal Penelitian Terapan', $judulPenelitian, $ketuaPen->nama_lengkap),
                'sippm/proposals',
                'pdf'
            );

            $pen = $proposalService->createProposal([
                'periode_id' => $periode->id,
                'skema_id' => $skemaPenelitian->id,
                'ketua_pegawai_id' => $ketuaPen->id,
                'program_studi_id' => $prodiTrpl->id,
                'jenis_kegiatan' => 'penelitian',
                'judul' => $judulPenelitian,
                'abstrak' => 'Penelitian terapan ini mengembangkan arsitektur model rekomendasi rencana studi berbasis histori nilai OBE, profil kompetensi lulusan, dan beban SKS semester menggunakan algoritma gradient boosting dan collaborative filtering untuk menekan risiko keterlambatan studi mahasiswa vokasi.',
                'rumpun_ilmu' => 'Ilmu Komputer & Rekayasa Perangkat Lunak',
                'target_tkt' => 4,
                'anggaran_diajukan' => 12000000,
                'tgl_mulai' => '2026-09-01',
                'tgl_selesai' => '2027-02-28',
                'file_proposal' => $pdfPenPath,
                'status' => 'diajukan',
                'anggota' => array_values(array_filter([
                    ($pegawaiKetua1->id !== $ketuaPen->id) ? [
                        'jenis_tim' => 'dosen',
                        'pegawai_id' => $pegawaiKetua1->id,
                        'peran_dalam_tim' => 'anggota',
                        'tugas_kegiatan' => 'Perancangan integrasi data SIAKAD OBE dan validasi model rekomendasi.',
                    ] : null,
                    $mhs2 ? [
                        'jenis_tim' => 'mahasiswa',
                        'mahasiswa_id' => $mhs2->id,
                        'nim_mahasiswa' => $mhs2->nim,
                        'nama_mahasiswa' => $mhs2->nama_lengkap,
                        'program_studi_id' => $mhs2->program_studi_id,
                        'mata_kuliah_id' => $mk2?->id,
                        'peran_dalam_tim' => 'anggota',
                        'tugas_kegiatan' => 'Preprocessing dataset akademik dan pengembangan antarmuka web uji coba.',
                    ] : null,
                ])),
                'mitra' => [
                    [
                        'tipe_mitra_id' => $tipeMitraIndustri,
                        'jenis_mitra_id' => $jenisMitraLokal,
                        'nama_mitra' => 'PT Solo Digital Solusindo',
                        'nama_pimpinan' => 'Rizky Pratama, S.Kom.',
                        'jabatan_pimpinan' => 'Head of Engineering',
                        'alamat_mitra' => 'Jl. Adi Sucipto No. 88, Karanganyar',
                        'jarak_mitra_pt' => 12,
                        'kontribusi_pendanaan' => 0,
                        'bidang_masalah' => 'Pengujian skalabilitas arsitektur sistem informasi dan validasi industri.',
                    ],
                ],
                'target_luaran' => [
                    [
                        'kategori_luaran_id' => $katJurnalNas,
                        'jenis_luaran_id' => $jnsArtikelNas,
                        'deskripsi' => 'Publikasi Artikel Ilmiah pada Jurnal Nasional Terakreditasi SINTA 2/3',
                    ],
                    [
                        'kategori_luaran_id' => $katHki,
                        'jenis_luaran_id' => $jnsHakCipta,
                        'deskripsi' => 'Sertifikat Hak Cipta Program Komputer Sistem Rekomendasi Studi',
                    ],
                ],
                'sumber_dana' => [
                    [
                        'sumber_dana_id' => $sumberDanaInternal,
                        'jumlah' => 12000000,
                        'keterangan' => 'Dana Hibah Penelitian Internal Politeknik Indonusa Surakarta',
                    ],
                ],
                'mata_kuliah_integrasi' => $mk2 ? [
                    [
                        'mata_kuliah_id' => $mk2->id,
                        'program_studi_id' => $prodiTrpl->id,
                        'kode_mata_kuliah' => $mk2->kode_mk,
                        'nama_mata_kuliah' => 'Kecerdasan Buatan & Pembelajaran Mesin',
                        'deskripsi' => 'Bahan ajar modul praktikum model rekomendasi OBE',
                    ],
                ] : [],
            ]);

            $pen->update(['file_proposal' => $pdfPenPath]);
        }
    }

    private function makeSampleProposalPdf(string $jenis, string $judul, string $ketua): string
    {
        $options = new Options;
        $options->set('defaultFont', 'Times-Roman');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(
            "<html><body style='font-family: Times New Roman; padding: 30px;'>
                <h2 style='text-align:center;'>{$jenis}</h2>
                <h3 style='text-align:center;'>{$judul}</h3>
                <p><strong>Ketua Pengusul:</strong> {$ketua}</p>
                <p>Dokumen usulan lengkap untuk pengujian alur SIPPM (Daftar Proposal -> Evaluasi Reviewer Prodi &amp; LPPM -> Form Penilaian -> Pengumuman Hibah -> Kontrak Penelitian &amp; Upload Scan Kontrak).</p>
            </body></html>"
        );
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
