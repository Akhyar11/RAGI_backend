<?php

namespace App\Services\Notification;

use App\Models\MobileDeviceToken;
use Google\Client;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Layanan pengiriman Push Notification ke perangkat mobile (FCM / Expo).
 *
 * Mengembalikan jumlah pesan yang diterima provider; kegagalan push tidak
 * menghapus notifikasi in-app yang sudah tersimpan.
 */
class MobilePushService
{
    private const FCM_MESSAGING_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    /**
     * Kirim push notification ke seluruh token perangkat aktif milik daftar user.
     *
     * @param  array<int, int>  $userIds
     * @param  array<string, mixed>  $data
     */
    public function sendToUsers(array $userIds, string $title, string $body, array $data = []): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if ($ids === []) {
            return 0;
        }

        $tokens = MobileDeviceToken::query()
            ->whereIn('user_id', $ids)
            ->where('is_active', true)
            ->pluck('token')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($tokens === []) {
            return 0;
        }

        $expoTokens = array_values(array_filter($tokens, fn (string $t) => str_starts_with($t, 'ExponentPushToken[') || str_starts_with($t, 'ExpoPushToken[')));
        $fcmTokens = array_values(array_diff($tokens, $expoTokens));

        $sent = 0;

        if ($expoTokens !== []) {
            $sent += $this->sendExpo($expoTokens, $title, $body, $data);
        }

        if ($fcmTokens !== []) {
            $sent += $this->sendFcm($fcmTokens, $title, $body, $data);
        }

        return $sent;
    }

    /**
     * @param  array<int, string>  $tokens
     * @param  array<string, mixed>  $data
     */
    private function sendExpo(array $tokens, string $title, string $body, array $data): int
    {
        $endpoint = (string) config('services.expo.push_endpoint', 'https://exp.host/--/api/v2/push/send');
        $messages = array_map(fn (string $token) => [
            'to' => $token,
            'sound' => 'default',
            'title' => $title,
            'body' => $body,
            'data' => $data,
        ], $tokens);

        try {
            $response = Http::timeout(5)->post($endpoint, $messages);
            if (! $response->successful()) {
                Log::warning('Expo push notification response non-2xx', [
                    'status' => $response->status(),
                ]);

                return 0;
            }

            $tickets = $response->json('data');
            $accepted = is_array($tickets) && array_is_list($tickets)
                ? count(array_filter($tickets, fn ($ticket) => is_array($ticket) && ($ticket['status'] ?? null) === 'ok'))
                : (is_array($tickets) && ($tickets['status'] ?? null) === 'ok' ? 1 : 0);

            if ($accepted < count($tokens)) {
                Log::warning('Expo did not accept all push notifications', [
                    'accepted' => $accepted,
                    'requested' => count($tokens),
                ]);
            }

            return $accepted;
        } catch (\Throwable $e) {
            Log::warning('Expo push notification request failed', [
                'token_count' => count($tokens),
                'exception' => $e::class,
            ]);
        }

        return 0;
    }

    /**
     * @param  array<int, string>  $tokens
     * @param  array<string, mixed>  $data
     */
    private function sendFcm(array $tokens, string $title, string $body, array $data): int
    {
        $projectId = (string) config('services.fcm.project_id', '');
        $credentialsPath = (string) config('services.fcm.credentials_path', '');
        if ($projectId === '' || $credentialsPath === '' || ! is_readable($credentialsPath)) {
            Log::warning('FCM push is not configured; no FCM notifications were sent', [
                'token_count' => count($tokens),
            ]);

            return 0;
        }

        try {
            $client = new Client;
            $client->setAuthConfig($credentialsPath);
            $client->addScope(self::FCM_MESSAGING_SCOPE);
            $accessToken = $client->fetchAccessTokenWithAssertion()['access_token'] ?? null;

            if (! is_string($accessToken) || $accessToken === '') {
                Log::warning('FCM service account did not return an access token');

                return 0;
            }

        } catch (\Throwable $e) {
            Log::warning('FCM service account authentication failed', [
                'token_count' => count($tokens),
                'exception' => $e::class,
            ]);

            return 0;
        }

        $sent = 0;
        $endpoint = 'https://fcm.googleapis.com/v1/projects/'.rawurlencode($projectId).'/messages:send';
        $fcmData = array_map(
            static fn ($value): string => is_scalar($value) ? (string) $value : json_encode($value, JSON_THROW_ON_ERROR),
            $data,
        );

        foreach ($tokens as $token) {
            try {
                $response = Http::timeout(5)->withToken($accessToken)->post($endpoint, [
                    'message' => [
                        'token' => $token,
                        'notification' => [
                            'title' => $title,
                            'body' => $body,
                        ],
                        'data' => $fcmData,
                    ],
                ]);

                if ($response->successful()) {
                    $sent++;

                    continue;
                }

                Log::warning('FCM push notification response non-2xx', [
                    'status' => $response->status(),
                ]);
            } catch (\Throwable $e) {
                Log::warning('FCM push notification request failed', [
                    'exception' => $e::class,
                ]);
            }
        }

        return $sent;
    }
}
