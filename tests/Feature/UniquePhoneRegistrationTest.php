<?php

namespace Tests\Feature;

use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class UniquePhoneRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_is_normalized_to_one_format(): void
    {
        $this->assertSame('081234567890', PhoneNumber::normalize('0812-3456-7890'));
        $this->assertSame('081234567890', PhoneNumber::normalize('+62 812 3456 7890'));
        $this->assertSame('081234567890', PhoneNumber::normalize('6281234567890'));
        $this->assertSame('081234567890', PhoneNumber::normalize('81234567890'));
        $this->assertNull(PhoneNumber::normalize('  '));
        $this->assertNull(PhoneNumber::normalize(null));
    }

    public function test_user_model_stores_normalized_phone(): void
    {
        $user = User::factory()->create(['phone' => '+62 812-3456-7890']);

        $this->assertSame('081234567890', $user->fresh()->phone);
    }

    public function test_register_rejects_duplicate_phone_in_any_format(): void
    {
        User::factory()->create(['phone' => '081234567890']);

        $request = RegisterRequest::create('/api/register', 'POST', [
            'username' => 'userbaru',
            'email' => 'baru@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'phone' => '+62 812 3456 7890',
        ]);
        $request->setContainer(app())->setRedirector(app('redirect'));
        (new \ReflectionMethod($request, 'prepareForValidation'))->invoke($request);

        $validator = Validator::make($request->all(), $request->rules());

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('phone', $validator->errors()->toArray());
    }
}
