<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\Menu;

class CheckMenuAccess
{
    /**
     * Path SPMB self-service (calon mahasiswa) & publik yang tidak
     * memerlukan pengecekan menu. Auth tetap diperlukan (middleware auth:api).
     */
    private const PUBLIC_PATHS = [
        // Data master publik untuk form registrasi
        'GET /spmb/prodi',
        'GET /spmb/jalur',
        'GET /spmb/gelombang',
        'GET /spmb/gelombang/resolve',
        'GET /spmb/gelombang/prodi-tersedia',
        'GET /spmb/tahun-akademik',
        'GET /spmb/master-jalur-kelas',
        'GET /spmb/tarif',
        'GET /spmb/sekolah-mitra',
        // Master sekolah asal untuk opsi Create pada form pendaftaran (izin dicek di controller)
        'GET /spmb/master-sekolah',
        'POST /spmb/master-sekolah',
        // Pendaftaran mandiri calon mahasiswa
        'GET /spmb/pendaftaran/me',
        'GET /spmb/pendaftaran/{id}',
        // Unduh SK Tanda Lulus milik sendiri (kepemilikan dicek di controller)
        'GET /spmb/pendaftaran/{id}/sk-lulus',
        'GET /spmb/pendaftaran/biodata',
        'GET /spmb/pembayaran',
        'POST /spmb/pembayaran/{id}/checkout',
        'POST /spmb/pendaftaran/biodata',
        'POST /spmb/pendaftaran/terbitkan-tagihan',
        'POST /spmb/pendaftaran/batalkan-tagihan',
        'POST /spmb/kode-diskon/validate',
        'POST /spmb/pendaftaran/berkas',
        'POST /spmb/pendaftaran/finalize',
        'POST /spmb/pendaftaran/reissue-va',
        'POST /spmb/pendaftaran/reset',
        // Referral self-service calon mahasiswa
        'GET /spmb/referral/saya',
        // CBT self-service calon mahasiswa (kepemilikan pendaftaran & attempt dicek di service)
        'GET /spmb/cbt/saya',
        'POST /spmb/cbt/saya/gabung',
        'POST /spmb/cbt/saya/{ujianId}/mulai',
        'GET /spmb/cbt/attempt/{attemptId}/soal',
        'PUT /spmb/cbt/attempt/{attemptId}/autosave',
        'POST /spmb/cbt/attempt/{attemptId}/submit',
        // Daftar ulang mandiri
        'GET /spmb/daftar-ulang/{pendaftaran_id}/rincian',
        'POST /spmb/daftar-ulang/{pendaftaran_id}/generate-tagihan',
        'POST /spmb/daftar-ulang/{pendaftaran_id}/konfirmasi',
        // SIKEU Portal Mahasiswa (Self-Service)
        'GET /sikeu/mahasiswa/payment-channels',
        'GET /sikeu/mahasiswa/tagihan',
        'GET /sikeu/mahasiswa/invoice/{id}',
        'POST /sikeu/mahasiswa/invoice-batch',
        'GET /sikeu/mahasiswa/riwayat-pembayaran',
        'POST /sikeu/mahasiswa/pay-bills',
        'GET /sikeu/mahasiswa/rekening-tujuan',
        'POST /sikeu/pembayaran/manual-init',
        'POST /sikeu/pembayaran/manual-upload',
        'POST /sikeu/dispensasi',
        'GET /sikeu/dispensasi/{id}',
        // SIKEU Payment Callbacks & Webhooks
        'POST /sikeu/callback/va-paid',
        'POST /sikeu/callback/spmb/{calonMahasiswaId}',
        'GET /sikeu/checkout/lookup-va',
        'POST /sikeu/midtrans/snap-token',
        // Kas Kecil: referensi master untuk form (auth tetap wajib, hanya lewat cek menu)
        'GET /sikeu/kas-kecil/referensi/kategori',
        'GET /sikeu/kas-kecil/referensi/petugas',
        // SIKEU referensi master umum untuk form (fakultas): petugas kas kecil non-admin wajib bisa memuat dropdown filter
        'GET /sikeu/referensi/fakultas',
    ];

    /**
     * Handle an incoming request dynamically based on DB menu_role relation.
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user) {
            return response()->json(['status' => 'error', 'message' => 'Unauthenticated.'], 401);
        }

        // Superadmin & Admin bypass
        if ($user->isAdmin() || $user->isSuperAdmin()) {
            return $next($request);
        }

        // 1. Extract target URL from request path (stripping api/ and api/v1/ prefixes)
        $rawPath = $request->path();
        $targetUrl = '/' . ltrim(preg_replace('#^api/(v\d+/)?#', '', $rawPath), '/');
        $method = $request->method();

        // 2. Self-service & public paths tidak dicek menu (hanya perlu login)
        foreach (self::PUBLIC_PATHS as $publicPath) {
            [$pubMethod, $pubUrl] = explode(' ', $publicPath, 2);
            if ($method === $pubMethod && $this->pathMatches($targetUrl, $pubUrl)) {
                return $next($request);
            }
        }

        // 3. Match exact/parameterized routes first, then the most specific parent menu.
        $menus = Menu::whereNotNull('url')
            ->where('url', '!=', '#')
            ->where('url', '!=', '')
            ->get();
        $matchingMenus = $menus->filter(
            fn ($menu) => $this->pathMatches($targetUrl, $menu->url)
        );

        if ($matchingMenus->isEmpty()) {
            $matchingMenus = $menus->filter(function ($menu) use ($targetUrl) {
                $menuUrl = rtrim($menu->url, '/');

                return str_starts_with($targetUrl, $menuUrl . '/');
            });
        }

        if ($matchingMenus->isNotEmpty()) {
            $longestUrlLength = $matchingMenus->max(
                fn ($menu) => strlen(rtrim($menu->url, '/'))
            );
            $matchingMenus = $matchingMenus->filter(
                fn ($menu) => strlen(rtrim($menu->url, '/')) === $longestUrlLength
            );
            $roleIds = $user->roles()->pluck('core_roles.id')->toArray();
            $hasAccess = $matchingMenus->contains(
                fn ($menu) => $menu->roles()->whereIn('core_roles.id', $roleIds)->exists()
            );

            if (!$hasAccess) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Unauthorized access. Menu ini belum diaktifkan untuk role Anda di database.'
                ], 403);
            }
        }

        return $next($request);
    }

    /**
     * Cocokkan path target dengan pola menu URL, termasuk parameter {id}.
     */
    private function pathMatches(string $targetUrl, string $pattern): bool
    {
        if ($targetUrl === $pattern) {
            return true;
        }

        $patternSegments = explode('/', trim($pattern, '/'));
        $targetSegments = explode('/', trim($targetUrl, '/'));

        if (count($patternSegments) !== count($targetSegments)) {
            return false;
        }

        foreach ($patternSegments as $i => $seg) {
            if (str_starts_with($seg, '{') && str_ends_with($seg, '}')) {
                continue;
            }
            if ($seg !== $targetSegments[$i]) {
                return false;
            }
        }

        return true;
    }
}
