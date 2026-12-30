<?php

namespace Database\Seeders\IAM;

use Illuminate\Database\Seeder;
use App\Models\Menu;
use App\Models\Permission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MenuSeeder extends Seeder
{
    public function run(): void
    {
        Schema::disableForeignKeyConstraints();
        DB::table('core_menu_role')->truncate();
        Menu::truncate();
        Schema::enableForeignKeyConstraints();

$menus = \App\Support\MenuCatalog::definitions();

        // Menu yang definisinya menyebut role tujuan (key `role_slugs`).
        // Kumpulan ini dipetakan setelah seluruh menu dibuat.
        $roleScopedMenus = [];

        foreach ($menus as $menuData) {
            $permissionId = null;
            if (isset($menuData['permission_slug'])) {
                $permission = Permission::where('slug', $menuData['permission_slug'])->first();
                $permissionId = $permission ? $permission->id : null;
            }

            $parent = Menu::create([
                'name' => $menuData['name'],
                'url' => $menuData['url'],
                'icon' => $menuData['icon'],
                'module' => $menuData['module'],
                'section' => $menuData['section'] ?? null,
                'permission_id' => $permissionId,
                'order_index' => $menuData['order_index'],
                // `is_active` opsional pada definisi menu. Default true, tapi
                // menu yang sengaja dinonaktifkan (mis. halaman lama yang
                // digantikan alur baru) tetap bisa didefinisikan di katalog.
                'is_active' => (bool) ($menuData['is_active'] ?? true),
            ]);

            if (!empty($menuData['role_slugs'])) {
                $roleScopedMenus[] = ['menu' => $parent, 'role_slugs' => $menuData['role_slugs']];
            }

            if (isset($menuData['children'])) {
                foreach ($menuData['children'] as $childData) {
                    $childPermissionId = null;
                    if (isset($childData['permission_slug'])) {
                        $childPermission = Permission::where('slug', $childData['permission_slug'])->first();
                        $childPermissionId = $childPermission ? $childPermission->id : null;
                    }

                    $child = Menu::create([
                        'parent_id' => $parent->id,
                        'name' => $childData['name'],
                        'url' => $childData['url'],
                        'icon' => $childData['icon'],
                        'module' => $childData['module'],
                        'permission_id' => $childPermissionId,
                        'order_index' => $childData['order_index'],
                        'is_active' => (bool) ($childData['is_active'] ?? true),
                    ]);

                    if (!empty($childData['role_slugs'])) {
                        $roleScopedMenus[] = ['menu' => $child, 'role_slugs' => $childData['role_slugs']];
                    }
                }
            }
        }

        // Pemetaan menu → role sesuai key `role_slugs` pada definisi.
        // Dipakai menu yang haknya berbeda antar role (mis. modul LMS:
        // mahasiswa boleh baca Tryout/Forum, namun tidak Pengaturan/Bank Soal).
        foreach ($roleScopedMenus as $scope) {
            $roleIds = \App\Models\Role::whereIn('slug', $scope['role_slugs'])->pluck('id')->all();

            if ($roleIds !== []) {
                $scope['menu']->roles()->syncWithoutDetaching($roleIds);
            }
        }

        // Attach default role_menus (kecuali menu portal mandiri mahasiswa)
        $studentOnlySikeuUrls = ['/sikeu/mahasiswa/tagihan', '/sikeu/mahasiswa/riwayat'];
        $allMenuIds = Menu::whereNotIn('url', $studentOnlySikeuUrls)->pluck('id')->toArray();
        $akunKeamananIds = Menu::where('url', '#akun_keamanan')
            ->orWhere('url', 'like', '/profile%')
            ->pluck('id')
            ->toArray();

        $roles = \App\Models\Role::all();
        foreach ($roles as $role) {
            if (in_array($role->slug, ['superadmin', 'admin'])) {
                $role->menus()->sync($allMenuIds);
            } elseif ($role->slug === 'reviewer_eksternal_sippm') {
                // Akun reviewer eksternal diisolasi agar hanya melihat menu evaluasi review.
                continue;
            } else {
                // Ensure profile/security menus are attached for all roles
                $role->menus()->syncWithoutDetaching($akunKeamananIds);

                // Sync module specific menus
                $moduleSlug = str_replace('admin_', '', $role->slug);
                $moduleSlug = str_replace('operator_', '', $moduleSlug);
                if (in_array($role->slug, ['operator_sikeu', 'kabag_keuangan'])) {
                    $moduleSlug = 'sikeu';
                }
                $roleMenuIds = Menu::where(function ($mq) use ($moduleSlug, $studentOnlySikeuUrls) {
                        $mq->where('module', $moduleSlug)
                           ->whereNull('permission_id')
                           ->where('url', 'not like', '%/master/%')
                           ->where('url', 'not like', '#master_%')
                           ->whereNotIn('url', $studentOnlySikeuUrls);
                    })
                    ->orWhere(function ($ssoQ) {
                        $ssoQ->where('module', 'sso')
                             ->where(function ($sq) {
                                 $sq->where('url', 'like', '/profile%')
                                    ->orWhere('url', '#akun_keamanan')
                                    ->orWhere('url', '/dashboard');
                             });
                    })
                    ->pluck('id')
                    ->toArray();
                if (!empty($roleMenuIds)) {
                    $role->menus()->syncWithoutDetaching($roleMenuIds);
                }

                if (in_array($role->slug, ['operator_sikeu', 'kabag_keuangan'])) {
                    $sikeuMenuIds = Menu::where('module', 'sikeu')
                        ->whereNotIn('url', $studentOnlySikeuUrls)
                        ->pluck('id')
                        ->toArray();
                    $role->menus()->syncWithoutDetaching($sikeuMenuIds);
                }
            }
        }

        // Attach all SIMPEG menus to admin_simpeg and operator_sdm
        $simpegMenuIds = Menu::where('module', 'simpeg')->pluck('id')->toArray();
        $adminSimpegRole = \App\Models\Role::where('slug', 'admin_simpeg')->first();
        if ($adminSimpegRole) {
            $adminSimpegRole->menus()->syncWithoutDetaching($simpegMenuIds);
        }
        $operatorSdmRole = \App\Models\Role::where('slug', 'operator_sdm')->first();
        if ($operatorSdmRole) {
            $operatorSdmRole->menus()->syncWithoutDetaching($simpegMenuIds);
        }

        // Attach all SINAPRA menus to admin_sarpras and admin_laboratorium
        $sinapraMenuIds = Menu::where('module', 'sinapra')->pluck('id')->toArray();
        $adminSarprasRole = \App\Models\Role::where('slug', 'admin_sarpras')->first();
        if ($adminSarprasRole) {
            $adminSarprasRole->menus()->syncWithoutDetaching($sinapraMenuIds);
        }
        $adminLabRole = \App\Models\Role::where('slug', 'admin_laboratorium')->first();
        if ($adminLabRole) {
            $adminLabRole->menus()->syncWithoutDetaching($sinapraMenuIds);
        }

        $dosenRole = \App\Models\Role::where('slug', 'dosen')->first();
        if ($dosenRole) {
            $dosenSimpegMenuIds = Menu::where('module', 'simpeg')
                ->whereIn('url', [
                    '/simpeg',
                    '#layanan_simpeg',
                    '#kepegawaian_simpeg',
                    '/simpeg/presensi',
                    '/simpeg/cuti',
                    '/simpeg/payroll',
                    '/simpeg/kinerja',
                    '/simpeg/usulan-jafung',
                    '/simpeg/kompetensi',
                    '/simpeg/surat-tugas',
                    '/simpeg/sk-pegawai',
                    '/simpeg/dokumen',
                ])
                ->pluck('id')
                ->toArray();
            $dosenRole->menus()->syncWithoutDetaching($dosenSimpegMenuIds);
        }

        $tendikRole = \App\Models\Role::where('slug', 'tendik')->first();
        if ($tendikRole) {
            $tendikSimpegMenuIds = Menu::where('module', 'simpeg')
                ->whereIn('url', [
                    '/simpeg',
                    '#layanan_simpeg',
                    '#kepegawaian_simpeg',
                    '/simpeg/presensi',
                    '/simpeg/cuti',
                    '/simpeg/payroll',
                    '/simpeg/kinerja',
                    '/simpeg/kompetensi',
                    '/simpeg/surat-tugas',
                    '/simpeg/sk-pegawai',
                    '/simpeg/dokumen',
                ])
                ->pluck('id')
                ->toArray();
            $tendikRole->menus()->syncWithoutDetaching($tendikSimpegMenuIds);
        }

        $magangRole = \App\Models\Role::where('slug', 'magang')->first();
        if ($magangRole) {
            $magangMenuIds = Menu::where('module', 'simpeg')
                ->whereIn('url', [
                    '/simpeg',
                    '#layanan_simpeg',
                    '/simpeg/presensi',
                ])
                ->pluck('id')
                ->toArray();
            $magangRole->menus()->syncWithoutDetaching($magangMenuIds);
        }

        // Dosen Pengajar biasa: portal SIAKAD hanya operasional pengajaran dan panduan
        if ($dosenRole) {
            $dosenSiakadMenuIds = Menu::where('module', 'siakad')
                ->whereIn('url', [
                    '#dashboard_siakad',
                    '/siakad',
                    '/siakad/dosen/rps',
                    '/siakad/dosen/nilai',
                    '#perkuliahan_siakad',
                    '/siakad/perkuliahan/kelas',
                    '/siakad/panduan',
                ])
                ->pluck('id')
                ->toArray();
            $dosenRole->menus()->syncWithoutDetaching($dosenSiakadMenuIds);

            // Default plotting menu OBE untuk role 'dosen' jika ditugaskan sebagai Admin Prodi oleh Admin SIAKAD
            if (Schema::hasTable('siakad_admin_obe_role_menus')) {
                $obeAdminMenuIds = Menu::where('module', 'siakad')
                    ->whereIn('url', [
                        '#dashboard_siakad',
                        '/siakad',
                        '/siakad/dosen/rps',
                        '/siakad/dosen/nilai',
                        '#perkuliahan_siakad',
                        '/siakad/perkuliahan/kelas',
                        '#obe_siakad',
                        '/siakad/obe/tahun-kurikulum',
                        '/siakad/obe/kelas',
                        '/siakad/obe/pemetaan-mahasiswa-kelas',
                        '/siakad/obe/rumpun-mk',
                        '/siakad/obe/jenis-cpl',
                        '/siakad/obe/matakuliah',
                        '/siakad/obe/distribusi-mk',
                        '/siakad/obe/rubrik',
                        '#bahan_kajian_siakad',
                        '/siakad/obe/bahan-kajian',
                        '/siakad/obe/pemetaan-cpl-bk',
                        '/siakad/obe/pemetaan-bk-mk',
                        '#skl_siakad',
                        '/siakad/obe/profil-lulusan',
                        '/siakad/obe/profesi',
                        '/siakad/obe/cpl',
                        '#mata_kuliah_sks_siakad',
                        '/siakad/obe/pemetaan-cpl-mk',
                        '/siakad/obe/pemetaan-cpl-bk-mk',
                        '/siakad/obe/rumusan-cpmk',
                        '/siakad/obe/pemetaan-cpl-cpmk-mk',
                        '#rps_siakad',
                        '/siakad/obe/rps/jenis-pembelajaran',
                        '/siakad/obe/rps/bentuk',
                        '/siakad/obe/rps/metode',
                        '/siakad/obe/rps/kriteria',
                        '/siakad/obe/rps/komponen',
                        '/siakad/obe/rps/kelola',
                        '#krs_obe',
                        '/siakad/obe/krs/paket',
                        '/siakad/obe/krs/monitoring',
                        '#settings_obe',
                        '/siakad/obe/settings',
                        '/siakad/civitas/mahasiswa',
                        '/siakad/panduan',
                    ])
                    ->pluck('id')
                    ->toArray();

                $now = now();
                foreach ($obeAdminMenuIds as $menuId) {
                    DB::table('siakad_admin_obe_role_menus')->updateOrInsert(
                        ['role_id' => $dosenRole->id, 'menu_id' => $menuId],
                        ['updated_at' => $now, 'created_at' => $now]
                    );
                }
            }
        }

        // Portal mandiri mahasiswa: dashboard + grup PEMBAYARAN MAHASISWA
        // (Tagihan & Bayar, Riwayat & Kuitansi, Dispensasi) + panduan.
        $mahasiswaRole = \App\Models\Role::where('slug', 'mahasiswa')->first();
        if ($mahasiswaRole) {
            $mhsSikeuMenuIds = Menu::where('module', 'sikeu')
                ->whereIn('url', [
                    '/sikeu',
                    '#pembayaran_mhs_sikeu',
                    '/sikeu/mahasiswa/tagihan',
                    '/sikeu/mahasiswa/riwayat',
                    '/sikeu/dispensasi',
                    '/sikeu/panduan',
                ])
                ->pluck('id')
                ->toArray();
            $mahasiswaRole->menus()->syncWithoutDetaching($mhsSikeuMenuIds);
            // Menu portal SIAKAD mahasiswa dipetakan lewat `role_slugs` di `menus/siakad/mahasiswa.php`.
            // Di sini hanya Panduan: memetakan lewat URL lain ikut mengenai menu dosen/BAAK ber-URL sama.
            $mahasiswaRole->menus()->syncWithoutDetaching(
                Menu::where('module', 'siakad')->where('url', '/siakad/panduan')->pluck('id')->toArray()
            );
        }

        // LMS standalone: pemetaan role per menu diatur lewat key `role_slugs`
        // pada `menu_definitions.php` (dibaca di blok di atas).
        // Mahasiswa hanya menerima menu baca (Dashboard/Tryout/Forum),
        // sedangkan Pengaturan LMS & Bank Soal khusus pengelola kelas.

        // Pimpinan: dashboard + approval direktur + laporan & pantauan (read-only eksekutif).
        // Tahap sarpras/keuangan disembunyikan; akuntansi hanya laporan; plus piutang.
        $pimpinanRole = \App\Models\Role::where('slug', 'pimpinan')->first();
        if ($pimpinanRole) {
            $pimpinanSikeuMenuIds = Menu::where('module', 'sikeu')
                ->whereIn('url', [
                    '/sikeu',
                    '#pengeluaran_sikeu',
                    '/sikeu/approval/direktur',
                    '#akuntansi_sikeu',
                    '/sikeu/akuntansi/laporan',
                    '/sikeu/dispensasi',
                    '/sikeu/pengajuan',
                    '/sikeu/piutang',
                    '/sikeu/panduan',
                ])
                ->pluck('id')
                ->toArray();
            $pimpinanRole->menus()->syncWithoutDetaching($pimpinanSikeuMenuIds);

            $pimpinanArsipMenuIds = Menu::where('module', 'arsip')
                ->whereIn('url', [
                    '/arsip',
                    '#persuratan_arsip',
                    '/arsip/surat-masuk',
                ])
                ->pluck('id')
                ->toArray();
            $pimpinanRole->menus()->syncWithoutDetaching($pimpinanArsipMenuIds);
        }

        // Admin Keuangan Akuntansi: jurnal, buku besar, COA, laporan, kas & pajak.
        $adminKeuAkuntansiRole = \App\Models\Role::where('slug', 'admin_keuangan_akuntansi')->first();
        if ($adminKeuAkuntansiRole) {
            $akuntansiMenuIds = Menu::where('module', 'sikeu')
                ->whereIn('url', [
                    '/sikeu',
                    '#pengeluaran_sikeu',
                    '/sikeu/kas-kecil',
                    '#akuntansi_sikeu',
                    '/sikeu/akuntansi/jurnal',
                    '/sikeu/akuntansi/buku-besar',
                    '/sikeu/akuntansi/coa',
                    '/sikeu/akuntansi/saldo-awal',
                    '/sikeu/akuntansi/laporan',
                    '/sikeu/unit-kas',
                    '/sikeu/pengeluaran',
                    '/sikeu/pemasukan',
                    '/sikeu/pajak',
                    '/sikeu/panduan',
                ])
                ->pluck('id')
                ->toArray();
            $adminKeuAkuntansiRole->menus()->syncWithoutDetaching($akuntansiMenuIds);
        }

        // Auditor Keuangan: akses menu baca SIKEU dan menu khusus alias akun pajak.
        $auditorKeuanganRole = \App\Models\Role::where('slug', 'auditor_keuangan')->first();
        if ($auditorKeuanganRole) {
            $auditorPermissionIds = $auditorKeuanganRole->permissions()->pluck('core_permissions.id');
            $auditorMenuIds = Menu::where('module', 'sikeu')
                ->where(function ($query) use ($auditorPermissionIds) {
                    $query->whereIn('permission_id', $auditorPermissionIds)
                        ->orWhereIn('url', [
                            '/sikeu/akuntansi/jurnal',
                            '/sikeu/akuntansi/buku-besar',
                            '/sikeu/akuntansi/coa',
                            '#pembayaran_mhs_sikeu',
                            '/sikeu/pembayaran-mahasiswa/bayar',
                        ]);
                })
                ->pluck('id')
                ->toArray();
            $auditorKeuanganRole->menus()->syncWithoutDetaching($auditorMenuIds);
        }

        // Petugas Kas Kecil: menu kas kecil + parent groupnya, tanpa menu keuangan lain.
        $petugasKasKecilRole = \App\Models\Role::where('slug', 'petugas_kas_kecil')->first();
        if ($petugasKasKecilRole) {
            $petugasKasKecilMenuIds = Menu::where('module', 'sikeu')
                ->whereIn('url', [
                    '/sikeu',
                    '#pengeluaran_sikeu',
                    '/sikeu/kas-kecil',
                ])
                ->pluck('id')
                ->toArray();
            $petugasKasKecilRole->menus()->syncWithoutDetaching($petugasKasKecilMenuIds);
        }

        // Admin Keuangan Pembayaran Mahasiswa: tagihan, kasir, tarif, komponen biaya, validasi, gateway.
        $adminKeuPembayaranRole = \App\Models\Role::where('slug', 'admin_keuangan_pembayaran')->first();
        if ($adminKeuPembayaranRole) {
            $pembayaranMenuIds = Menu::where('module', 'sikeu')
                ->whereIn('url', [
                    '/sikeu',
                    '#pembayaran_mhs_sikeu',
                    '/sikeu/pembayaran-mahasiswa/tarif',
                    '/sikeu/pembayaran-mahasiswa/tagihan',
                    '/sikeu/pembayaran-mahasiswa/bayar',
                    '/sikeu/pembayaran-mahasiswa/potongan',
                    '/sikeu/piutang',
                    '/sikeu/dispensasi',
                    '/sikeu/pembayaran-mahasiswa/validasi-manual',
                    '#master_sikeu',
                    '/sikeu/master',
                    '/sikeu/unit-kas',
                    '/sikeu/payment-gateway',
                    '/sikeu/panduan',
                ])
                ->pluck('id')
                ->toArray();
            $adminKeuPembayaranRole->menus()->syncWithoutDetaching($pembayaranMenuIds);
        }

        // Attach SPMB menus to SPMB admin role (slug resmi: admin_spmb)
        $spmbMenuIds = Menu::where('module', 'spmb')->pluck('id')->toArray();
        $adminSpmbRole = \App\Models\Role::where('slug', 'admin_spmb')->first();
        if ($adminSpmbRole) {
            $adminSpmbRole->menus()->syncWithoutDetaching($spmbMenuIds);
        }

        // Attach ARSIP menus to Arsip admin role (slug resmi: admin_arsip)
        $arsipMenuIds = Menu::where('module', 'arsip')->pluck('id')->toArray();
        $adminArsipRole = \App\Models\Role::where('slug', 'admin_arsip')->first();
        if ($adminArsipRole) {
            $adminArsipRole->menus()->syncWithoutDetaching($arsipMenuIds);
        }

        // Attach SIAKAD menus to SIAKAD admin role (slug resmi: admin_siakad)
        // Admin SIAKAD / BAAK difokuskan pada manajemen operasional BAAK & Master Akademik.
        // Menu operasional dosen murni / OBE detail prodi (KHS/Transkrip, Penilaian Kelas OBE, CPMK, RPS, Bank Soal, Ketertiban Nilai Dosen) tidak perlu masuk ke Admin SIAKAD.
        $adminSiakadMenuIds = Menu::where('module', 'siakad')
            ->whereIn('url', [
                '/siakad',
                '#perkuliahan_siakad',
                '/siakad/perkuliahan/kelas',
                '#civitas_siakad',
                '/siakad/civitas/mahasiswa',
                '/siakad/civitas/konversi',
                '/siakad/civitas/dosen',
                '/siakad/civitas/biodata',
                '/siakad/civitas/beasiswa',
                '#master_siakad',
                '/siakad/master/tahun-akademik',
                '/siakad/master/fakultas',
                '/siakad/master/kurikulum',
                '/siakad/master/skala-nilai',
                '/siakad/master/referensi',
                '/siakad/master/tipe-referensi',
                '#sync_pddikti_siakad',
                '/siakad/feeder-sync',
                '/siakad/feeder-sync/penugasan',
                '/siakad/feeder-sync/mahasiswa',
                '/siakad/feeder-sync/akademik',
                '/siakad/feeder-sync/perkuliahan',
                '/siakad/feeder-sync/mappings',
                '/siakad/feeder-sync/logs',
                '/siakad/panduan',
            ])
            ->pluck('id')
            ->toArray();

        $adminSiakadRole = \App\Models\Role::where('slug', 'admin_siakad')->first();
        if ($adminSiakadRole) {
            $adminSiakadRole->menus()->sync($adminSiakadMenuIds);
        }

        // Attach all SIPPM menus to admin_lppm
        $sippmAllMenuIds = Menu::where('module', 'sippm')->pluck('id')->toArray();
        $adminLppmRole = \App\Models\Role::where('slug', 'admin_lppm')->first();
        if ($adminLppmRole && !empty($sippmAllMenuIds)) {
            $adminLppmRole->menus()->syncWithoutDetaching($sippmAllMenuIds);
        }

        // Dosen & Tendik: menu operasional SIPPM (tanpa Master Data, Evaluasi Reviewer, IKU 5, & Laporan Prodi)
        $sippmMemberMenuIds = Menu::where('module', 'sippm')
            ->whereIn('url', [
                '/sippm',
                '#proposal_sippm',
                '/sippm/proposal',
                '/sippm/pengumuman',
                '/sippm/kontrak',
                '/sippm/pencairan',
                '/sippm/monev',
                '/sippm/laporan-akhir',
                '#luaran_sippm',
                '/sippm/luaran/publikasi',
                '/sippm/luaran/hki',
            ])
            ->pluck('id')
            ->toArray();

        if ($dosenRole && !empty($sippmMemberMenuIds)) {
            $dosenRole->menus()->syncWithoutDetaching($sippmMemberMenuIds);
        }
        if ($tendikRole && !empty($sippmMemberMenuIds)) {
            $tendikRole->menus()->syncWithoutDetaching($sippmMemberMenuIds);
        }

        // Khusus Dosen: grup HIBAH PUBLIKASI (visibilitas dinamis disaring lagi oleh MenuService berdasarkan jabatan fungsional & status lolos)
        if ($dosenRole) {
            $hibahPublikasiMenuIds = Menu::where('module', 'sippm')
                ->whereIn('url', [
                    '#hibah_publikasi_sippm',
                    '/sippm/hibah-publikasi/syarat-lk-gb',
                    '/sippm/hibah-publikasi/kewajiban-lk',
                ])
                ->pluck('id')
                ->toArray();
            if (!empty($hibahPublikasiMenuIds)) {
                $dosenRole->menus()->syncWithoutDetaching($hibahPublikasiMenuIds);
            }
        }

        // Admin SIPPM Prodi / Kaprodi / Wakil Prodi
        $sippmProdiMenuIds = Menu::where('module', 'sippm')
            ->whereIn('url', [
                '/sippm',
                '#proposal_sippm',
                '/sippm/proposal',
                '/sippm/reviewer',
                '/sippm/pengumuman',
                '/sippm/kontrak',
                '/sippm/monev',
                '/sippm/laporan-akhir',
                '#luaran_sippm',
                '/sippm/luaran/publikasi',
                '/sippm/luaran/hki',
                '/sippm/iku5-standards',
            ])
            ->pluck('id')
            ->toArray();
        foreach (\App\Models\Role::whereIn('slug', ['admin_sippm_prodi', 'kaprodi', 'wakil_prodi'])->get() as $prodiRole) {
            if (!empty($sippmProdiMenuIds)) {
                $prodiRole->menus()->syncWithoutDetaching($sippmProdiMenuIds);
            }
        }

        // Reviewer SIPPM: akses Dashboard, Daftar Proposal, Evaluasi Reviewer, Pengumuman, & Luaran
        $reviewerSippmRole = \App\Models\Role::where('slug', 'reviewer_sippm')->first();
        $reviewerSippmMenuIds = Menu::where('module', 'sippm')
            ->whereIn('url', [
                '/sippm',
                '#proposal_sippm',
                '/sippm/proposal',
                '/sippm/reviewer',
                '/sippm/pengumuman',
                '#luaran_sippm',
                '/sippm/luaran/publikasi',
                '/sippm/luaran/hki',
            ])
            ->pluck('id')
            ->toArray();
        if ($reviewerSippmRole && !empty($reviewerSippmMenuIds)) {
            $reviewerSippmRole->menus()->syncWithoutDetaching($reviewerSippmMenuIds);
        }

        // Reviewer Eksternal SIPPM: diisolasi hanya menu Evaluasi Reviewer (/sippm/reviewer)
        $reviewerEksternalRole = \App\Models\Role::where('slug', 'reviewer_eksternal_sippm')->first();
        $reviewerEksternalMenuIds = Menu::where('module', 'sippm')
            ->whereIn('url', [
                '#proposal_sippm',
                '/sippm/reviewer',
            ])
            ->pluck('id')
            ->toArray();
        if ($reviewerEksternalRole && !empty($reviewerEksternalMenuIds)) {
            $reviewerEksternalRole->menus()->sync($reviewerEksternalMenuIds);
        }
    }
}
