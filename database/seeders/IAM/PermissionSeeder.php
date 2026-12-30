<?php

namespace Database\Seeders\IAM;

use Illuminate\Database\Seeder;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RolePermission;

class PermissionSeeder extends Seeder
{
    public const HUMAS_MARKETING_PERMISSIONS = [
        'simpeg.dashboard.read',
        'simpeg.pegawai.read',
        'simpeg.dokumen.read', 'simpeg.dokumen.create', 'simpeg.dokumen.update', 'simpeg.dokumen.delete',
        'simpeg.cuti.read', 'simpeg.cuti.create',
        'simpeg.presensi.read', 'simpeg.presensi.create',
        'simpeg.payroll.read',
        'simpeg.kompetensi.read', 'simpeg.kompetensi.create', 'simpeg.kompetensi.update', 'simpeg.kompetensi.delete',
        'simpeg.surat_tugas.read', 'simpeg.surat_tugas.create', 'simpeg.surat_tugas.update',
        'simpeg.izin_kerja.read', 'simpeg.izin_kerja.create', 'simpeg.izin_kerja.update', 'simpeg.izin_kerja.delete',
        'simpeg.sk_pegawai.read', 'simpeg.sk_pegawai.create', 'simpeg.sk_pegawai.update',
        'simpeg.kebijakan_pedoman.read',
        'simpeg.kinerja.read', 'simpeg.kinerja.create',
        'sikeu.pengajuan.read', 'sikeu.pengajuan.create',
    ];

    public function run(): void
    {
        // PENTING: TIDAK melakukan truncate pada core_permissions / core_role_permissions.
        // Truncate akan meng-reset auto-increment ID permission, sedangkan
        // core_menus.permission_id menyimpan FK numerik — akibatnya relasi menu
        // menjadi stale dan menunjuk permission yang salah (mis. spmb.manage
        // bergeser ke sinapra.aset.create). Gunakan upsert idempoten agar ID stabil.

        $permissions = [
            // ── MODUL SSO (IAM) ───────────────────────────────────
            ['name' => 'Lihat User SSO', 'slug' => 'iam.users.read', 'module' => 'iam', 'action' => 'read', 'description' => 'Melihat daftar pengguna portal SSO'],
            ['name' => 'Tambah User SSO', 'slug' => 'iam.users.create', 'module' => 'iam', 'action' => 'create', 'description' => 'Mendaftarkan akun pengguna baru'],
            ['name' => 'Ubah User SSO', 'slug' => 'iam.users.update', 'module' => 'iam', 'action' => 'update', 'description' => 'Mengubah profil & data pengguna'],
            ['name' => 'Hapus User SSO', 'slug' => 'iam.users.delete', 'module' => 'iam', 'action' => 'delete', 'description' => 'Menghapus akun pengguna dari portal SSO'],

            ['name' => 'Lihat Role Akses', 'slug' => 'iam.roles.read', 'module' => 'iam', 'action' => 'read', 'description' => 'Melihat daftar master role akses'],
            ['name' => 'Tambah Role Akses', 'slug' => 'iam.roles.create', 'module' => 'iam', 'action' => 'create', 'description' => 'Membuat struktur role baru'],
            ['name' => 'Ubah Role Akses', 'slug' => 'iam.roles.update', 'module' => 'iam', 'action' => 'update', 'description' => 'Mengubah deskripsi & data role'],
            ['name' => 'Hapus Role Akses', 'slug' => 'iam.roles.delete', 'module' => 'iam', 'action' => 'delete', 'description' => 'Menghapus master role dari sistem'],

            ['name' => 'Lihat Permission Akses', 'slug' => 'iam.permissions.read', 'module' => 'iam', 'action' => 'read', 'description' => 'Melihat daftar permission granular'],
            ['name' => 'Kelola Role ↔ Permission', 'slug' => 'iam.permissions.manage', 'module' => 'iam', 'action' => 'update', 'description' => 'Mengatur pemetaan permission pada setiap role'],
            ['name' => 'Kelola User ↔ Role', 'slug' => 'iam.user_roles.manage', 'module' => 'iam', 'action' => 'update', 'description' => 'Memasangkan role kepada akun pengguna'],

            ['name' => 'Monitor Sesi Perangkat', 'slug' => 'iam.sessions.read', 'module' => 'iam', 'action' => 'read', 'description' => 'Memantau sesi login & perangkat aktif'],
            ['name' => 'Force Logout Sesi', 'slug' => 'iam.sessions.delete', 'module' => 'iam', 'action' => 'delete', 'description' => 'Memutus secara paksa sesi perangkat terhubung'],
            ['name' => 'Lihat Pusat Pengaduan', 'slug' => 'iam.helpdesk.read', 'module' => 'iam', 'action' => 'read', 'description' => 'Melihat seluruh percakapan pengaduan pengguna'],
            ['name' => 'Balas Pengaduan', 'slug' => 'iam.helpdesk.manage', 'module' => 'iam', 'action' => 'update', 'description' => 'Membalas percakapan pengaduan sebagai Unit TI'],
            ['name' => 'Lihat Audit Logs', 'slug' => 'iam.audit_logs.read', 'module' => 'iam', 'action' => 'read', 'description' => 'Melihat log rekam jejak aktivitas sistem'],
            ['name' => 'Lihat Pengaturan API', 'slug' => 'iam.api_integration.read', 'module' => 'iam', 'action' => 'read', 'description' => 'Melihat daftar dan status integrasi API eksternal'],
            ['name' => 'Kelola Pengaturan API', 'slug' => 'iam.api_integration.manage', 'module' => 'iam', 'action' => 'update', 'description' => 'Mengubah URL/token serta menguji dan menjalankan sinkronisasi API integrasi'],
            ['name' => 'Kelola Pengaturan Sistem', 'slug' => 'iam.settings.update', 'module' => 'iam', 'action' => 'update', 'description' => 'Mengatur konfigurasi global sistem, mailer, storage, dan visual branding'],
            ['name' => 'Lihat Laporan SPMB', 'slug' => 'spmb.laporan.read', 'module' => 'spmb', 'action' => 'read', 'description' => 'Melihat statistik dan laporan SPMB'],
            ['name' => 'Export Laporan SPMB', 'slug' => 'spmb.laporan.export', 'module' => 'spmb', 'action' => 'read', 'description' => 'Mengekspor laporan SPMB'],

            // ── MODUL SIMPEG ──────────────────────────────────────
            ['name' => 'Lihat Dashboard SIMPEG', 'slug' => 'simpeg.dashboard.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Membuka dashboard utama SIMPEG'],
            ['name' => 'Lihat Unit Kerja', 'slug' => 'simpeg.unit_kerja.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat daftar & hierarki unit kerja'],
            ['name' => 'Tambah Unit Kerja', 'slug' => 'simpeg.unit_kerja.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Menambah unit kerja baru'],
            ['name' => 'Ubah Unit Kerja', 'slug' => 'simpeg.unit_kerja.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengubah data unit kerja'],
            ['name' => 'Hapus Unit Kerja', 'slug' => 'simpeg.unit_kerja.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus data unit kerja'],
            ['name' => 'Lihat Jabatan & JAD', 'slug' => 'simpeg.jabatan.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat daftar master jabatan & JAD (Jabatan Akademik Dosen)'],
            ['name' => 'Tambah Jabatan & JAD', 'slug' => 'simpeg.jabatan.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Menambah master jabatan & JAD baru'],
            ['name' => 'Ubah Jabatan & JAD', 'slug' => 'simpeg.jabatan.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengubah data master jabatan & JAD'],
            ['name' => 'Hapus Jabatan & JAD', 'slug' => 'simpeg.jabatan.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus data master jabatan & JAD'],
            ['name' => 'Lihat Data Pegawai', 'slug' => 'simpeg.pegawai.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat direktori & profil pegawai'],
            ['name' => 'Tambah Data Pegawai', 'slug' => 'simpeg.pegawai.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Menambah data pegawai baru'],
            ['name' => 'Ubah Data Pegawai', 'slug' => 'simpeg.pegawai.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengubah biodata & profil pegawai'],
            ['name' => 'Hapus Data Pegawai', 'slug' => 'simpeg.pegawai.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus data pegawai'],
            ['name' => 'Lihat Dokumen E-File', 'slug' => 'simpeg.dokumen.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat berkas arsip digital pegawai'],
            ['name' => 'Tambah Dokumen E-File', 'slug' => 'simpeg.dokumen.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Mengunggah arsip dokumen digital baru'],
            ['name' => 'Ubah Dokumen E-File', 'slug' => 'simpeg.dokumen.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengubah metadata & verifikasi dokumen'],
            ['name' => 'Hapus Dokumen E-File', 'slug' => 'simpeg.dokumen.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus arsip dokumen digital'],
            ['name' => 'Lihat Pengajuan Cuti', 'slug' => 'simpeg.cuti.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat permohonan & riwayat cuti'],
            ['name' => 'Tambah Pengajuan Cuti', 'slug' => 'simpeg.cuti.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Mengajukan permohonan cuti baru'],
            ['name' => 'Ubah Pengajuan Cuti', 'slug' => 'simpeg.cuti.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Memproses & mengubah status persetujuan cuti'],
            ['name' => 'Hapus Pengajuan Cuti', 'slug' => 'simpeg.cuti.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus permohonan cuti'],
            ['name' => 'Persetujuan Pengajuan Cuti', 'slug' => 'simpeg.cuti.approve', 'module' => 'simpeg', 'action' => 'approve', 'description' => 'Menyetujui atau menolak permohonan cuti pegawai'],
            ['name' => 'Kelola Cuti & Master Cuti', 'slug' => 'simpeg.cuti.manage', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengelola seluruh pengajuan cuti pegawai serta master jenis cuti & izin'],
            ['name' => 'Lihat Absensi & Presensi', 'slug' => 'simpeg.presensi.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat rekap & log presensi harian'],
            ['name' => 'Tambah Absensi & Presensi', 'slug' => 'simpeg.presensi.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Mencatat log presensi pegawai'],
            ['name' => 'Ubah Absensi & Presensi', 'slug' => 'simpeg.presensi.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengubah log & koreksi absensi'],
            ['name' => 'Hapus Absensi & Presensi', 'slug' => 'simpeg.presensi.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus log absensi pegawai'],
            ['name' => 'Lihat Monitoring Presensi Pengajaran', 'slug' => 'simpeg.presensi.pengajaran.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat rekap pertemuan dan kelengkapan presensi dosen dari LMS/SIAKAD'],
            ['name' => 'Kelola Cut-off Presensi Pengajaran', 'slug' => 'simpeg.presensi.pengajaran.manage', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengatur cut-off periode serta memberikan atau mencabut izin khusus pengisian presensi'],
            ['name' => 'Lihat Slip Gaji & Payroll', 'slug' => 'simpeg.payroll.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat daftar & rincian slip gaji'],
            ['name' => 'Tambah Slip Gaji & Payroll', 'slug' => 'simpeg.payroll.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Menerbitkan slip gaji baru'],
            ['name' => 'Ubah Slip Gaji & Payroll', 'slug' => 'simpeg.payroll.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengubah status & rincian payroll'],
            ['name' => 'Hapus Slip Gaji & Payroll', 'slug' => 'simpeg.payroll.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus data slip gaji'],
            ['name' => 'Lihat Usulan JAD (KUM)', 'slug' => 'simpeg.usulan_jafung.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat daftar usulan JAD (Jabatan Akademik Dosen)'],
            ['name' => 'Tambah Usulan JAD (KUM)', 'slug' => 'simpeg.usulan_jafung.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Mengajukan usulan JAD dosen baru'],
            ['name' => 'Ubah Usulan JAD (KUM)', 'slug' => 'simpeg.usulan_jafung.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Memverifikasi & menilai usulan JAD dosen'],
            ['name' => 'Hapus Usulan JAD (KUM)', 'slug' => 'simpeg.usulan_jafung.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus berkas usulan JAD dosen'],
            ['name' => 'Lihat Kinerja SKP & BKD', 'slug' => 'simpeg.kinerja.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat hasil evaluasi kinerja SKP/BKD'],
            ['name' => 'Tambah Kinerja SKP & BKD', 'slug' => 'simpeg.kinerja.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Menginput skor evaluasi kinerja baru'],
            ['name' => 'Ubah Kinerja SKP & BKD', 'slug' => 'simpeg.kinerja.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengubah skor & predikat evaluasi kinerja'],
            ['name' => 'Hapus Kinerja SKP & BKD', 'slug' => 'simpeg.kinerja.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus laporan evaluasi kinerja'],
            ['name' => 'Lihat Kompetensi Pegawai', 'slug' => 'simpeg.kompetensi.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat sertifikasi, tes & riwayat pelatihan'],
            ['name' => 'Tambah Kompetensi Pegawai', 'slug' => 'simpeg.kompetensi.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Menambahkan data sertifikasi, tes, atau pelatihan baru'],
            ['name' => 'Ubah Kompetensi Pegawai', 'slug' => 'simpeg.kompetensi.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengubah data riwayat kompetensi pegawai'],
            ['name' => 'Hapus Kompetensi Pegawai', 'slug' => 'simpeg.kompetensi.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus data riwayat kompetensi pegawai'],
            ['name' => 'Kelola & Rekap Kompetensi Seluruh Pegawai', 'slug' => 'simpeg.kompetensi.manage', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Mengakses pencarian dan rekap kompetensi untuk akreditasi'],
            ['name' => 'Lihat Surat Tugas & LPJ', 'slug' => 'simpeg.surat_tugas.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat daftar pengajuan surat tugas & laporan LPJ'],
            ['name' => 'Tambah Surat Tugas', 'slug' => 'simpeg.surat_tugas.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Mengajukan permohonan surat tugas dinas luar'],
            ['name' => 'Ubah Surat Tugas', 'slug' => 'simpeg.surat_tugas.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengubah data surat tugas atau mengunggah LPJ'],
            ['name' => 'Hapus Surat Tugas', 'slug' => 'simpeg.surat_tugas.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus pengajuan surat tugas'],
            ['name' => 'Approve & Terbitkan Surat Tugas', 'slug' => 'simpeg.surat_tugas.approve', 'module' => 'simpeg', 'action' => 'approve', 'description' => 'Menyetujui, memberi nomor resmi, dan menerbitkan surat tugas'],
            ['name' => 'Lihat Izin Jam Kerja', 'slug' => 'simpeg.izin_kerja.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat permohonan izin jam kerja / dinas parsial'],
            ['name' => 'Tambah Izin Jam Kerja', 'slug' => 'simpeg.izin_kerja.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Mengajukan izin keluar kantor / terlambat / pulang awal'],
            ['name' => 'Ubah Izin Jam Kerja', 'slug' => 'simpeg.izin_kerja.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengubah draf permohonan izin jam kerja'],
            ['name' => 'Hapus Izin Jam Kerja', 'slug' => 'simpeg.izin_kerja.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus permohonan izin jam kerja'],
            ['name' => 'Persetujuan Izin Jam Kerja', 'slug' => 'simpeg.izin_kerja.approve', 'module' => 'simpeg', 'action' => 'approve', 'description' => 'Menyetujui atau menolak permohonan izin jam kerja'],
            ['name' => 'Lihat Arsip SK Pegawai', 'slug' => 'simpeg.sk_pegawai.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat repositori SK kepegawaian & penugasan'],
            ['name' => 'Tambah / Laporkan SK Pegawai', 'slug' => 'simpeg.sk_pegawai.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Mengunggah dan melaporkan SK baru secara mandiri'],
            ['name' => 'Ubah SK Pegawai', 'slug' => 'simpeg.sk_pegawai.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengubah data arsip SK pegawai'],
            ['name' => 'Verifikasi SK Pegawai', 'slug' => 'simpeg.sk_pegawai.verify', 'module' => 'simpeg', 'action' => 'approve', 'description' => 'Memverifikasi atau menolak keabsahan SK pegawai'],
            ['name' => 'Lihat Master Tanda Tangan', 'slug' => 'simpeg.tanda_tangan.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat daftar master tanda tangan digital pegawai'],
            ['name' => 'Tambah Master Tanda Tangan', 'slug' => 'simpeg.tanda_tangan.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Menambahkan berkas tanda tangan digital pegawai baru'],
            ['name' => 'Ubah Master Tanda Tangan', 'slug' => 'simpeg.tanda_tangan.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengubah data atau status aktif tanda tangan digital pegawai'],
            ['name' => 'Hapus Master Tanda Tangan', 'slug' => 'simpeg.tanda_tangan.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus tanda tangan digital pegawai'],
            ['name' => 'Lihat Nomor Surat SIMPEG', 'slug' => 'simpeg.nomor_surat.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat riwayat dan nomor surat resmi pegawai'],
            ['name' => 'Ajukan Permohonan Nomor Surat SIMPEG', 'slug' => 'simpeg.nomor_surat.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Mengajukan nomor surat resmi baru dari SIMPEG'],
            ['name' => 'Unggah Scan Berkas Surat SIMPEG', 'slug' => 'simpeg.nomor_surat.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengunggah dan memperbarui berkas scan surat resmi pegawai'],
            ['name' => 'Hapus Arsip Nomor Surat SIMPEG', 'slug' => 'simpeg.nomor_surat.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus arsip nomor surat SIMPEG'],
            ['name' => 'Lihat Surat Peringatan', 'slug' => 'simpeg.surat_peringatan.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat daftar surat peringatan kepegawaian'],
            ['name' => 'Kelola Surat Peringatan', 'slug' => 'simpeg.surat_peringatan.manage', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengelola dan membatalkan surat peringatan kepegawaian'],
            ['name' => 'Lihat Kebijakan & Pedoman', 'slug' => 'simpeg.kebijakan_pedoman.read', 'module' => 'simpeg', 'action' => 'read', 'description' => 'Melihat daftar dan dokumen kebijakan dan pedoman kepegawaian'],
            ['name' => 'Tambah Kebijakan & Pedoman', 'slug' => 'simpeg.kebijakan_pedoman.create', 'module' => 'simpeg', 'action' => 'create', 'description' => 'Menambahkan kebijakan dan pedoman kepegawaian baru'],
            ['name' => 'Ubah Kebijakan & Pedoman', 'slug' => 'simpeg.kebijakan_pedoman.update', 'module' => 'simpeg', 'action' => 'update', 'description' => 'Mengubah data kebijakan dan pedoman kepegawaian'],
            ['name' => 'Hapus Kebijakan & Pedoman', 'slug' => 'simpeg.kebijakan_pedoman.delete', 'module' => 'simpeg', 'action' => 'delete', 'description' => 'Menghapus data kebijakan dan pedoman kepegawaian'],

            // ── MODUL SIPPM ───────────────────────────────────────
            ['name' => 'Lihat Dashboard SIPPM', 'slug' => 'sippm.dashboard.read', 'module' => 'sippm', 'action' => 'read', 'description' => 'Melihat dashboard utama & metrik IKU SIPPM'],
            ['name' => 'Lihat Master Skema', 'slug' => 'sippm.skema.read', 'module' => 'sippm', 'action' => 'read', 'description' => 'Melihat daftar master skema kegiatan'],
            ['name' => 'Tambah Master Skema', 'slug' => 'sippm.skema.create', 'module' => 'sippm', 'action' => 'create', 'description' => 'Menambah master skema kegiatan baru'],
            ['name' => 'Ubah Master Skema', 'slug' => 'sippm.skema.update', 'module' => 'sippm', 'action' => 'update', 'description' => 'Mengubah data master skema kegiatan'],
            ['name' => 'Hapus Master Skema', 'slug' => 'sippm.skema.delete', 'module' => 'sippm', 'action' => 'delete', 'description' => 'Menghapus master skema kegiatan'],
            ['name' => 'Lihat Master Periode', 'slug' => 'sippm.periode.read', 'module' => 'sippm', 'action' => 'read', 'description' => 'Melihat daftar periode hibah tahunan'],
            ['name' => 'Tambah Master Periode', 'slug' => 'sippm.periode.create', 'module' => 'sippm', 'action' => 'create', 'description' => 'Menambah periode hibah baru'],
            ['name' => 'Ubah Master Periode', 'slug' => 'sippm.periode.update', 'module' => 'sippm', 'action' => 'update', 'description' => 'Mengubah jadwal & data periode hibah'],
            ['name' => 'Hapus Master Periode', 'slug' => 'sippm.periode.delete', 'module' => 'sippm', 'action' => 'delete', 'description' => 'Menghapus periode hibah'],
            ['name' => 'Lihat Pengumuman Hibah', 'slug' => 'sippm.pengumuman.read', 'module' => 'sippm', 'action' => 'read', 'description' => 'Melihat daftar pengumuman hibah'],
            ['name' => 'Tambah Pengumuman Hibah', 'slug' => 'sippm.pengumuman.create', 'module' => 'sippm', 'action' => 'create', 'description' => 'Membuat draf surat pengumuman hibah baru'],
            ['name' => 'Ubah Pengumuman Hibah', 'slug' => 'sippm.pengumuman.update', 'module' => 'sippm', 'action' => 'update', 'description' => 'Mengubah data pengumuman hibah'],
            ['name' => 'Publish Pengumuman Hibah', 'slug' => 'sippm.pengumuman.publish', 'module' => 'sippm', 'action' => 'update', 'description' => 'Mempublish pengumuman hibah'],
            ['name' => 'Hapus Pengumuman Hibah', 'slug' => 'sippm.pengumuman.delete', 'module' => 'sippm', 'action' => 'delete', 'description' => 'Menghapus pengumuman hibah'],
            ['name' => 'Lihat Standar IKU 5 Prodi', 'slug' => 'sippm.iku5.read', 'module' => 'sippm', 'action' => 'read', 'description' => 'Melihat daftar standar IKU 5 per program studi'],
            ['name' => 'Tambah Standar IKU 5 Prodi', 'slug' => 'sippm.iku5.create', 'module' => 'sippm', 'action' => 'create', 'description' => 'Menambah target standar IKU 5 prodi'],
            ['name' => 'Ubah Standar IKU 5 Prodi', 'slug' => 'sippm.iku5.update', 'module' => 'sippm', 'action' => 'update', 'description' => 'Mengubah target standar IKU 5 prodi'],
            ['name' => 'Hapus Standar IKU 5 Prodi', 'slug' => 'sippm.iku5.delete', 'module' => 'sippm', 'action' => 'delete', 'description' => 'Menghapus standar IKU 5 prodi'],
            ['name' => 'Lihat Rubrik Indikator Penilaian', 'slug' => 'sippm.rubrik.read', 'module' => 'sippm', 'action' => 'read', 'description' => 'Melihat daftar indikator rubrik penilaian'],
            ['name' => 'Tambah Rubrik Indikator Penilaian', 'slug' => 'sippm.rubrik.create', 'module' => 'sippm', 'action' => 'create', 'description' => 'Menambah indikator rubrik penilaian baru'],
            ['name' => 'Ubah Rubrik Indikator Penilaian', 'slug' => 'sippm.rubrik.update', 'module' => 'sippm', 'action' => 'update', 'description' => 'Mengubah indikator rubrik penilaian'],
            ['name' => 'Hapus Rubrik Indikator Penilaian', 'slug' => 'sippm.rubrik.delete', 'module' => 'sippm', 'action' => 'delete', 'description' => 'Menghapus indikator rubrik penilaian'],
            ['name' => 'Lihat Kontrak SPK', 'slug' => 'sippm.kontrak.read', 'module' => 'sippm', 'action' => 'read', 'description' => 'Melihat daftar kontrak perjanjian kerja hibah'],
            ['name' => 'Tambah Kontrak SPK', 'slug' => 'sippm.kontrak.create', 'module' => 'sippm', 'action' => 'create', 'description' => 'Menerbitkan kontrak perjanjian hibah baru'],
            ['name' => 'Ubah Kontrak SPK', 'slug' => 'sippm.kontrak.update', 'module' => 'sippm', 'action' => 'update', 'description' => 'Mengubah rincian & status kontrak hibah'],
            ['name' => 'Hapus Kontrak SPK', 'slug' => 'sippm.kontrak.delete', 'module' => 'sippm', 'action' => 'delete', 'description' => 'Menghapus kontrak perjanjian hibah'],
            ['name' => 'Lihat Proposal Usulan', 'slug' => 'sippm.proposal.read', 'module' => 'sippm', 'action' => 'read', 'description' => 'Melihat daftar & detail proposal usulan'],
            ['name' => 'Buat Proposal Usulan', 'slug' => 'sippm.proposal.create', 'module' => 'sippm', 'action' => 'create', 'description' => 'Mengajukan proposal riset/PkM baru'],
            ['name' => 'Ubah Proposal Usulan', 'slug' => 'sippm.proposal.update', 'module' => 'sippm', 'action' => 'update', 'description' => 'Mengubah draf proposal usulan'],
            ['name' => 'Hapus Proposal Usulan', 'slug' => 'sippm.proposal.delete', 'module' => 'sippm', 'action' => 'delete', 'description' => 'Menghapus draf proposal usulan'],
            ['name' => 'Submit Proposal Usulan', 'slug' => 'sippm.proposal.submit', 'module' => 'sippm', 'action' => 'update', 'description' => 'Mengirimkan proposal draf ke LPPM'],
            ['name' => 'Penugasan Reviewer Proposal', 'slug' => 'sippm.proposal.assign_reviewer', 'module' => 'sippm', 'action' => 'update', 'description' => 'Menugaskan reviewer ke proposal usulan'],
            ['name' => 'Finalisasi Status Proposal', 'slug' => 'sippm.proposal.finalize', 'module' => 'sippm', 'action' => 'update', 'description' => 'Memutuskan persetujuan & nominal dana hibah'],
            ['name' => 'Lihat Penugasan Reviewer', 'slug' => 'sippm.reviewer.read', 'module' => 'sippm', 'action' => 'read', 'description' => 'Melihat penugasan desk evaluation'],
            ['name' => 'Input Desk Evaluation', 'slug' => 'sippm.reviewer.evaluate', 'module' => 'sippm', 'action' => 'update', 'description' => 'Mengisi rubrik & rekomendasi penilaian proposal'],
            ['name' => 'Lihat Pencairan Dana', 'slug' => 'sippm.pencairan.read', 'module' => 'sippm', 'action' => 'read', 'description' => 'Melihat status pencairan dana & LPJ'],
            ['name' => 'Pengajuan Pencairan Dana', 'slug' => 'sippm.pencairan.request', 'module' => 'sippm', 'action' => 'create', 'description' => 'Mengajukan pencairan dana Termin 1/2'],
            ['name' => 'Verifikasi Pencairan LPJ', 'slug' => 'sippm.pencairan.verify', 'module' => 'sippm', 'action' => 'update', 'description' => 'Memverifikasi kelayakan LPJ & disbursement'],
            ['name' => 'Lihat Portofolio Luaran', 'slug' => 'sippm.luaran.read', 'module' => 'sippm', 'action' => 'read', 'description' => 'Melihat registry publikasi & HKI'],
            ['name' => 'Registrasi Luaran Baru', 'slug' => 'sippm.luaran.create', 'module' => 'sippm', 'action' => 'create', 'description' => 'Mendaftarkan artikel ilmiah atau HKI/paten baru'],
            ['name' => 'Verifikasi Luaran Riset', 'slug' => 'sippm.luaran.verify', 'module' => 'sippm', 'action' => 'update', 'description' => 'Memverifikasi keabsahan publikasi & HKI'],
            ['name' => 'Lihat Hibah Publikasi', 'slug' => 'sippm.hibah_publikasi.read', 'module' => 'sippm', 'action' => 'read', 'description' => 'Melihat daftar dan detail pengajuan hibah publikasi (Syarat LK/GB & Kewajiban LK)'],
            ['name' => 'Ajukan Hibah Publikasi', 'slug' => 'sippm.hibah_publikasi.create', 'module' => 'sippm', 'action' => 'create', 'description' => 'Mengajukan hibah publikasi ilmiah bagi dosen yang memenuhi syarat jabatan fungsional'],
            ['name' => 'Verifikasi Hibah Publikasi', 'slug' => 'sippm.hibah_publikasi.verify', 'module' => 'sippm', 'action' => 'update', 'description' => 'Memverifikasi dokumen dan menetapkan nominal hibah publikasi yang disetujui untuk diteruskan ke SIKEU'],
            ['name' => 'Lihat Master Referensi SIPPM', 'slug' => 'sippm.master.read', 'module' => 'sippm', 'action' => 'read', 'description' => 'Melihat master referensi mitra, luaran, sumber dana, & template'],
            ['name' => 'Tambah Master Referensi SIPPM', 'slug' => 'sippm.master.create', 'module' => 'sippm', 'action' => 'create', 'description' => 'Menambah master referensi mitra, luaran, sumber dana, & template'],
            ['name' => 'Ubah Master Referensi SIPPM', 'slug' => 'sippm.master.update', 'module' => 'sippm', 'action' => 'update', 'description' => 'Mengubah master referensi mitra, luaran, sumber dana, & template'],
            ['name' => 'Hapus Master Referensi SIPPM', 'slug' => 'sippm.master.delete', 'module' => 'sippm', 'action' => 'delete', 'description' => 'Menghapus master referensi mitra, luaran, sumber dana, & template'],

            // ── MODUL SPMB ────────────────────────────────────────
            ['name' => 'Lihat Dashboard SPMB', 'slug' => 'spmb.dashboard.read', 'module' => 'spmb', 'action' => 'read', 'description' => 'Melihat dashboard & pengumuman SPMB'],
            ['name' => 'Lihat Data Pendaftaran SPMB', 'slug' => 'spmb.pendaftaran.read', 'module' => 'spmb', 'action' => 'read', 'description' => 'Melihat data formulir pendaftaran calon mahasiswa'],
            ['name' => 'Pendaftaran SPMB', 'slug' => 'spmb.pendaftaran.create', 'module' => 'spmb', 'action' => 'create', 'description' => 'Mengisi formulir pendaftaran mahasiswa baru'],

            // ── MODUL SIKEU ───────────────────────────────────────
            ['name' => 'Lihat Dashboard SIKEU', 'slug' => 'sikeu.dashboard.read', 'module' => 'sikeu', 'action' => 'read', 'description' => 'Melihat dashboard utama keuangan'],
            ['name' => 'Lihat Nominal Dashboard Keuangan', 'slug' => 'sikeu.dashboard.finance.read', 'module' => 'sikeu', 'action' => 'read', 'description' => 'Melihat metrik dan nominal finansial pada dashboard SIKEU'],
            ['name' => 'Lihat Tagihan', 'slug' => 'sikeu.tagihan.read', 'module' => 'sikeu', 'action' => 'read', 'description' => 'Melihat daftar & rincian tagihan mahasiswa'],
            ['name' => 'Generate Tagihan', 'slug' => 'sikeu.tagihan.create', 'module' => 'sikeu', 'action' => 'create', 'description' => 'Menerbitkan tagihan baru'],
            ['name' => 'Ubah Akses Pembayaran Mahasiswa', 'slug' => 'sikeu.tagihan.update', 'module' => 'sikeu', 'action' => 'update', 'description' => 'Melihat dan mengubah akses pembayaran tagihan mahasiswa, serta mencari mahasiswa untuk koreksi pencocokan'],
            ['name' => 'Bayar Tagihan Mahasiswa', 'slug' => 'sikeu.pembayaran.create', 'module' => 'sikeu', 'action' => 'create', 'description' => 'Melakukan pembayaran / checkout tagihan mahasiswa'],
            ['name' => 'Konfirmasi Hapus Pembayaran Tutup Buku', 'slug' => 'sikeu.pembayaran.auditor_override', 'module' => 'sikeu', 'action' => 'approve', 'description' => 'Konfirmasi Auditor Keuangan untuk menghapus/membatalkan pembayaran loket pada periode buku besar yang sudah ditutup'],
            ['name' => 'Verifikasi Pencocokan Pembayaran Migrasi', 'slug' => 'sikeu.pembayaran.reconcile', 'module' => 'sikeu', 'action' => 'update', 'description' => 'Meninjau dan memutuskan usulan pencocokan transaksi pembayaran migrasi'],
            ['name' => 'Lihat Dispensasi', 'slug' => 'sikeu.dispensasi.read', 'module' => 'sikeu', 'action' => 'read', 'description' => 'Melihat permohonan dispensasi pembayaran'],
            ['name' => 'Pengajuan Dispensasi', 'slug' => 'sikeu.dispensasi.create', 'module' => 'sikeu', 'action' => 'create', 'description' => 'Mengajukan dispensasi penundaan/cicilan'],
            ['name' => 'Approve Dispensasi', 'slug' => 'sikeu.dispensasi.approve', 'module' => 'sikeu', 'action' => 'update', 'description' => 'Menyetujui pengajuan dispensasi'],
            ['name' => 'Reject Dispensasi', 'slug' => 'sikeu.dispensasi.reject', 'module' => 'sikeu', 'action' => 'update', 'description' => 'Menolak pengajuan dispensasi'],
            ['name' => 'Kelola Master Biaya & UKT', 'slug' => 'sikeu.master.manage', 'module' => 'sikeu', 'action' => 'update', 'description' => 'Mengelola jenis biaya & tarif UKT'],
            ['name' => 'Kelola Unit Kas', 'slug' => 'sikeu.kas.manage', 'module' => 'sikeu', 'action' => 'update', 'description' => 'Mengelola kas unit & petty cash'],
            ['name' => 'Kelola Akuntansi & Jurnal', 'slug' => 'sikeu.akuntansi.manage', 'module' => 'sikeu', 'action' => 'update', 'description' => 'Mengelola COA, Jurnal Umum, & Buku Besar'],
            ['name' => 'Lihat Pengajuan Operasional', 'slug' => 'sikeu.pengajuan.read', 'module' => 'sikeu', 'action' => 'read', 'description' => 'Melihat daftar & rincian pengajuan operasional'],
            ['name' => 'Lihat Semua Pengajuan dan Nominal Operasional', 'slug' => 'sikeu.pengajuan.finance.read', 'module' => 'sikeu', 'action' => 'read', 'description' => 'Melihat seluruh pengajuan operasional beserta nominal keuangan'],
            ['name' => 'Buat Pengajuan Operasional', 'slug' => 'sikeu.pengajuan.create', 'module' => 'sikeu', 'action' => 'create', 'description' => 'Membuat pengajuan barang / non-barang baru'],
            ['name' => 'Approve Pengajuan Operasional', 'slug' => 'sikeu.pengajuan.approve', 'module' => 'sikeu', 'action' => 'update', 'description' => 'Menyetujui tahap sarpras / keuangan / direktur'],
            ['name' => 'Reject Pengajuan Operasional', 'slug' => 'sikeu.pengajuan.reject', 'module' => 'sikeu', 'action' => 'update', 'description' => 'Menolak pengajuan operasional'],
            ['name' => 'Verifikasi LPJ Operasional', 'slug' => 'sikeu.lpj.verify', 'module' => 'sikeu', 'action' => 'update', 'description' => 'Memverifikasi LPJ & menerbitkan jurnal realisasi'],
            ['name' => 'Lihat Akuntansi & Jurnal', 'slug' => 'sikeu.akuntansi.read', 'module' => 'sikeu', 'action' => 'read', 'description' => 'Melihat Jurnal Umum, Buku Besar, & COA'],
            ['name' => 'Lihat Laporan Keuangan', 'slug' => 'sikeu.laporan.read', 'module' => 'sikeu', 'action' => 'read', 'description' => 'Melihat laporan keuangan & neraca'],
            ['name' => 'Lihat Pengeluaran Kas', 'slug' => 'sikeu.pengeluaran.read', 'module' => 'sikeu', 'action' => 'read', 'description' => 'Melihat pengeluaran & beban operasional'],
            ['name' => 'Lihat Pemasukan Kas', 'slug' => 'sikeu.pemasukan.read', 'module' => 'sikeu', 'action' => 'read', 'description' => 'Melihat pemasukan kas non-akademik'],
            ['name' => 'Lihat Pajak', 'slug' => 'sikeu.pajak.read', 'module' => 'sikeu', 'action' => 'read', 'description' => 'Melihat data pajak & perpajakan'],
            ['name' => 'Kelola Nama Akun Pelaporan Pajak', 'slug' => 'sikeu.pajak_akun.manage', 'module' => 'sikeu', 'action' => 'update', 'description' => 'Mengelola alias akun dan mode publikasi pelaporan pajak'],
            ['name' => 'Lihat Unit Kas & Rekening', 'slug' => 'sikeu.unitkas.read', 'module' => 'sikeu', 'action' => 'read', 'description' => 'Melihat unit kas & rekening bank'],
            ['name' => 'Kelola Payment Gateway', 'slug' => 'sikeu.paymentgateway.manage', 'module' => 'sikeu', 'action' => 'update', 'description' => 'Mengatur koneksi Xendit / H2H / rekening manual'],
            ['name' => 'Lihat Approval Keuangan', 'slug' => 'sikeu.approval.read', 'module' => 'sikeu', 'action' => 'read', 'description' => 'Melihat antrean approval keuangan'],
            ['name' => 'Approve Keuangan', 'slug' => 'sikeu.approval.approve', 'module' => 'sikeu', 'action' => 'approve', 'description' => 'Menyetujui antrean approval keuangan'],
            ['name' => 'Reject Keuangan', 'slug' => 'sikeu.approval.reject', 'module' => 'sikeu', 'action' => 'approve', 'description' => 'Menolak antrean approval keuangan'],
            ['name' => 'Lihat Kas Kecil', 'slug' => 'sikeu.kaskecil.read', 'module' => 'sikeu', 'action' => 'read', 'description' => 'Melihat unit, saldo, transaksi, & pengajuan kas kecil'],
            ['name' => 'Input Transaksi Kas Kecil', 'slug' => 'sikeu.kaskecil.transaksi', 'module' => 'sikeu', 'action' => 'create', 'description' => 'Mencatat transaksi pengeluaran kas kecil (saldo & jurnal otomatis)'],
            ['name' => 'Ajukan Kas Langsung Kas Kecil', 'slug' => 'sikeu.kaskecil.pengajuan', 'module' => 'sikeu', 'action' => 'create', 'description' => 'Mengajukan pengisian kas langsung / top-up kas kecil'],
            ['name' => 'Approve Kas Langsung Kas Kecil', 'slug' => 'sikeu.kaskecil.approve', 'module' => 'sikeu', 'action' => 'approve', 'description' => 'Menyetujui / menolak pengajuan kas langsung kas kecil'],

            // ── MODUL SINAPRA (SARANA, PRASARANA, & ASET) ─────────────────────────
            ['name' => 'Lihat Dashboard SINAPRA', 'slug' => 'sinapra.dashboard.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat dashboard & ringkasan aset/ruangan'],
            ['name' => 'Lihat Gedung', 'slug' => 'sinapra.gedung.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat daftar & detail data gedung'],
            ['name' => 'Tambah Gedung', 'slug' => 'sinapra.gedung.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Menambah data gedung baru'],
            ['name' => 'Ubah Gedung', 'slug' => 'sinapra.gedung.update', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Mengubah data gedung'],
            ['name' => 'Hapus Gedung', 'slug' => 'sinapra.gedung.delete', 'module' => 'sinapra', 'action' => 'delete', 'description' => 'Menghapus data gedung'],
            ['name' => 'Lihat Ruangan', 'slug' => 'sinapra.ruangan.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat daftar & fasilitas ruangan'],
            ['name' => 'Tambah Ruangan', 'slug' => 'sinapra.ruangan.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Menambah ruangan baru'],
            ['name' => 'Ubah Ruangan', 'slug' => 'sinapra.ruangan.update', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Mengubah data & fasilitas ruangan'],
            ['name' => 'Hapus Ruangan', 'slug' => 'sinapra.ruangan.delete', 'module' => 'sinapra', 'action' => 'delete', 'description' => 'Menghapus data ruangan'],
            ['name' => 'Lihat Kategori Aset', 'slug' => 'sinapra.kategori_aset.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat kategori aset & tarif penyusutan'],
            ['name' => 'Tambah Kategori Aset', 'slug' => 'sinapra.kategori_aset.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Menambah kategori aset baru'],
            ['name' => 'Ubah Kategori Aset', 'slug' => 'sinapra.kategori_aset.update', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Mengubah data kategori aset'],
            ['name' => 'Hapus Kategori Aset', 'slug' => 'sinapra.kategori_aset.delete', 'module' => 'sinapra', 'action' => 'delete', 'description' => 'Menghapus kategori aset'],
            ['name' => 'Lihat Data Aset', 'slug' => 'sinapra.aset.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat daftar & detail inventaris aset'],
            ['name' => 'Tambah Data Aset', 'slug' => 'sinapra.aset.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Menambah barang/aset baru'],
            ['name' => 'Ubah Data Aset', 'slug' => 'sinapra.aset.update', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Mengubah kondisi, status, & nilai aset'],
            ['name' => 'Hapus Data Aset', 'slug' => 'sinapra.aset.delete', 'module' => 'sinapra', 'action' => 'delete', 'description' => 'Menghapus/menghapuskan data aset'],
            ['name' => 'Lihat Master SINAPRA', 'slug' => 'sinapra.master.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat data master referensi SINAPRA'],
            ['name' => 'Kelola Master SINAPRA', 'slug' => 'sinapra.master.manage', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Mengelola data master referensi SINAPRA'],
            ['name' => 'Lihat Tipe Ruangan', 'slug' => 'sinapra.tipe_ruangan.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat master tipe ruangan'],
            ['name' => 'Tambah Tipe Ruangan', 'slug' => 'sinapra.tipe_ruangan.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Menambah master tipe ruangan baru'],
            ['name' => 'Lihat Satuan', 'slug' => 'sinapra.satuan.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat master data satuan'],
            ['name' => 'Tambah Satuan', 'slug' => 'sinapra.satuan.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Menambah master data satuan baru'],
            ['name' => 'Lihat Vendor Rekanan', 'slug' => 'sinapra.vendor.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat master data vendor/rekanan'],
            ['name' => 'Tambah Vendor Rekanan', 'slug' => 'sinapra.vendor.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Menambah master data vendor baru'],
            ['name' => 'Lihat Master Asal Pengadaan', 'slug' => 'sinapra.asal_pengadaan.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat master data asal pengadaan aset'],
            ['name' => 'Tambah Master Asal Pengadaan', 'slug' => 'sinapra.asal_pengadaan.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Menambah master data asal pengadaan aset'],
            ['name' => 'Ubah Master Asal Pengadaan', 'slug' => 'sinapra.asal_pengadaan.update', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Mengubah master data asal pengadaan aset'],
            ['name' => 'Hapus Master Asal Pengadaan', 'slug' => 'sinapra.asal_pengadaan.delete', 'module' => 'sinapra', 'action' => 'delete', 'description' => 'Menghapus master data asal pengadaan aset'],
            ['name' => 'Lihat Kategori BHP', 'slug' => 'sinapra.kategori_bhp.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat master kategori BHP laboratorium'],
            ['name' => 'Tambah Kategori BHP', 'slug' => 'sinapra.kategori_bhp.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Menambah master kategori BHP laboratorium'],
            ['name' => 'Lihat Peminjaman Ruangan', 'slug' => 'sinapra.peminjaman_ruangan.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat permohonan & riwayat peminjaman ruangan'],
            ['name' => 'Ajukan Peminjaman Ruangan', 'slug' => 'sinapra.peminjaman_ruangan.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Mengajukan peminjaman ruangan'],
            ['name' => 'Approve Peminjaman Ruangan', 'slug' => 'sinapra.peminjaman_ruangan.approve', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Menyetujui/menolak peminjaman ruangan'],
            ['name' => 'Hapus Peminjaman Ruangan', 'slug' => 'sinapra.peminjaman_ruangan.delete', 'module' => 'sinapra', 'action' => 'delete', 'description' => 'Batalkan/hapus peminjaman ruangan'],
            ['name' => 'Lihat Peminjaman Aset', 'slug' => 'sinapra.peminjaman_aset.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat permohonan peminjaman aset'],
            ['name' => 'Ajukan Peminjaman Aset', 'slug' => 'sinapra.peminjaman_aset.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Mengajukan peminjaman barang/aset'],
            ['name' => 'Approve Peminjaman Aset', 'slug' => 'sinapra.peminjaman_aset.approve', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Menyetujui & memproses pengembalian aset'],
            ['name' => 'Hapus Peminjaman Aset', 'slug' => 'sinapra.peminjaman_aset.delete', 'module' => 'sinapra', 'action' => 'delete', 'description' => 'Batalkan/hapus peminjaman aset'],
            ['name' => 'Lihat Maintenance Log', 'slug' => 'sinapra.maintenance.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat log tiket perawatan & perbaikan'],
            ['name' => 'Buat Tiket Maintenance', 'slug' => 'sinapra.maintenance.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Melaporkan kerusakan & buat tiket perbaikan'],
            ['name' => 'Ubah Status Maintenance', 'slug' => 'sinapra.maintenance.update', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Mengubah status, biaya, & teknisi perbaikan'],
            ['name' => 'Hapus Maintenance Log', 'slug' => 'sinapra.maintenance.delete', 'module' => 'sinapra', 'action' => 'delete', 'description' => 'Menghapus tiket maintenance'],
            ['name' => 'Lihat Pengajuan Pengadaan', 'slug' => 'sinapra.pengadaan.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat usulan pengadaan barang baru'],
            ['name' => 'Buat Pengajuan Pengadaan', 'slug' => 'sinapra.pengadaan.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Mengajukan usulan pengadaan barang baru'],
            ['name' => 'Ubah / Approve Pengadaan', 'slug' => 'sinapra.pengadaan.approve', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Memproses & menyetujui usulan pengadaan'],
            ['name' => 'Hapus Pengajuan Pengadaan', 'slug' => 'sinapra.pengadaan.delete', 'module' => 'sinapra', 'action' => 'delete', 'description' => 'Menghapus usulan pengadaan barang'],
            ['name' => 'Kelola Penugasan Laboran', 'slug' => 'sinapra.laboran.manage', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Menugaskan staf laboran ke ruangan laboratorium'],
            ['name' => 'Approve Peminjaman Aset Tahap Laboran', 'slug' => 'sinapra.peminjaman_aset.approve_laboran', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Verifikasi dan persetujuan peminjaman aset lab oleh laboran'],
            ['name' => 'Approve Peminjaman Ruangan Tahap Laboran', 'slug' => 'sinapra.peminjaman_ruangan.approve_laboran', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Verifikasi dan persetujuan peminjaman ruangan lab oleh laboran'],
            ['name' => 'Lihat BHP Laboratorium', 'slug' => 'sinapra.bhp.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat daftar bahan habis pakai lab & mutasi stok'],
            ['name' => 'Kelola BHP Laboratorium', 'slug' => 'sinapra.bhp.manage', 'module' => 'sinapra', 'action' => 'update', 'description' => 'CRUD & transaksi mutasi masuk/keluar BHP lab'],
            ['name' => 'Lihat Bebas Tanggungan Lab', 'slug' => 'sinapra.bebas_tanggungan.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat permohonan surat bebas tanggungan lab'],
            ['name' => 'Ajukan Bebas Tanggungan Lab', 'slug' => 'sinapra.bebas_tanggungan.create', 'module' => 'sinapra', 'action' => 'create', 'description' => 'Mengajukan permohonan surat bebas tanggungan lab'],
            ['name' => 'Approve Bebas Tanggungan Lab', 'slug' => 'sinapra.bebas_tanggungan.approve', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Memverifikasi & menyetujui surat bebas tanggungan lab'],
            ['name' => 'Lihat Kalibrasi Alat Lab', 'slug' => 'sinapra.kalibrasi.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat jadwal & sertifikat kalibrasi alat presisi'],
            ['name' => 'Kelola Kalibrasi Alat Lab', 'slug' => 'sinapra.kalibrasi.manage', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Mencatat & memperbarui riwayat kalibrasi alat presisi'],
            ['name' => 'Lihat Stock Opname', 'slug' => 'sinapra.opname.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat daftar & detail sesi stock opname aset'],
            ['name' => 'Kelola Stock Opname', 'slug' => 'sinapra.opname.manage', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Membuat sesi & menginput hasil pemeriksaan stock opname'],
            ['name' => 'Lihat Mutasi Aset', 'slug' => 'sinapra.mutasi.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat riwayat & pengajuan mutasi aset antar-ruang'],
            ['name' => 'Kelola Mutasi Aset', 'slug' => 'sinapra.mutasi.manage', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Mengajukan & menyetujui mutasi aset antar-ruang'],
            ['name' => 'Lihat Disposal Aset', 'slug' => 'sinapra.disposal.read', 'module' => 'sinapra', 'action' => 'read', 'description' => 'Melihat daftar BAP pemusnahan & pelelangan aset'],
            ['name' => 'Kelola Disposal Aset', 'slug' => 'sinapra.disposal.manage', 'module' => 'sinapra', 'action' => 'update', 'description' => 'Mengajukan & memproses BAP pemutihan/disposal aset'],

            // ── MODUL SPMB (PENERIMAAN MAHASISWA BARU) ──────────────────────
            ['name' => 'Portal Calon Mahasiswa', 'slug' => 'spmb.student.read', 'module' => 'spmb', 'action' => 'read', 'description' => 'Akses dashboard & formulir registrasi calon mahasiswa'],
            ['name' => 'Kelola Admin SPMB', 'slug' => 'spmb.manage', 'module' => 'spmb', 'action' => 'update', 'description' => 'Akses penuh pengelolaan data & administrasi SPMB'],
            ['name' => 'Lihat Potongan Calon', 'slug' => 'spmb.potongan.read', 'module' => 'spmb', 'action' => 'read', 'description' => 'Melihat potongan biaya kustom per calon mahasiswa'],
            ['name' => 'Tambah Potongan Calon', 'slug' => 'spmb.potongan.create', 'module' => 'spmb', 'action' => 'create', 'description' => 'Menambahkan potongan biaya kustom per calon mahasiswa'],
            ['name' => 'Ubah Potongan Calon', 'slug' => 'spmb.potongan.update', 'module' => 'spmb', 'action' => 'update', 'description' => 'Mengubah potongan biaya kustom per calon mahasiswa'],
            ['name' => 'Hapus Potongan Calon', 'slug' => 'spmb.potongan.delete', 'module' => 'spmb', 'action' => 'delete', 'description' => 'Menghapus potongan biaya kustom per calon mahasiswa'],
            ['name' => 'Lihat Hasil Seleksi', 'slug' => 'spmb.seleksi.read', 'module' => 'spmb', 'action' => 'read', 'description' => 'Melihat hasil seleksi/kelulusan calon mahasiswa'],
            ['name' => 'Tetapkan Hasil Seleksi', 'slug' => 'spmb.seleksi.update', 'module' => 'spmb', 'action' => 'update', 'description' => 'Menetapkan hasil seleksi/kelulusan calon mahasiswa'],
            ['name' => 'Lihat Ujian & Rekap CBT', 'slug' => 'spmb.cbt.read', 'module' => 'spmb', 'action' => 'read', 'description' => 'Melihat jadwal ujian CBT SPMB dan rekap hasil peserta'],
            ['name' => 'Kelola Bank Soal & Jadwal CBT', 'slug' => 'spmb.cbt.manage', 'module' => 'spmb', 'action' => 'update', 'description' => 'Mengelola kategori, bank soal, periode ujian CBT, dan evaluasi peserta'],

            // ── MODUL SIAKAD (GRANULAR LEVEL PERMISSION) ──────────
            ['name' => 'Lihat Dashboard Akademik', 'slug' => 'siakad.dashboard.read', 'module' => 'siakad', 'action' => 'read', 'description' => 'Melihat dashboard akademik sesuai role'],
            
            // Level Mahasiswa & Dosen & Admin
            ['name' => 'Lihat Jadwal Kuliah & RPS', 'slug' => 'siakad.kelas.read', 'module' => 'siakad', 'action' => 'read', 'description' => 'Melihat jadwal kuliah & dokumen RPS'],
            ['name' => 'Lihat KRS Mahasiswa', 'slug' => 'siakad.krs.read', 'module' => 'siakad', 'action' => 'read', 'description' => 'Melihat kartu rencana studi'],
            ['name' => 'Input KRS Mahasiswa', 'slug' => 'siakad.krs.create', 'module' => 'siakad', 'action' => 'create', 'description' => 'Mengisi rencana studi semester'],
            ['name' => 'Setujui KRS Mahasiswa', 'slug' => 'siakad.krs.approve', 'module' => 'siakad', 'action' => 'approve', 'description' => 'Menyetujui KRS mahasiswa bimbingan wali'],
            ['name' => 'Lihat KHS & Nilai', 'slug' => 'siakad.nilai.read', 'module' => 'siakad', 'action' => 'read', 'description' => 'Melihat kartu hasil studi & transkrip nilai'],
            ['name' => 'Input Nilai Mahasiswa', 'slug' => 'siakad.nilai.manage', 'module' => 'siakad', 'action' => 'update', 'description' => 'Menginput bobot nilai mahasiswa pengampu'],
            ['name' => 'Ajukan Koreksi Nilai', 'slug' => 'siakad.nilai.koreksi.create', 'module' => 'siakad', 'action' => 'create', 'description' => 'Mengajukan koreksi nilai final untuk kelas yang diampu'],
            ['name' => 'Tinjau Koreksi Nilai', 'slug' => 'siakad.nilai.koreksi.approve', 'module' => 'siakad', 'action' => 'approve', 'description' => 'Menyetujui atau menolak pengajuan koreksi nilai pada lingkup program studi'],
            ['name' => 'Lihat Mahasiswa Bimbingan', 'slug' => 'siakad.mahasiswa.read', 'module' => 'siakad', 'action' => 'read', 'description' => 'Melihat direktori mahasiswa wali'],

            // Level Administrator / BAAK Only
            ['name' => 'Kelola Master Fakultas & Prodi', 'slug' => 'siakad.master.manage', 'module' => 'siakad', 'action' => 'update', 'description' => 'Mengelola fakultas, prodi, dan kurikulum OBE'],
            ['name' => 'Kelola Master Mata Kuliah', 'slug' => 'siakad.matakuliah.manage', 'module' => 'siakad', 'action' => 'update', 'description' => 'Mengelola mata kuliah dan prasyarat'],
            ['name' => 'Lihat Kurikulum & Mata Kuliah', 'slug' => 'siakad.kurikulum.read', 'module' => 'siakad', 'action' => 'read', 'description' => 'Melihat daftar kurikulum dan mata kuliah'],
            ['name' => 'Kelola Data Mahasiswa & NIM', 'slug' => 'siakad.mahasiswa.manage', 'module' => 'siakad', 'action' => 'update', 'description' => 'CRUD data mahasiswa dan generate NIM'],
            ['name' => 'Kelola Konversi Transfer', 'slug' => 'siakad.konversi.manage', 'module' => 'siakad', 'action' => 'update', 'description' => 'Input dan persetujuan penyetaraan nilai transfer'],
            ['name' => 'Kelola Data Dosen Pengajar', 'slug' => 'siakad.dosen.manage', 'module' => 'siakad', 'action' => 'update', 'description' => 'CRUD data dosen pengajar & NIDN'],
            ['name' => 'Kelola Buka Kelas & Ruang', 'slug' => 'siakad.kelas.manage', 'module' => 'siakad', 'action' => 'update', 'description' => 'Membuka kelas perkuliahan & alokasi ruang SINAPRA'],
            ['name' => 'Kelola Integrasi Neo Feeder', 'slug' => 'siakad.feeder.manage', 'module' => 'siakad', 'action' => 'update', 'description' => 'Sinkronisasi data ke Neo Feeder PDDIKTI'],
            ['name' => 'Kelola Penerima Beasiswa Mahasiswa', 'slug' => 'siakad.beasiswa.manage', 'module' => 'siakad', 'action' => 'update', 'description' => 'Menetapkan mahasiswa penerima beasiswa'],
            ['name' => 'Plotting Dosen PA', 'slug' => 'siakad.pa.manage', 'module' => 'siakad', 'action' => 'update', 'description' => 'Menetapkan dan mendistribusikan Dosen Pembimbing Akademik (BAAK/Kaprodi)'],
            ['name' => 'Lihat Data Bimbingan PA', 'slug' => 'siakad.pa.read', 'module' => 'siakad', 'action' => 'read', 'description' => 'Melihat catatan, laporan, aktivitas & komposisi bimbingan PA'],
            ['name' => 'Tambah Data Bimbingan PA', 'slug' => 'siakad.pa.create', 'module' => 'siakad', 'action' => 'create', 'description' => 'Menambah catatan, laporan, aktivitas, pengajuan konsultasi & data PKL/insiden PA'],
            ['name' => 'Ubah Data Bimbingan PA', 'slug' => 'siakad.pa.update', 'module' => 'siakad', 'action' => 'update', 'description' => 'Mengubah catatan, laporan, jadwal, proses konsultasi & tindak lanjut insiden PA'],
            ['name' => 'Hapus Data Bimbingan PA', 'slug' => 'siakad.pa.delete', 'module' => 'siakad', 'action' => 'delete', 'description' => 'Menghapus catatan, jadwal & data PKL bimbingan PA'],

            // Subsistem PKL / Praktek Industri / Magang
            ['name' => 'Lihat Data PKL', 'slug' => 'siakad.pkl.read', 'module' => 'siakad', 'action' => 'read', 'description' => 'Melihat data dan progres PKL/Magang'],
            ['name' => 'Daftar PKL Mahasiswa', 'slug' => 'siakad.pkl.create', 'module' => 'siakad', 'action' => 'create', 'description' => 'Mendaftar PKL dan mengisi logbook harian'],
            ['name' => 'Kelola & Nilai PKL', 'slug' => 'siakad.pkl.manage', 'module' => 'siakad', 'action' => 'update', 'description' => 'Verifikasi usulan, bimbingan, dan penilaian PKL'],

            // Subsistem Tugas Akhir / Skripsi
            ['name' => 'Lihat Data Tugas Akhir', 'slug' => 'siakad.ta.read', 'module' => 'siakad', 'action' => 'read', 'description' => 'Melihat direktori dan progres skripsi/TA'],
            ['name' => 'Ajukan Proposal TA', 'slug' => 'siakad.ta.create', 'module' => 'siakad', 'action' => 'create', 'description' => 'Mengajukan judul proposal dan logbook asistensi TA'],
            ['name' => 'Kelola Sidang & Plotting TA', 'slug' => 'siakad.ta.manage', 'module' => 'siakad', 'action' => 'update', 'description' => 'Approval proposal, penetapan pembimbing, dan penjadwalan sidang TA'],
            ['name' => 'Input Nilai Sidang TA', 'slug' => 'siakad.ta.nilai', 'module' => 'siakad', 'action' => 'update', 'description' => 'Input rubrik lembar penilaian sidang TA'],

            // ── MODUL ARSIP (TATA PERSURATAN) ─────────────────────
            ['name' => 'Lihat Dashboard Arsip', 'slug' => 'arsip.dashboard.read', 'module' => 'arsip', 'action' => 'read', 'description' => 'Melihat statistik & metrik tata persuratan'],
            ['name' => 'Lihat Nomor Surat', 'slug' => 'arsip.nomor_surat.read', 'module' => 'arsip', 'action' => 'read', 'description' => 'Melihat daftar nomor surat resmi kampus'],
            ['name' => 'Terbitkan Nomor Surat', 'slug' => 'arsip.nomor_surat.create', 'module' => 'arsip', 'action' => 'create', 'description' => 'Menerbitkan nomor surat resmi satuan atau bulk'],
            ['name' => 'Ubah Nomor Surat', 'slug' => 'arsip.nomor_surat.update', 'module' => 'arsip', 'action' => 'update', 'description' => 'Mengubah perihal atau membatalkan nomor surat'],
            ['name' => 'Hapus Nomor Surat', 'slug' => 'arsip.nomor_surat.delete', 'module' => 'arsip', 'action' => 'delete', 'description' => 'Menghapus nomor surat'],
            ['name' => 'Lihat Permohonan Nomor Surat', 'slug' => 'arsip.request.read', 'module' => 'arsip', 'action' => 'read', 'description' => 'Melihat daftar permohonan nomor surat dari modul lain'],
            ['name' => 'Ajukan Permohonan Nomor Surat', 'slug' => 'arsip.request.create', 'module' => 'arsip', 'action' => 'create', 'description' => 'Mengajukan permohonan nomor surat dari modul lain'],
            ['name' => 'Verifikasi Permohonan Nomor Surat', 'slug' => 'arsip.request.approve', 'module' => 'arsip', 'action' => 'approve', 'description' => 'Menyetujui atau menolak permohonan nomor surat'],
            ['name' => 'Lihat Master Kop Surat', 'slug' => 'arsip.kop_surat.read', 'module' => 'arsip', 'action' => 'read', 'description' => 'Melihat master berkas kop surat 2 versi'],
            ['name' => 'Kelola Master Kop Surat', 'slug' => 'arsip.kop_surat.manage', 'module' => 'arsip', 'action' => 'update', 'description' => 'Mengunggah dan mengelola master kop surat'],
            ['name' => 'Kelola Master Klasifikasi Surat', 'slug' => 'arsip.master.manage', 'module' => 'arsip', 'action' => 'update', 'description' => 'Mengelola kode unit dan kode klasifikasi surat'],
            ['name' => 'Lihat Surat Masuk', 'slug' => 'arsip.surat_masuk.read', 'module' => 'arsip', 'action' => 'read', 'description' => 'Melihat daftar dan detail surat eksternal yang masuk ke kampus'],
            ['name' => 'Tambah Surat Masuk', 'slug' => 'arsip.surat_masuk.create', 'module' => 'arsip', 'action' => 'create', 'description' => 'Mencatat surat eksternal baru ke dalam agenda surat masuk'],
            ['name' => 'Ubah Surat Masuk', 'slug' => 'arsip.surat_masuk.update', 'module' => 'arsip', 'action' => 'update', 'description' => 'Mengubah metadata surat masuk arsip'],
            ['name' => 'Disposisi Surat Masuk', 'slug' => 'arsip.surat_masuk.disposisi', 'module' => 'arsip', 'action' => 'update', 'description' => 'Menunjuk pegawai dan memberikan instruksi disposisi surat masuk (khusus Pimpinan)'],
            ['name' => 'Hapus Surat Masuk', 'slug' => 'arsip.surat_masuk.delete', 'module' => 'arsip', 'action' => 'delete', 'description' => 'Menghapus data surat masuk arsip'],

            // ── MODUL LMS (FORUM DISKUSI) ─────────────────────────
            ['name' => 'Lihat Forum Diskusi', 'slug' => 'lms.forum.read', 'module' => 'lms', 'action' => 'read', 'description' => 'Membaca topik & pesan forum kelas'],
            ['name' => 'Kirim Pesan Forum', 'slug' => 'lms.forum.create', 'module' => 'lms', 'action' => 'create', 'description' => 'Mengirim pesan & balasan pada forum kelas'],
            ['name' => 'Kelola Forum Diskusi', 'slug' => 'lms.forum.manage', 'module' => 'lms', 'action' => 'update', 'description' => 'Membuat/hapus topik & moderasi pesan forum kelas'],

            // ── MODUL LMS (MONITORING & INTERAKSI PRESENSI LOKAL) ───────────
            ['name' => 'Lihat Monitoring Presensi LMS', 'slug' => 'lms.presensi.read', 'module' => 'lms', 'action' => 'read', 'description' => 'Memantau keaktifan mengajar dan rekap presensi lokal RAG'],
            ['name' => 'Scan QR / Input Presensi & Izin LMS', 'slug' => 'lms.presensi.create', 'module' => 'lms', 'action' => 'create', 'description' => 'Mencatat kehadiran via scan QR/token 30 detik dan mengajukan permohonan izin/sakit perkuliahan'],
            ['name' => 'Export Laporan Presensi LMS', 'slug' => 'lms.presensi.manage', 'module' => 'lms', 'action' => 'update', 'description' => 'Mengunduh laporan keaktifan mengajar dan rekap presensi lokal RAG'],

            // ── MODUL LMS (PENGATURAN LEVEL MODUL) ───────────────
            ['name' => 'Lihat Pengaturan Modul LMS', 'slug' => 'lms.pengaturan.read', 'module' => 'lms', 'action' => 'read', 'description' => 'Melihat konfigurasi global modul LMS (batas import, batas upload, feature flag)'],
            ['name' => 'Kelola Pengaturan Modul LMS', 'slug' => 'lms.pengaturan.manage', 'module' => 'lms', 'action' => 'update', 'description' => 'Mengubah konfigurasi global modul LMS'],
        ];

        foreach ($permissions as $perm) {
            Permission::updateOrCreate(
                ['slug' => $perm['slug']],
                [
                    'name' => $perm['name'],
                    'module' => $perm['module'],
                    'action' => $perm['action'],
                    'description' => $perm['description'],
                ]
            );
        }

        // ── AUTO MAP ROLE PERMISSIONS ───────────────────────────────
        $allPermissions = Permission::all();
        $adminRole = Role::where('slug', 'admin')->first();
        $superAdminRole = Role::where('slug', 'superadmin')->first();
        $dosenRole = Role::where('slug', 'dosen')->first();
        $tendikRole = Role::where('slug', 'tendik')->first();
        $mahasiswaRole = Role::where('slug', 'mahasiswa')->first();
        $operatorSdmRole = Role::where('slug', 'operator_sdm')->first();
        $operatorSikeuRole = Role::where('slug', 'operator_sikeu')->first();
        $kabagKeuanganRole = Role::where('slug', 'kabag_keuangan')->first();
        $adminLppmRole = Role::where('slug', 'admin_lppm')->first();
        $adminSimpegRole = Role::where('slug', 'admin_simpeg')->first();
        $adminSarprasRole = Role::where('slug', 'admin_sarpras')->first();
        $adminLaboratoriumRole = Role::where('slug', 'admin_laboratorium')->first();
        $calonMhsRole = Role::where('slug', 'calon_mhs')->first();
        $pimpinanRole = Role::where('slug', 'pimpinan')->first();
        $adminKeuAkuntansiRole = Role::where('slug', 'admin_keuangan_akuntansi')->first();
        $adminKeuPembayaranRole = Role::where('slug', 'admin_keuangan_pembayaran')->first();
        $petugasKasKecilRole = Role::where('slug', 'petugas_kas_kecil')->first();
        $auditorKeuanganRole = Role::where('slug', 'auditor_keuangan')->first();
        $auditorKeuanganRole?->update([
            'description' => 'Auditor internal keuangan: akses baca-saja data SIKEU, serta hak khusus mengelola alias akun pelaporan pajak dan mode publikasinya; tanpa hak ubah transaksi/approve',
        ]);
        $adminSpmbRole = Role::whereIn('slug', ['admin-spmb', 'admin_spmb'])->first();

        // 1. Super Admin & Admin -> Semua permissions
        if ($superAdminRole) {
            foreach ($allPermissions as $p) {
                RolePermission::firstOrCreate(['role_id' => $superAdminRole->id, 'permission_id' => $p->id]);
            }
        }
        if ($adminRole) {
            // Pusat Pengaduan hanya untuk superadmin dan role yang ditentukan lewat halaman IAM.
            foreach ($allPermissions->reject(fn ($p) => str_starts_with($p->slug, 'iam.helpdesk.')) as $p) {
                RolePermission::firstOrCreate(['role_id' => $adminRole->id, 'permission_id' => $p->id]);
            }
        }

        // 2. Mahasiswa -> Hanya level mahasiswa mandiri
        if ($mahasiswaRole) {
            $mhsSlugs = [
                'siakad.dashboard.read',
                'siakad.kelas.read',
                'siakad.krs.read',
                'siakad.krs.create',
                'siakad.nilai.read',
                'siakad.pa.read',
                'siakad.pa.create',
                'lms.forum.read',
                'lms.forum.create',
                'lms.presensi.create',
                'sikeu.tagihan.read',
                'sikeu.pembayaran.create',
                'sikeu.dispensasi.read',
                'sikeu.dispensasi.create',
                'sinapra.bebas_tanggungan.read',
                'sinapra.bebas_tanggungan.create',
                'siakad.pkl.read',
                'siakad.pkl.create',
                'siakad.ta.read',
                'siakad.ta.create',
            ];
            $perms = Permission::whereIn('slug', $mhsSlugs)->get();
            foreach ($perms as $p) {
                RolePermission::firstOrCreate(['role_id' => $mahasiswaRole->id, 'permission_id' => $p->id]);
            }
        }

        // 3. Dosen -> Dosen Wali & Pengampu & Admin OBE
        if ($dosenRole) {
            $dosenSlugs = [
                'siakad.dashboard.read',
                'siakad.kelas.read',
                'siakad.kelas.manage',
                'siakad.nilai.read',
                'siakad.nilai.manage',
                'siakad.nilai.koreksi.create',
                'siakad.kurikulum.read',
                'siakad.mahasiswa.read',
                'siakad.krs.read',
                'siakad.krs.approve',
                'siakad.pa.read',
                'siakad.pa.create',
                'siakad.pa.update',
                'siakad.pa.delete',
                'siakad.konversi.manage',
                'siakad.pkl.read',
                'siakad.pkl.create',
                'siakad.pkl.manage',
                'siakad.ta.read',
                'siakad.ta.create',
                'siakad.ta.manage',
                'siakad.ta.nilai',
                'lms.forum.read',
                'lms.forum.create',
                'lms.forum.manage',
                // SIMPEG mandiri
                'simpeg.dashboard.read',
                'simpeg.pegawai.read',
                'simpeg.dokumen.read', 'simpeg.dokumen.create', 'simpeg.dokumen.update', 'simpeg.dokumen.delete',
                'simpeg.cuti.read', 'simpeg.cuti.create',
                'simpeg.presensi.read', 'simpeg.presensi.create',
                'simpeg.payroll.read',
                'simpeg.kompetensi.read', 'simpeg.kompetensi.create', 'simpeg.kompetensi.update', 'simpeg.kompetensi.delete',
                'simpeg.surat_tugas.read', 'simpeg.surat_tugas.create', 'simpeg.surat_tugas.update',
                'simpeg.izin_kerja.read', 'simpeg.izin_kerja.create', 'simpeg.izin_kerja.update', 'simpeg.izin_kerja.delete',
                'simpeg.sk_pegawai.read', 'simpeg.sk_pegawai.create', 'simpeg.sk_pegawai.update', 'simpeg.sk_pegawai.delete',
                'simpeg.kebijakan_pedoman.read',
                'simpeg.usulan_jafung.read', 'simpeg.usulan_jafung.create',
                'simpeg.kinerja.read', 'simpeg.kinerja.create',
                // SIKEU (pengajuan kas / reimbursement mandiri)
                'sikeu.pengajuan.read', 'sikeu.pengajuan.create',
                // SIPPM (Tendik: akses baca-saja sebagai anggota tim/laboran pada proposal, kontrak, pencairan, monev, laporan akhir, pengumuman, & luaran terkait)
                'sippm.dashboard.read',
                'sippm.pengumuman.read',
                'sippm.proposal.read',
                'sippm.kontrak.read',
                'sippm.pencairan.read',
                'sippm.luaran.read',
                // SIPPM mandiri (Dosen: pengusul utama/ketua, pengelola draf, kontrak & laporan akhir sendiri, portofolio luaran sendiri)
                'sippm.dashboard.read',
                'sippm.pengumuman.read',
                'sippm.proposal.read', 'sippm.proposal.create', 'sippm.proposal.update', 'sippm.proposal.delete', 'sippm.proposal.submit',
                'sippm.kontrak.read',
                'sippm.pencairan.read',
                'sippm.luaran.read', 'sippm.luaran.create',
                'sippm.hibah_publikasi.read', 'sippm.hibah_publikasi.create',
                // ARSIP (kop surat resmi untuk cetak dokumen & surat)
                'arsip.kop_surat.read',
            ];
            $perms = Permission::whereIn('slug', $dosenSlugs)->get();
            foreach ($perms as $p) {
                RolePermission::firstOrCreate(['role_id' => $dosenRole->id, 'permission_id' => $p->id]);
            }
        }

        // 3c. Kaprodi & Wakil Prodi -> oversees kelas LMS & bank soal.
        // Permission yang sama juga diberikan lewat migrasi LMS, namun seeding
        // ulang sering dijalankan pada database yang belum pernah dimigrasikan
        // penuh. firstOrCreate di sini menjaga status akses tetap konsisten.
        $akademikRoles = Role::whereIn('slug', ['kaprodi', 'wakil_prodi'])->get();
        if ($akademikRoles->isNotEmpty()) {
            $akademikSlugs = [
                'siakad.kelas.read',
                'siakad.kelas.manage',
                'siakad.nilai.read',
                'siakad.nilai.manage',
                'siakad.nilai.koreksi.approve',
                'siakad.pkl.read',
                'siakad.pkl.manage',
                'siakad.ta.read',
                'siakad.ta.manage',
                'siakad.ta.nilai',
                'lms.forum.read',
                'lms.forum.create',
                'lms.forum.manage',
            ];
            $perms = Permission::whereIn('slug', $akademikSlugs)->get();
            foreach ($akademikRoles as $role) {
                foreach ($perms as $p) {
                    RolePermission::firstOrCreate(['role_id' => $role->id, 'permission_id' => $p->id]);
                }
            }
        }

        // 3b. Tenaga Kependidikan (Tendik) -> Portal Mandiri Tendik
        if ($tendikRole) {
            $tendikSlugs = [
                'simpeg.dashboard.read',
                'simpeg.pegawai.read',
                'simpeg.dokumen.read', 'simpeg.dokumen.create', 'simpeg.dokumen.update', 'simpeg.dokumen.delete',
                'simpeg.cuti.read', 'simpeg.cuti.create',
                'simpeg.presensi.read', 'simpeg.presensi.create',
                'simpeg.payroll.read',
                'simpeg.kompetensi.read', 'simpeg.kompetensi.create', 'simpeg.kompetensi.update', 'simpeg.kompetensi.delete',
                'simpeg.surat_tugas.read', 'simpeg.surat_tugas.create', 'simpeg.surat_tugas.update',
                'simpeg.izin_kerja.read', 'simpeg.izin_kerja.create', 'simpeg.izin_kerja.update', 'simpeg.izin_kerja.delete',
                'simpeg.sk_pegawai.read', 'simpeg.sk_pegawai.create', 'simpeg.sk_pegawai.update', 'simpeg.sk_pegawai.delete',
                'simpeg.kebijakan_pedoman.read',
                'simpeg.kinerja.read', 'simpeg.kinerja.create',
                // SIKEU (pengajuan kas / reimbursement mandiri)
                'sikeu.pengajuan.read', 'sikeu.pengajuan.create',
                // SIPPM (Tendik: akses baca-saja sebagai anggota tim/laboran pada proposal, kontrak, pencairan, monev, laporan akhir, pengumuman, & luaran terkait)
                'sippm.dashboard.read',
                'sippm.pengumuman.read',
                'sippm.proposal.read',
                'sippm.kontrak.read',
                'sippm.pencairan.read',
                'sippm.luaran.read',
            ];
            $perms = Permission::whereIn('slug', $tendikSlugs)->get();
            foreach ($perms as $p) {
                RolePermission::firstOrCreate(['role_id' => $tendikRole->id, 'permission_id' => $p->id]);
            }
        }

        // 3d. Peserta Magang -> akses absensi mandiri (tanpa masuk bundle & payroll)
        $magangRole = Role::where('slug', 'magang')->first();
        if ($magangRole) {
            $magangPerms = Permission::whereIn('slug', [
                'simpeg.dashboard.read',
                'simpeg.presensi.read',
                'simpeg.presensi.create',
            ])->get();
            foreach ($magangPerms as $p) {
                RolePermission::firstOrCreate(['role_id' => $magangRole->id, 'permission_id' => $p->id]);
            }
        }

        // 3e. Humas / Marketing -> portal mandiri pegawai, pengajuan izin parsial (termasuk Presentasi Humas), & presensi
        $humasRole = Role::where('slug', RoleSeeder::HUMAS_MARKETING)->first();
        if ($humasRole) {
            $humasPerms = Permission::whereIn('slug', self::HUMAS_MARKETING_PERMISSIONS)->get();
            foreach ($humasPerms as $p) {
                RolePermission::firstOrCreate(['role_id' => $humasRole->id, 'permission_id' => $p->id]);
            }
        }

        // 4. Operator SDM & Admin SIMPEG
        if ($operatorSdmRole) {
            $simpegPerms = Permission::where('module', 'simpeg')->get();
            foreach ($simpegPerms as $p) {
                RolePermission::firstOrCreate(['role_id' => $operatorSdmRole->id, 'permission_id' => $p->id]);
            }
        }
        if ($adminSimpegRole) {
            $simpegPerms = Permission::where('module', 'simpeg')->get();
            foreach ($simpegPerms as $p) {
                RolePermission::firstOrCreate(['role_id' => $adminSimpegRole->id, 'permission_id' => $p->id]);
            }
        }

        // 5. Operator SIKEU & Kabag Keuangan
        if ($operatorSikeuRole) {
            $sikeuPerms = Permission::where('module', 'sikeu')->get();
            foreach ($sikeuPerms as $p) {
                RolePermission::firstOrCreate(['role_id' => $operatorSikeuRole->id, 'permission_id' => $p->id]);
            }
        }
        if ($kabagKeuanganRole) {
            $sikeuPerms = Permission::where('module', 'sikeu')->get();
            foreach ($sikeuPerms as $p) {
                RolePermission::firstOrCreate(['role_id' => $kabagKeuanganRole->id, 'permission_id' => $p->id]);
            }
        }

        // 6. Admin LPPM
        if ($adminLppmRole) {
            $sippmPerms = Permission::where('module', 'sippm')->get();
            foreach ($sippmPerms as $p) {
                RolePermission::firstOrCreate(['role_id' => $adminLppmRole->id, 'permission_id' => $p->id]);
            }
        }

        // 6b. Admin SIPPM Prodi
        $adminSippmProdiRole = Role::where('slug', 'admin_sippm_prodi')->first();
        if ($adminSippmProdiRole) {
            $prodiSippmSlugs = [
                'sippm.dashboard.read',
                'sippm.proposal.read', 'sippm.proposal.create', 'sippm.proposal.update', 'sippm.proposal.delete', 'sippm.proposal.submit',
                'sippm.proposal.finalize', 'sippm.proposal.assign_reviewer',
                'sippm.reviewer.read', 'sippm.reviewer.evaluate',
                'sippm.periode.read', 'sippm.skema.read', 'sippm.rubrik.read',
                'sippm.luaran.read', 'sippm.luaran.create',
                'sippm.iku5.read',
                'sippm.kontrak.read', 'sippm.pengumuman.read',
            ];
            $perms = Permission::whereIn('slug', $prodiSippmSlugs)->get();
            foreach ($perms as $p) {
                RolePermission::firstOrCreate(['role_id' => $adminSippmProdiRole->id, 'permission_id' => $p->id]);
            }
        }

        // 6c. Reviewer SIPPM (Desk evaluation & verifikasi kelayakan proposal)
        $reviewerSippmRole = Role::where('slug', 'reviewer_sippm')->first();
        if ($reviewerSippmRole) {
            $reviewerSippmSlugs = [
                'sippm.dashboard.read',
                'sippm.proposal.read',
                'sippm.reviewer.read',
                'sippm.reviewer.evaluate',
                'sippm.periode.read',
                'sippm.skema.read',
                'sippm.rubrik.read',
                'sippm.pengumuman.read',
                'sippm.luaran.read',
            ];
            $perms = Permission::whereIn('slug', $reviewerSippmSlugs)->get();
            foreach ($perms as $p) {
                RolePermission::firstOrCreate(['role_id' => $reviewerSippmRole->id, 'permission_id' => $p->id]);
            }
        }

        // 6d. Reviewer Eksternal SIPPM (khusus evaluasi substansi isi proposal Tahap 3)
        $reviewerEksternalRole = Role::where('slug', 'reviewer_eksternal_sippm')->first();
        if ($reviewerEksternalRole) {
            $reviewerEksternalSlugs = [
                'sippm.reviewer.read',
                'sippm.reviewer.evaluate',
                'sippm.rubrik.read',
                'sippm.periode.read',
                'sippm.skema.read',
            ];
            $perms = Permission::whereIn('slug', $reviewerEksternalSlugs)->get();
            foreach ($perms as $p) {
                RolePermission::firstOrCreate(['role_id' => $reviewerEksternalRole->id, 'permission_id' => $p->id]);
            }
        }

        // 7. Admin SARPRAS
        if ($adminSarprasRole) {
            $sinapraPerms = Permission::where('module', 'sinapra')->get();
            foreach ($sinapraPerms as $p) {
                RolePermission::firstOrCreate(['role_id' => $adminSarprasRole->id, 'permission_id' => $p->id]);
            }
        }

        // 7b. Admin Laboratorium (Laboran)
        if ($adminLaboratoriumRole) {
            $laboranSlugs = [
                'sinapra.dashboard.read',
                'sinapra.ruangan.read',
                'sinapra.aset.read',
                'sinapra.aset.create',
                'sinapra.aset.update',
                'sinapra.aset.delete',
                'sinapra.peminjaman_ruangan.read',
                'sinapra.peminjaman_ruangan.approve_laboran',
                'sinapra.peminjaman_aset.read',
                'sinapra.peminjaman_aset.approve_laboran',
                'sinapra.maintenance.read',
                'sinapra.maintenance.create',
                'sinapra.maintenance.update',
                'sinapra.bhp.read',
                'sinapra.bhp.manage',
                'sinapra.bebas_tanggungan.read',
                'sinapra.bebas_tanggungan.approve',
                'sinapra.kalibrasi.read',
                'sinapra.kalibrasi.manage',
                'sinapra.opname.read',
                'sinapra.opname.manage',
                'sinapra.mutasi.read',
                'sinapra.mutasi.manage',
                'sinapra.disposal.read',
            ];
            $laboranPerms = Permission::whereIn('slug', $laboranSlugs)->get();
            foreach ($laboranPerms as $p) {
                RolePermission::firstOrCreate(['role_id' => $adminLaboratoriumRole->id, 'permission_id' => $p->id]);
            }
        }

        // 10. Calon Mahasiswa -> Akses Khusus Portal & Dashboard Calon Mahasiswa
        if ($calonMhsRole) {
            $studentSlugs = ['spmb.student.read', 'spmb.dashboard.read', 'spmb.pendaftaran.read', 'spmb.pendaftaran.create'];
            $perms = Permission::whereIn('slug', $studentSlugs)->get();
            foreach ($perms as $p) {
                RolePermission::firstOrCreate(['role_id' => $calonMhsRole->id, 'permission_id' => $p->id]);
            }
        }

        // 11. Pimpinan -> Dashboard & Approvals Executive Summary
        if ($pimpinanRole) {
            $pimpinanSlugs = [
                'iam.audit_logs.read',
                'simpeg.dashboard.read',
                'simpeg.surat_tugas.read',
                'simpeg.surat_tugas.approve',
                'simpeg.izin_kerja.read',
                'simpeg.izin_kerja.approve',
                'simpeg.sk_pegawai.read',
                'simpeg.sk_pegawai.verify',
                'simpeg.cuti.read',
                'simpeg.cuti.update',
                'simpeg.cuti.approve',
                'simpeg.kinerja.read',
                'simpeg.kinerja.update',
                'sippm.dashboard.read',
                'sikeu.dashboard.read',
                'sikeu.tagihan.read',
                'sikeu.akuntansi.read',
                'sikeu.approval.read',
                'sikeu.approval.approve',
                'sikeu.approval.reject',
                'sikeu.dispensasi.read',
                'sikeu.dispensasi.approve',
                'sikeu.dispensasi.reject',
                'sikeu.pengajuan.read',
                'sikeu.pengajuan.approve',
                'sikeu.pengajuan.reject',
                'sikeu.lpj.verify',
                'sikeu.laporan.read',
                'arsip.dashboard.read',
                'arsip.surat_masuk.read',
                'arsip.surat_masuk.disposisi',
            ];
            $perms = Permission::whereIn('slug', $pimpinanSlugs)->get();
            foreach ($perms as $p) {
                RolePermission::firstOrCreate(['role_id' => $pimpinanRole->id, 'permission_id' => $p->id]);
            }
        }

        // 12. Admin Keuangan Akuntansi -> Jurnal, Buku Besar, COA, laporan, rekening
        if ($adminKeuAkuntansiRole) {
            $akuntansiSlugs = [
                'sikeu.dashboard.read',
                'sikeu.dashboard.finance.read',
                'sikeu.akuntansi.read',
                'sikeu.akuntansi.manage',
                'sikeu.laporan.read',
                'sikeu.unitkas.read',
                'sikeu.kas.manage',
                'sikeu.pengajuan.read',
                'sikeu.pengajuan.finance.read',
                'sikeu.pengeluaran.read',
                'sikeu.pemasukan.read',
                'sikeu.pajak.read',
                'sikeu.kaskecil.read',
                'sikeu.kaskecil.approve',
            ];
            $perms = Permission::whereIn('slug', $akuntansiSlugs)->get();
            foreach ($perms as $p) {
                RolePermission::firstOrCreate(['role_id' => $adminKeuAkuntansiRole->id, 'permission_id' => $p->id]);
            }
        }

        // 13. Admin Keuangan Pembayaran Mahasiswa -> tagihan, tarif, komponen biaya, kasir, & dispensasi
        if ($adminKeuPembayaranRole) {
            $pembayaranSlugs = [
                'sikeu.dashboard.read',
                'sikeu.dashboard.finance.read',
                'sikeu.tagihan.read',
                'sikeu.tagihan.create',
                'sikeu.tagihan.update',
                'sikeu.pembayaran.create',
                'sikeu.pembayaran.reconcile',
                'sikeu.dispensasi.read',
                'sikeu.dispensasi.create',
                'sikeu.master.manage',
                'sikeu.unitkas.read',
            ];
            $perms = Permission::whereIn('slug', $pembayaranSlugs)->get();
            $adminKeuPembayaranRole->permissions()->sync($perms->pluck('id'));
        }

        // 14. Petugas Kas Kecil -> lihat unit sendiri, input transaksi keluar, ajukan kas langsung
        if ($petugasKasKecilRole) {
            $petugasKasKecilSlugs = [
                'sikeu.kaskecil.read',
                'sikeu.kaskecil.transaksi',
                'sikeu.kaskecil.pengajuan',
            ];
            $perms = Permission::whereIn('slug', $petugasKasKecilSlugs)->get();
            foreach ($perms as $p) {
                RolePermission::firstOrCreate(['role_id' => $petugasKasKecilRole->id, 'permission_id' => $p->id]);
            }
        }

        // 14b. Auditor Keuangan -> read-only penuh SIKEU + jejak audit (tanpa hak ubah/approve)
        if ($auditorKeuanganRole) {
            $auditorKeuanganSlugs = [
                'sikeu.dashboard.read',
                'sikeu.tagihan.read',
                'sikeu.dispensasi.read',
                'sikeu.pengajuan.read',
                'sikeu.akuntansi.read',
                'sikeu.laporan.read',
                'sikeu.pengeluaran.read',
                'sikeu.pemasukan.read',
                'sikeu.pajak.read',
                'sikeu.pajak_akun.manage',
                'sikeu.unitkas.read',
                'sikeu.kaskecil.read',
                'sikeu.approval.read',
                'sikeu.pembayaran.auditor_override',
                'iam.audit_logs.read',
            ];
            $perms = Permission::whereIn('slug', $auditorKeuanganSlugs)->get();
            foreach ($perms as $p) {
                RolePermission::firstOrCreate(['role_id' => $auditorKeuanganRole->id, 'permission_id' => $p->id]);
            }
        }

        // 15. Admin SPMB -> kelola & laporan SPMB
        if ($adminSpmbRole) {
            $adminSpmbSlugs = [
                'spmb.dashboard.read',
                'spmb.manage',
                'spmb.pendaftaran.read',
                'spmb.pendaftaran.create',
                'spmb.laporan.read',
                'spmb.laporan.export',
                'spmb.potongan.read',
                'spmb.potongan.create',
                'spmb.potongan.update',
                'spmb.potongan.delete',
                'spmb.seleksi.read',
                'spmb.seleksi.update',
                'spmb.cbt.read',
                'spmb.cbt.manage',
            ];
            $perms = Permission::whereIn('slug', $adminSpmbSlugs)->get();
            foreach ($perms as $p) {
                RolePermission::firstOrCreate(['role_id' => $adminSpmbRole->id, 'permission_id' => $p->id]);
            }
        }

        // 16. Admin Arsip -> Kelola nomor surat, verifikasi permohonan, kop surat, klasifikasi
        $adminArsipRole = Role::firstOrCreate(
            ['slug' => 'admin_arsip'],
            [
                'name' => 'Admin Arsip & Persuratan',
                'description' => 'Pengelola nomor surat resmi, verifikasi request persuratan, dan master kop surat',
            ]
        );
        if ($adminArsipRole) {
            $arsipPerms = Permission::where('module', 'arsip')
                ->where('slug', '!=', 'arsip.surat_masuk.disposisi')
                ->get();
            foreach ($arsipPerms as $p) {
                RolePermission::firstOrCreate(['role_id' => $adminArsipRole->id, 'permission_id' => $p->id]);
            }
        }

        // 17. Admin SIAKAD -> Kelola seluruh data akademik, master kurikulum, perkuliahan, nilai, dan OBE
        $adminSiakadRole = Role::firstOrCreate(
            ['slug' => 'admin_siakad'],
            [
                'name' => 'Admin Siakad',
                'description' => 'Administrator Sistem Informasi Akademik & Kurikulum OBE',
            ]
        );
        if ($adminSiakadRole) {
            $siakadPerms = Permission::where('module', 'siakad')->orWhere('slug', 'like', 'siakad.%')->get();
            foreach ($siakadPerms as $p) {
                RolePermission::firstOrCreate(['role_id' => $adminSiakadRole->id, 'permission_id' => $p->id]);
            }
        }
    }
}
