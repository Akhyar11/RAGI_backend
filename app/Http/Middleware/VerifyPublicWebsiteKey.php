<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Melindungi endpoint publik read-only untuk konsumen website resmi (mis. Indonusa).
 * Key khusus (PUBLIC_WEBSITE_API_KEY), terpisah dari key integrasi lain, hanya dari header X-API-KEY.
 */
class VerifyPublicWebsiteKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $configuredKey = (string) config('services.public_website.key');

        if ($configuredKey === '') {
            return response()->json([
                'status' => 'error',
                'message' => 'Layanan integrasi website belum dikonfigurasi.',
            ], 503);
        }

        $provided = (string) $request->header('X-API-KEY', '');

        if ($provided === '' || ! hash_equals($configuredKey, $provided)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Akses ditolak: API Key tidak valid.',
            ], 401);
        }

        return $next($request);
    }
}
