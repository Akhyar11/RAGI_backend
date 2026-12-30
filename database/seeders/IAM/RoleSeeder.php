<?php

namespace Database\Seeders\IAM;

use Illuminate\Database\Seeder;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RoleSeeder extends Seeder
{
    public const HUMAS_MARKETING = 'humas_marketing';

    public function run(): void
    {
        Schema::disableForeignKeyConstraints();
        DB::table('core_role_permissions')->truncate();
        DB::table('core_roles')->truncate();
        Schema::enableForeignKeyConstraints();

        $roles = [
            [
                'name' => 'Super Administrator',
                'slug' => 'superadmin',
                'description' => 'Akses penuh tanpa batas ke seluruh ekosistem SSO dan semua modul aplikasi universitas',
            ],
            [
                'name' => 'Administrator',
                'slug' => 'admin',
                'description' => 'Administrator tingkat tinggi dengan akses ke manajemen pengguna dan sistem',
            ],
            [
                'name' => 'Admin SIMPEG',
                'slug' => 'admin_simpeg',
                'description' => 'Administrator penuh Sistem Informasi Manajemen Kepegawaian (SIMPEG)',
            ],
            [
                'name' => 'Operator SDM',
                'slug' => 'operator_sdm',
                'description' => 'Staf operasional kepegawaian, pengelola dokumen e-file, presensi, & cuti',
            ],
            [
                'name' => 'Dosen Pengajar',
                'slug' => 'dosen',
                'description' => 'Tenaga pengajar dengan akses Portal Mandiri Dosen, BKD, & Usulan JAD',
            ],
            [
                'name' => 'Tenaga Kependidikan',
                'slug' => 'tendik',
                'description' => 'Staf pendukung administrasi dengan akses Portal Mandiri Tendik, Presensi, & Cuti',
            ],
            [
                'name' => 'Magang',
                'slug' => 'magang',
                'description' => 'Peserta magang (termasuk mahasiswa magang) dengan akses absensi tanpa masuk ke rekap bundle & payroll',
            ],
            [
                'name' => 'Humas / Marketing',
                'slug' => self::HUMAS_MARKETING,
                'description' => 'Staf Humas dan Marketing dengan akses portal mandiri pegawai, pengajuan izin parsial (termasuk Presentasi Humas), dan presensi.',
            ],
            [
                'name' => 'Admin LPPM (SIPPM)',
                'slug' => 'admin_lppm',
                'description' => 'Administrator Lembaga Penelitian & Pengabdian Masyarakat (Pengelola Master, Kontrak, & Keuangan SIPPM)',
            ],
            [
                'name' => 'Admin SIPPM Prodi',
                'slug' => 'admin_sippm_prodi',
                'description' => 'Admin SIPPM tingkat Program Studi yang bertugas mengevaluasi & memverifikasi proposal prodi binaannya',
            ],
            [
                'name' => 'Reviewer SIPPM',
                'slug' => 'reviewer_sippm',
                'description' => 'Tim penilai desk evaluation & verifikator kelayakan proposal riset serta luaran',
            ],
            [
                'name' => 'Reviewer Eksternal SIPPM',
                'slug' => 'reviewer_eksternal_sippm',
                'description' => 'Reviewer eksternal dari perguruan tinggi luar (Sains / Soshum) untuk evaluasi isi proposal Tahap 3',
            ],
            [
                'name' => 'Mahasiswa',
                'slug' => 'mahasiswa',
                'description' => 'Pengguna SSO Portal Mahasiswa (Akses SIAKAD, KRS, KHS, & Portofolio OBE)',
            ],
            [
                'name' => 'Calon Mahasiswa',
                'slug' => 'calon_mhs',
                'description' => 'Pendaftar Sistem Penerimaan Mahasiswa Baru (SPMB)',
            ],
            [
                'name' => 'Pimpinan Kampus / WR II / Direktur Keuangan',
                'slug' => 'pimpinan',
                'description' => 'Pimpinan eksekutif universitas dengan wewenang approval tagihan, pencairan dana, & dispensasi keuangan',
            ],
            [
                'name' => 'Operator SIKEU',
                'slug' => 'operator_sikeu',
                'description' => 'Staf keuangan operasional SIKEU, pengelola tagihan, jurnal akuntansi, & pelaporan pajak',
            ],
            [
                'name' => 'Kabag Keuangan',
                'slug' => 'kabag_keuangan',
                'description' => 'Kepala Bagian Keuangan, penanggung jawab kas utama, verifikator pengeluaran & dispensasi',
            ],
            [
                'name' => 'Admin SINAPRA',
                'slug' => 'admin_sarpras',
                'description' => 'Administrator Sarana & Prasarana, pengelola aset, ruangan, maintenance, & pengadaan barang',
            ],
            [
                'name' => 'Admin Laboratorium',
                'slug' => 'admin_laboratorium',
                'description' => 'Pengelola operasional laboratorium, aset lab, peminjaman alat lab, & tiket perbaikan lab binaan',
            ],
            [
                'name' => 'Admin SIAKAD (BAAK)',
                'slug' => 'admin_siakad',
                'description' => 'Administrator Sistem Informasi Akademik & Kurikulum (BAAK/Akademik)',
            ],
            [
                'name' => 'Admin SPMB',
                'slug' => 'admin_spmb',
                'description' => 'Administrator Penerimaan Mahasiswa Baru (SPMB)',
            ],
            [
                'name' => 'Admin Keuangan Akuntansi',
                'slug' => 'admin_keuangan_akuntansi',
                'description' => 'Staf keuangan bidang akuntansi: Jurnal Umum, Buku Besar, COA, laporan, & rekening',
            ],
            [
                'name' => 'Admin Keuangan Pembayaran Mahasiswa',
                'slug' => 'admin_keuangan_pembayaran',
                'description' => 'Staf keuangan bidang pembayaran mahasiswa: tagihan, kasir, validasi manual, & gateway',
            ],
            [
                'name' => 'Petugas Kas Kecil',
                'slug' => 'petugas_kas_kecil',
                'description' => 'Petugas pengelola kas kecil (petty cash) unit: input transaksi keluar, lihat saldo, & mengajukan kas langsung',
            ],
            [
                'name' => 'Auditor Keuangan',
                'slug' => 'auditor_keuangan',
                'description' => 'Auditor internal keuangan: akses baca-saja data SIKEU, serta hak khusus mengelola alias akun pelaporan pajak dan mode publikasinya; tanpa hak ubah transaksi/approve',
            ],
        ];

        foreach ($roles as $role) {
            Role::create([
                'name' => $role['name'],
                'slug' => $role['slug'],
                'description' => $role['description'],
                'is_active' => true,
            ]);
        }

        if (Schema::hasTable('core_system_settings')) {
            DB::table('core_system_settings')->updateOrInsert(
                ['key' => 'superadmin_role'],
                ['value' => 'superadmin', 'description' => 'Role slug for Super Administrator']
            );
            DB::table('core_system_settings')->updateOrInsert(
                ['key' => 'restricted_role_ids'],
                ['value' => '[]', 'description' => 'Daftar ID role (JSON array) yang disembunyikan dari daftar roles untuk non-pengelola IAM']
            );
        }
    }
}
