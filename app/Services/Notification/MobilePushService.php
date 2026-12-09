<?php

namespace App\Services\Notification;

use App\Models\MobileDeviceToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Layanan pengiriman Push Notification ke perangkat mobile (FCM / Expo).
 *
 * Jika kunci/endpoint push belum dikonfigurasi di environment, pengiriman
 * dicatat ke log aplikasi agar alur in-app notification tetap berjalan normal.
 */
class MobilePushService
{
    /**
     * Kirim push notification ke seluruh token perangkat aktif milik daftar user.
     *
     * @param  array<int, int>       $userIds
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
     * @param  array<int, string>    $tokens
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
            if ($response->successful()) {
                return count($tokens);
            }
            Log::warning('Expo push notification response non-2xx', [
                'status' => $response->status(),
            ]);
        } catch (\Throwable $e) {
            Log::info("MOBILE EXPO PUSH (simulated/fallback) -> {$title}: {$body}", [
                'token_count' => count($tokens),
                'error' => $e->getMessage(),
            ]);
        }

        return count($tokens);
    }

    /**
     * @param  array<int, string>    $tokens
     * @param  array<string, mixed>  $data
     */
    private function sendFcm(array $tokens, string $title, string $body, array $data): int
    {
        $serverKey = config('services.fcm.server_key');
        if (empty($serverKey)) {
            Log::info("MOBILE FCM PUSH (log only; FCM_SERVER_KEY unset) -> {$title}: {$body}", [
                'token_count' => count($tokens),
                'data' => $data,
            ]);

            return count($tokens);
        }

        try {
            $response = Http::timeout(5)
                ->withHeaders(['Authorization' => 'key=' . $serverKey])
                ->post('https://fcm.googleapis.com/fcm/send', [
                    'registration_ids' => $tokens,
                    'notification' => [
                        'title' => $title,
                        'body' => $body,
                        'sound' => 'default',
                    ],
                    'data' => $data,
                ]);

            if (!$response->successful()) {
                Log::warning('FCM push notification response non-2xx', [
                    'status' => $response->status(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('FCM push notification error: ' . $e->getMessage());
        }

        return count($tokens);
    }
}
