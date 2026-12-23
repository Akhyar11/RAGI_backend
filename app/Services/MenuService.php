<?php

namespace App\Services;

use App\Models\Menu;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class MenuService
{
    /**
     * Menu dasar modul IAM/SSO yang WAJIB tampil untuk semua role,
     * terlepas dari hasil plotting role-menu.
     */
    private const BASELINE_SSO_ROOT_URLS = [
        '/dashboard',
    ];

    /**
     * Anak menu dasar yang berada di dalam grup AKUN & KEAMANAN.
     */
    private const BASELINE_SSO_CHILD_URLS = [
        '/profile',
        '/profile/sessions',
        '/profile/mfa',
    ];

    /**
     * Grup menu yang menaungi menu dasar tersebut.
     */
    private const BASELINE_SSO_GROUP_URLS = [
        '#akun_keamanan',
    ];

    /**
     * Penyaring akhir pivot role-menu.
     *
     * Menu yang di-mapping ke role tertentu hanya terlihat oleh role yang
     * ter-mapping — walaupun pemanggil memegang permission menu tersebut.
     * Menu tanpa mapping apa pun lolos (otoritas penuh di permission).
     * Wajib dipanggil di dalam cabang permission agar pencopotan mapping
     * benar-benar menyembunyikan menu.
     */
    private function onlyMappedRoles($query, array $roleIds): void
    {
        $query->where(function ($q) use ($roleIds) {
            $q->whereDoesntHave('roles')
                ->orWhereHas('roles', function ($rq) use ($roleIds) {
                    $rq->whereIn('core_roles.id', $roleIds);
                });
        });
    }

    /**
     * Get menus for the currently authenticated user based on their active role and permissions.
     * 
     * @param string $module
     * @return Collection
     */
    public function getMyMenus(string $module): Collection
    {
        $user = Auth::user();
        
        if (!$user) {
            return collect();
        }

        $isSuperAdmin = $user->isSuperAdmin();
        $isAdminObeProdi = $user->siakadAdminProdis()->where('is_active', true)->exists();

        // 1. Dapatkan daftar id role dan slug permissions yang dimiliki user
        $roleIds = $user->roles()->pluck('core_roles.id')->toArray();
        $permissionSlugs = $user->roles()
            ->with('permissions')
            ->get()
            ->pluck('permissions')
            ->flatten()
            ->pluck('slug')
            ->unique()
            ->toArray();

        if ($isAdminObeProdi) {
            $permissionSlugs = array_unique(array_merge($permissionSlugs, [
                'siakad.master.manage',
                'siakad.kurikulum.manage',
                'siakad.kurikulum.read',
                'siakad.matakuliah.manage',
                'siakad.nilai.manage',
            ]));
        }

        // 1b. Dapatkan menu khusus Admin OBE berdasarkan Role (Dosen / Pegawai yang di-set Admin OBE)
        // Pembatasan ketat HANYA berlaku untuk modul 'siakad'. Untuk permintaan
        // 'all' (dipakai ModuleController saat menyusun module switcher), daftar
        // plotting OBE digabungkan (union) dengan hak akses normal agar:
        // - modul lain (mis. LMS) tetap tampil walaupun tidak di-plot OBE;
        // - menu yang sebelumnya hanya tampil lewat plotting (mis. SIPPM) tidak hilang.
        $adminProdiMenuIds = [];
        if ($isAdminObeProdi && in_array($module, ['siakad', 'all'], true)) {
            $adminProdiMenuIds = \Illuminate\Support\Facades\DB::table('siakad_admin_obe_role_menus')
                ->whereIn('role_id', $roleIds)
                ->pluck('menu_id')
                ->toArray();
        }

        $obeStrict = $isAdminObeProdi && !empty($adminProdiMenuIds) && $module === 'siakad';
        $obeInclude = $isAdminObeProdi && !empty($adminProdiMenuIds) && $module === 'all';

        // 2. Query builder
        $query = Menu::with(['permission', 'children' => function($cq) use ($roleIds, $permissionSlugs, $isSuperAdmin, $obeStrict, $obeInclude, $adminProdiMenuIds) {
            $cq->with('permission')->where('is_active', true);
            if (!$isSuperAdmin) {
                $cq->where(function($q) use ($roleIds, $permissionSlugs, $obeStrict, $obeInclude, $adminProdiMenuIds) {
                    if ($obeStrict) {
                        $q->whereIn('id', $adminProdiMenuIds);
                    } else {
                        $q->where(function($permQ) use ($roleIds, $permissionSlugs) {
                            $permQ->whereNotNull('permission_id')
                                  ->whereHas('permission', function($pq) use ($permissionSlugs) {
                                      $pq->whereIn('slug', $permissionSlugs);
                                  });
                            $this->onlyMappedRoles($permQ, $roleIds);
                        })
                        ->orWhere(function($roleQ) use ($roleIds) {
                            $roleQ->whereNull('permission_id')
                                  ->whereHas('roles', function($rq) use ($roleIds) {
                                      $rq->whereIn('core_roles.id', $roleIds);
                                  });
                        })
                        ->orWhere(function($pub) {
                            $pub->whereNull('permission_id')
                                ->whereDoesntHave('roles');
                        });

                        if ($obeInclude) {
                            $q->orWhereIn('id', $adminProdiMenuIds);
                        }
                    }
                });
            }
            $cq->orderBy('order_index');
        }])
        ->whereNull('parent_id')
        ->when(!empty($module) && $module !== 'all', function ($q) use ($module) {
            $q->where('module', $module);
        })
        ->where('is_active', true);

        if (!$isSuperAdmin) {
            $query->where(function($q) use ($roleIds, $permissionSlugs, $obeStrict, $obeInclude, $adminProdiMenuIds) {
                if ($obeStrict) {
                    $q->whereIn('id', $adminProdiMenuIds)
                      ->orWhereHas('children', function($cq) use ($adminProdiMenuIds) {
                          $cq->whereIn('id', $adminProdiMenuIds);
                      });
                } else {
                    // 1. Root menu memiliki permission yang dimiliki user
                    $q->where(function($permQ) use ($roleIds, $permissionSlugs) {
                        $permQ->whereNotNull('permission_id')
                              ->whereHas('permission', function($pq) use ($permissionSlugs) {
                                  $pq->whereIn('slug', $permissionSlugs);
                              });
                        $this->onlyMappedRoles($permQ, $roleIds);
                    })
                    // 2. ATAU root menu memiliki role yang cocok di tabel pivot menu_roles
                    ->orWhere(function($roleQ) use ($roleIds) {
                        $roleQ->whereHas('roles', function($rq) use ($roleIds) {
                            $rq->whereIn('core_roles.id', $roleIds);
                        });
                    })
                    // 3. ATAU root menu adalah grup hierarki yang memiliki child aktif yang berizin bagi user
                    ->orWhere(function($grp) use ($roleIds, $permissionSlugs) {
                        $grp->whereHas('children', function($cq) use ($roleIds, $permissionSlugs) {
                            $cq->where('is_active', true)
                               ->where(function($subQ) use ($roleIds, $permissionSlugs) {
                                   $subQ->where(function($sp) use ($roleIds, $permissionSlugs) {
                                       $sp->whereNotNull('permission_id')
                                          ->whereHas('permission', function($pq) use ($permissionSlugs) {
                                              $pq->whereIn('slug', $permissionSlugs);
                                          });
                                       $this->onlyMappedRoles($sp, $roleIds);
                                   })
                                   ->orWhere(function($sr) use ($roleIds) {
                                       $sr->whereHas('roles', function($rq) use ($roleIds) {
                                           $rq->whereIn('core_roles.id', $roleIds);
                                       });
                                   });
                               });
                        });
                    });

                    if ($obeInclude) {
                        $q->orWhereIn('id', $adminProdiMenuIds)
                          ->orWhereHas('children', function($cq) use ($adminProdiMenuIds) {
                              $cq->whereIn('id', $adminProdiMenuIds);
                          });
                    }
                }
            });
        }

        $menus = $query->orderBy('order_index')->get();

        // 2b. Sembunyikan menu Presensi Pegawai khusus bagi pegawai berstatus Dosen Luar
        $isDosenLuar = !$isSuperAdmin && ($user->pegawai?->isDosenLuar() ?? false);
        if ($isDosenLuar) {
            $menus = $menus
                ->reject(fn ($menu) => rtrim((string) $menu->url, '/') === '/simpeg/presensi')
                ->map(function ($menu) {
                    if ($menu->relationLoaded('children') && $menu->children) {
                        $menu->setRelation(
                            'children',
                            $menu->children
                                ->reject(fn ($child) => rtrim((string) $child->url, '/') === '/simpeg/presensi')
                                ->values()
                        );
                    }
                    return $menu;
                })
                ->values();
        }

        // 2c. Filter dinamis menu HIBAH PUBLIKASI SIPPM berdasarkan Jabatan Fungsional & riwayat lolos dosen
        $canBypassHibahPublikasiFilter = $isSuperAdmin
            || $user->isAdmin()
            || $user->hasRole('admin_lppm')
            || $user->hasPermission('sippm.hibah_publikasi.verify');

        if (! $canBypassHibahPublikasiFilter) {
            $hibahService = app(\App\Services\Sippm\HibahPublikasiService::class);
            $canSeeSyaratLkGb = $hibahService->canSeeMenu($user, \App\Models\Sippm\HibahPublikasi::JENIS_SYARAT_LK_GB);
            $canSeeKewajibanLk = $hibahService->canSeeMenu($user, \App\Models\Sippm\HibahPublikasi::JENIS_KEWAJIBAN_LK);

            $hiddenHibahUrls = [];
            if (! $canSeeSyaratLkGb) {
                $hiddenHibahUrls[] = '/sippm/hibah-publikasi/syarat-lk-gb';
            }
            if (! $canSeeKewajibanLk) {
                $hiddenHibahUrls[] = '/sippm/hibah-publikasi/kewajiban-lk';
            }

            if ($hiddenHibahUrls !== []) {
                $menus = $menus
                    ->reject(fn ($menu) => in_array(rtrim((string) $menu->url, '/'), $hiddenHibahUrls, true))
                    ->map(function ($menu) use ($hiddenHibahUrls) {
                        if ($menu->relationLoaded('children') && $menu->children) {
                            $menu->setRelation(
                                'children',
                                $menu->children
                                    ->reject(fn ($child) => in_array(rtrim((string) $child->url, '/'), $hiddenHibahUrls, true))
                                    ->values()
                            );
                        }
                        return $menu;
                    })
                    ->values();
            }
        }

        // 3. Filter akhir untuk parent grup yang tidak punya anak aktif
        if (!$isSuperAdmin) {
            $menus = $menus->filter(function ($menu) {
                if (empty($menu->url) || str_starts_with($menu->url, '#')) {
                    return $menu->children && $menu->children->count() > 0;
                }
                return true;
            })->values();
        }

        // 4. Menu dasar (Dashboard, Profil, Sesi Perangkat, 2FA) selalu tampil
        //    untuk role internal apa pun pada modul yang menaungi menu tersebut.
        //    Reviewer eksternal SIPPM diisolasi penuh hanya di halaman evaluasi.
        $isIsolatedExternalSippm = $user->hasRole('reviewer_eksternal_sippm')
            && count($roleIds) === 1;
        $baselineMenus = $this->baselineSsoMenus();
        if (! $isIsolatedExternalSippm && $baselineMenus->contains(fn ($baselineMenu) => $baselineMenu->module === $module)) {
            $menus = $this->mergeBaselineMenus($menus, $baselineMenus);
        }

        return $menus;
    }

    /**
     * Ambil menu dasar IAM/SSO langsung dari master menu.
     */
    private function baselineSsoMenus(): Collection
    {
        return Menu::with(['permission', 'children' => function ($cq) {
                $cq->with('permission')
                    ->where('is_active', true)
                    ->whereIn('url', self::BASELINE_SSO_CHILD_URLS)
                    ->orderBy('order_index');
            }])
            ->where('is_active', true)
            ->whereNull('parent_id')
            ->where(function ($q) {
                $q->whereIn('url', self::BASELINE_SSO_ROOT_URLS)
                    ->orWhereIn('url', self::BASELINE_SSO_GROUP_URLS);
            })
            ->orderBy('order_index')
            ->get();
    }

    /**
     * Gabungkan menu dasar ke daftar menu hasil filter role.
     */
    private function mergeBaselineMenus(Collection $menus, Collection $baselineMenus): Collection
    {
        $byId = $menus->keyBy('id');

        foreach ($baselineMenus as $baseline) {
            if (!$byId->has($baseline->id)) {
                $byId->put($baseline->id, $baseline);
                continue;
            }

            /** @var Menu $existing */
            $existing = $byId->get($baseline->id);
            $existingChildren = collect($existing->children ?? []);
            $existingChildIds = $existingChildren->pluck('id')->all();

            foreach ($baseline->children as $child) {
                if (!in_array($child->id, $existingChildIds, true)) {
                    $existingChildren->push($child);
                }
            }

            $existing->setRelation(
                'children',
                $existingChildren->sortBy('order_index')->values()
            );
        }

        return $byId->sortBy('order_index')->values();
    }
}
