<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\IAM\PasswordResetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordResetAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware();
        Mail::fake();
    }

    public function test_reset_request_is_logged_with_email_and_matched_user(): void
    {
        $user = User::factory()->create(['email' => 'ada@kampus.test', 'is_active' => true]);

        $this->postJson('/api/auth/forgot-password', ['email' => 'ada@kampus.test'])->assertOk();

        $log = AuditLog::where('action', 'password_reset_request')->sole();
        $this->assertSame($user->id, (int) $log->user_id);
        $this->assertSame('ada@kampus.test', $log->new_values['email']);
        $this->assertTrue($log->new_values['email_terdaftar']);
    }

    public function test_unknown_email_and_bad_token_are_logged(): void
    {
        $this->postJson('/api/auth/forgot-password', ['email' => 'tidak@kampus.test'])->assertOk();
        $this->postJson('/api/auth/reset-password', [
            'email' => 'tidak@kampus.test', 'token' => 'rahasia-token',
            'password' => 'password-baru', 'password_confirmation' => 'password-baru',
        ])->assertStatus(422);

        $request = AuditLog::where('action', 'password_reset_request_failed')->sole();
        $this->assertNull($request->user_id);
        $this->assertSame('tidak@kampus.test', $request->new_values['email']);
        $failed = AuditLog::where('action', 'password_reset_failed')->sole();
        $this->assertStringNotContainsString('rahasia-token', json_encode($failed->new_values));
        $this->assertStringNotContainsString('password-baru', json_encode($failed->new_values));
    }

    public function test_audit_failure_does_not_break_password_reset(): void
    {
        $user = User::factory()->create(['email' => 'ada@kampus.test', 'is_active' => true]);
        $token = app(PasswordResetService::class)->createToken($user);
        // Error (bukan Exception) lolos dari penangkap bawaan AuditLogService.
        AuditLog::creating(function (AuditLog $log) {
            if (str_starts_with($log->action, 'password_reset')) {
                throw new \Error('audit gagal');
            }
        });

        $this->postJson('/api/auth/reset-password', [
            'email' => 'ada@kampus.test', 'token' => $token,
            'password' => 'password-baru', 'password_confirmation' => 'password-baru',
        ])->assertOk();

        $this->assertTrue(Hash::check('password-baru', $user->fresh()->password));
    }
}
