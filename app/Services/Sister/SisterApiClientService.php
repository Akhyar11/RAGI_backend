<?php

namespace App\Services\Sister;

use App\Models\IamApiIntegration;
use App\Services\IAM\ApiIntegrationSyncException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * HTTP Client untuk Web Service SISTER Kemdiktisaintek (/ws.php/1.0).
 * Mengelola parsing kredensial terenkripsi, otorisasi JWT otomatis (60 menit),
 * serta proteksi agar rahasia tidak pernah bocor ke pesan error atau log.
 */
class SisterApiClientService
{
    public const DEFAULT_BASE_URL = 'https://sister-api.kemdiktisaintek.go.id/ws.php/1.0';
    private const USER_AGENT = 'RAGI-System-Integration/1.0';
    private const TOKEN_TTL_SECONDS = 3000; // 50 menit (masa berlaku token SISTER 60 menit)

    /**
     * Menguraikan dan memvalidasi URL + kredensial SISTER tanpa mengekspos nilai rahasia.
     *
     * @return array{base_url: string, id_pengguna: string, username: string, password: string}
     */
    public function resolveConfig(IamApiIntegration $integration): array
    {
        $baseUrl = rtrim(trim((string) $integration->url_api), '/');
        if ($baseUrl === '') {
            throw new ApiIntegrationSyncException('URL Web Service SISTER belum dikonfigurasi.', 422);
        }

        if (! filter_var($baseUrl, FILTER_VALIDATE_URL)) {
            throw new ApiIntegrationSyncException('Format URL Web Service SISTER tidak valid.', 422);
        }

        $credentials = $this->parseCredentials($integration->getDecryptedToken());

        return [
            'base_url' => $baseUrl,
            'id_pengguna' => $credentials['id_pengguna'],
            'username' => $credentials['username'],
            'password' => $credentials['password'],
        ];
    }

    /**
     * Menguraikan JSON kredensial SISTER ({id_pengguna, username, password}).
     *
     * @return array{id_pengguna: string, username: string, password: string}
     */
    public function parseCredentials(?string $rawToken): array
    {
        $raw = trim((string) $rawToken);
        if ($raw === '') {
            throw new ApiIntegrationSyncException('Kredensial SISTER (id_pengguna, username, password) belum dikonfigurasi.', 422);
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            throw new ApiIntegrationSyncException('Format kredensial SISTER tidak valid. Simpan ulang ID Pengguna, Username, dan Password SISTER.', 422);
        }

        $idPengguna = trim((string) ($decoded['id_pengguna'] ?? ''));
        $username = trim((string) ($decoded['username'] ?? ''));
        $password = trim((string) ($decoded['password'] ?? ''));

        if ($idPengguna === '' || $username === '' || $password === '') {
            throw new ApiIntegrationSyncException('Kredensial SISTER tidak lengkap. ID Pengguna, Username, dan Password wajib terisi.', 422);
        }

        return [
            'id_pengguna' => $idPengguna,
            'username' => $username,
            'password' => $password,
        ];
    }

    /**
     * Uji koneksi read-only SISTER: verifikasi /authorize, /referensi/profil_pt, dan /referensi/sdm.
     */
    public function testConnection(IamApiIntegration $integration): array
    {
        $config = $this->resolveConfig($integration);
        $auth = $this->authorize($config, forceRefresh: true);
        $token = $auth['token'];

        $profilRes = $this->performGet($config['base_url'], '/referensi/profil_pt', $token);
        if (! $profilRes->successful()) {
            $this->throwMappedHttpError($profilRes, 'Gagal membaca profil perguruan tinggi dari SISTER.');
        }

        $sdmRes = $this->performGet($config['base_url'], '/referensi/sdm', $token);
        if (! $sdmRes->successful()) {
            $this->throwMappedHttpError($sdmRes, 'Gagal membaca daftar SDM dari SISTER.');
        }

        $profil = $profilRes->json();
        $sdmList = $sdmRes->json();

        return [
            'authorized' => true,
            'role' => $auth['role'] ?? 'Sister-WS Basic',
            'kode_perguruan_tinggi' => is_array($profil) ? trim((string) ($profil['kode_perguruan_tinggi'] ?? '')) : null,
            'nama_perguruan_tinggi' => is_array($profil) ? trim((string) ($profil['nama_perguruan_tinggi'] ?? '')) : null,
            'sdm_count' => is_array($sdmList) ? count($sdmList) : 0,
            'sample_fields' => \App\Services\IAM\ApiIntegrationFieldChecker::sampleFields($sdmList),
        ];
    }

    /**
     * Melakukan request GET terautentikasi ke endpoint SISTER dengan refresh otomatis pada HTTP 401.
     */
    public function get(IamApiIntegration $integration, string $path, array $query = []): array
    {
        $config = $this->resolveConfig($integration);
        $token = $this->getToken($config);

        $response = $this->performGet($config['base_url'], $path, $token, $query);

        if ($response->status() === 401) {
            Cache::forget($this->tokenCacheKey($config));
            $token = $this->getToken($config, forceRefresh: true);
            $response = $this->performGet($config['base_url'], $path, $token, $query);
        }

        if (! $response->successful()) {
            $this->throwMappedHttpError($response, "Permintaan GET SISTER ({$path}) gagal.");
        }

        $decoded = $response->json();
        if (! is_array($decoded)) {
            throw new ApiIntegrationSyncException("Respons JSON SISTER pada endpoint {$path} tidak valid.", 502);
        }

        return $decoded;
    }

    /**
     * Mengambil JWT dari cache atau memanggil /authorize.
     */
    private function getToken(array $config, bool $forceRefresh = false): string
    {
        $cacheKey = $this->tokenCacheKey($config);

        if (! $forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        $auth = $this->authorize($config, forceRefresh: true);
        Cache::put($cacheKey, $auth['token'], self::TOKEN_TTL_SECONDS);

        return $auth['token'];
    }

    /**
     * Memanggil endpoint POST /authorize SISTER.
     *
     * @return array{token: string, role: string|null}
     */
    private function authorize(array $config, bool $forceRefresh = false): array
    {
        $url = $config['base_url'] . '/authorize';

        try {
            $response = $this->httpClient(timeoutSeconds: 20)->post($url, [
                'id_pengguna' => $config['id_pengguna'],
                'username' => $config['username'],
                'password' => $config['password'],
            ]);
        } catch (Throwable $e) {
            throw new ApiIntegrationSyncException('Tidak dapat terhubung ke server SISTER untuk otorisasi. Periksa URL Web Service dan koneksi jaringan.', 502);
        }

        if ($response->status() === 401 || $response->status() === 400 || $response->status() === 422) {
            throw new ApiIntegrationSyncException('Otorisasi SISTER ditolak. Periksa kembali ID Pengguna, Username, dan Password Web Service SISTER.', 401);
        }

        if ($response->status() === 403) {
            throw new ApiIntegrationSyncException('Akses ke endpoint otorisasi SISTER ditolak (HTTP 403). Pastikan URL mengarah ke ws.php/1.0 dan role WS aktif.', 502);
        }

        if (! $response->successful()) {
            throw new ApiIntegrationSyncException("Otorisasi SISTER gagal dengan HTTP {$response->status()}.", 502);
        }

        $data = $response->json();
        $token = is_array($data) ? trim((string) ($data['token'] ?? '')) : '';
        if ($token === '') {
            throw new ApiIntegrationSyncException('Respons /authorize SISTER tidak mengandung token JWT yang valid.', 502);
        }

        if ($forceRefresh) {
            Cache::put($this->tokenCacheKey($config), $token, self::TOKEN_TTL_SECONDS);
        }

        return [
            'token' => $token,
            'role' => is_array($data) ? ($data['role'] ?? null) : null,
        ];
    }

    private function performGet(string $baseUrl, string $path, string $token, array $query = []): Response
    {
        $fullUrl = $baseUrl . '/' . ltrim($path, '/');

        try {
            return $this->httpClient(timeoutSeconds: 30)
                ->withToken($token)
                ->get($fullUrl, $query);
        } catch (Throwable $e) {
            throw new ApiIntegrationSyncException("Gagal menghubungi server SISTER pada path {$path}.", 502);
        }
    }

    private function httpClient(int $timeoutSeconds = 25): PendingRequest
    {
        return Http::timeout($timeoutSeconds)
            ->acceptJson()
            ->withHeaders([
                'User-Agent' => self::USER_AGENT,
            ]);
    }

    private function tokenCacheKey(array $config): string
    {
        return 'sister-ws-jwt:' . hash('sha256', $config['base_url'] . '|' . $config['id_pengguna']);
    }

    private function throwMappedHttpError(Response $response, string $prefix): never
    {
        $status = $response->status();
        if ($status === 401) {
            throw new ApiIntegrationSyncException("{$prefix} Token atau kredensial SISTER tidak valid / tidak berwenang (HTTP 401).", 401);
        }
        if ($status === 429) {
            throw new ApiIntegrationSyncException("{$prefix} Server SISTER membatasi laju permintaan (HTTP 429). Coba lagi beberapa saat.", 429);
        }

        throw new ApiIntegrationSyncException("{$prefix} Server SISTER mengembalikan HTTP {$status}.", 502);
    }
}
