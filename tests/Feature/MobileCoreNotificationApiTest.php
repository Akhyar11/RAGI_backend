<?php

namespace Tests\Feature;

use App\Models\CoreNotification;
use App\Models\MobileDeviceToken;
use App\Models\User;
use App\Services\Notification\MobilePushService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\TestCase;

class MobileCoreNotificationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_notifications_api_reads_only_the_authenticated_users_system_inbox(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        Passport::actingAs($user);

        $own = CoreNotification::create([
            'user_id' => $user->id,
            'type' => 'sikeu_pembayaran_sukses',
            'title' => 'Pembayaran berhasil',
            'message' => 'Tagihan telah dibayar.',
            'priority' => 'high',
            'is_read' => false,
            'dedup_key' => 'payment-'.$user->id,
        ]);
        $other = CoreNotification::create([
            'user_id' => $otherUser->id,
            'type' => 'sikeu_pembayaran_sukses',
            'title' => 'Notifikasi pengguna lain',
            'priority' => 'high',
            'is_read' => false,
            'dedup_key' => 'payment-'.$otherUser->id,
        ]);

        $this->getJson('/api/v1/mobile/mahasiswa/notifications')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $own->id)
            ->assertJsonPath('data.0.type', 'sikeu_pembayaran_sukses');

        $this->getJson('/api/v1/mobile/mahasiswa/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 1);

        $this->postJson('/api/v1/mobile/mahasiswa/notifications/'.$own->id.'/read')
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->postJson('/api/v1/mobile/mahasiswa/notifications/'.$other->id.'/read')
            ->assertNotFound();

        $this->assertDatabaseHas('core_notifications', [
            'id' => $own->id,
            'user_id' => $user->id,
            'is_read' => true,
        ]);
        $this->assertDatabaseHas('core_notifications', [
            'id' => $other->id,
            'user_id' => $otherUser->id,
            'is_read' => false,
        ]);
    }

    public function test_mobile_system_notifications_api_requires_authentication(): void
    {
        $this->getJson('/api/v1/mobile/mahasiswa/notifications')->assertUnauthorized();
    }

    public function test_expo_push_count_reports_only_provider_accepted_tickets(): void
    {
        $user = User::factory()->create();
        MobileDeviceToken::create([
            'user_id' => $user->id,
            'token' => 'ExponentPushToken[accepted]',
            'platform' => MobileDeviceToken::PLATFORM_ANDROID,
            'app_type' => MobileDeviceToken::APP_MAHASISWA,
            'is_active' => true,
        ]);
        MobileDeviceToken::create([
            'user_id' => $user->id,
            'token' => 'ExpoPushToken[rejected]',
            'platform' => MobileDeviceToken::PLATFORM_IOS,
            'app_type' => MobileDeviceToken::APP_MAHASISWA,
            'is_active' => true,
        ]);

        Http::fake([
            'https://exp.host/--/api/v2/push/send' => Http::response([
                'data' => [
                    ['status' => 'ok'],
                    ['status' => 'error', 'message' => 'InvalidPushToken'],
                ],
            ]),
        ]);

        $sent = app(MobilePushService::class)->sendToUsers(
            [$user->id],
            'Pembayaran berhasil',
            'Tagihan telah dibayar.',
            ['type' => 'sikeu_pembayaran_sukses'],
        );

        $this->assertSame(1, $sent);
    }

    public function test_fcm_push_is_not_reported_as_sent_without_service_account_configuration(): void
    {
        $user = User::factory()->create();
        MobileDeviceToken::create([
            'user_id' => $user->id,
            'token' => 'fcm-registration-token',
            'platform' => MobileDeviceToken::PLATFORM_ANDROID,
            'app_type' => MobileDeviceToken::APP_MAHASISWA,
            'is_active' => true,
        ]);
        config([
            'services.fcm.project_id' => null,
            'services.fcm.credentials_path' => null,
        ]);
        Http::fake();

        $sent = app(MobilePushService::class)->sendToUsers(
            [$user->id],
            'Pembayaran berhasil',
            'Tagihan telah dibayar.',
        );

        $this->assertSame(0, $sent);
        Http::assertNothingSent();
    }
}
