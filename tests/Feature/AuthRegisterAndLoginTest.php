<?php

namespace Tests\Feature;

use App\Mail\SendOtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthRegisterAndLoginTest extends TestCase
{
    use DatabaseTransactions;

    private function registrationPayload(array $overrides = []): array
    {
        $suffix = Str::lower(Str::random(6));

        return array_merge([
            'first_name' => 'John',
            'last_name' => 'Doe',
            'phone_number' => '080' . random_int(10000000, 99999999),
            'email' => "john.{$suffix}@payking.test",
            'password' => 'Secret123!',
            'username' => "johndoe_{$suffix}",
            'transaction_pin' => '1234',
            'device_token' => 'fcm-token-123',
            'device_type' => 'android',
            'device_id' => 'device-' . $suffix,
            'device_name' => 'Pixel 8',
            'platform' => 'Android 14',
            'app_version' => '1.0.0',
            'country' => 'NG',
            'dob' => '1995-05-15',
            'gender' => 'male',
        ], $overrides);
    }

    public function test_user_can_register_end_to_end_and_receive_wallet_role_and_token(): void
    {
        $payload = $this->registrationPayload();

        $response = $this->postJson('/api/auth/register', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'status' => true,
                'message' => 'User registered successfully',
            ])
            ->assertJsonStructure([
                'status',
                'message',
                'data' => [
                    'user' => [
                        'type',
                        'id',
                        'attributes' => [
                            'first_name',
                            'last_name',
                            'email',
                            'phone',
                            'username',
                        ],
                    ],
                    'token',
                ],
            ]);

        $user = User::where('email', $payload['email'])->first();
        $this->assertNotNull($user);
        $this->assertNotNull($user->wallet);
        $this->assertTrue($user->hasRole('user'));
    }

    public function test_registered_user_can_login_with_email_or_username_and_device_metadata(): void
    {
        $payload = $this->registrationPayload();
        $this->postJson('/api/auth/register', $payload)->assertStatus(201);

        // 1. Login with email
        $emailLogin = $this->postJson('/api/auth/login', [
            'email_or_username' => $payload['email'],
            'password' => $payload['password'],
            'device_id' => $payload['device_id'],
        ]);

        $emailLogin->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Login successful',
            ])
            ->assertJsonStructure([
                'data' => ['user', 'token'],
            ]);

        // 2. Login with username + extra mobile device metadata
        $usernameLogin = $this->postJson('/api/auth/login', [
            'email_or_username' => $payload['username'],
            'password' => $payload['password'],
            'device_id' => $payload['device_id'],
            'device_token' => 'fcm-updated-token',
            'device_type' => 'ios',
            'device_name' => 'iPhone 15',
            'platform' => 'iOS 17',
            'app_version' => '1.0.1',
        ]);

        $usernameLogin->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'Login successful',
            ]);
    }

    public function test_login_with_wrong_password_returns_401(): void
    {
        $payload = $this->registrationPayload();
        $this->postJson('/api/auth/register', $payload)->assertStatus(201);

        $response = $this->postJson('/api/auth/login', [
            'email_or_username' => $payload['email'],
            'password' => 'WrongPassword999!',
            'device_id' => $payload['device_id'],
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'status' => false,
                'message' => 'Invalid credentials',
            ]);
    }

    public function test_user_can_login_with_pin_and_rejects_invalid_pin(): void
    {
        $payload = $this->registrationPayload();
        $this->postJson('/api/auth/register', $payload)->assertStatus(201);

        $validPinResponse = $this->postJson('/api/auth/login-pin', [
            'email' => $payload['email'],
            'pin' => '1234',
            'device_token' => 'fcm-pin-token',
        ]);

        $validPinResponse->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'User logged in successfully.',
            ])
            ->assertJsonStructure([
                'data' => ['user', 'token'],
            ]);

        $invalidPinResponse = $this->postJson('/api/auth/login-pin', [
            'email' => $payload['email'],
            'pin' => '9999',
            'device_token' => 'fcm-pin-token',
        ]);

        $invalidPinResponse->assertStatus(401)
            ->assertJson([
                'status' => false,
                'message' => 'Incorrect PIN.',
            ]);
    }

    public function test_email_otp_verification_and_authenticated_user_profile_and_logout(): void
    {
        Mail::fake();

        $payload = $this->registrationPayload();
        $regResponse = $this->postJson('/api/auth/register', $payload)->assertStatus(201);
        $token = $regResponse->json('data.token');

        // Send OTP
        $this->postJson('/api/auth/resend-email-otp', [
            'email' => $payload['email'],
        ])->assertStatus(200);

        Mail::assertSent(SendOtpMail::class);
        $otp = Cache::get('verify_email_' . $payload['email']);
        $this->assertNotNull($otp);

        // Confirm OTP
        $this->postJson('/api/auth/verify-email', [
            'email' => $payload['email'],
            'otp' => (string) $otp,
        ])->assertStatus(200);

        // Fetch authenticated /api/user
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/user')
            ->assertStatus(200)
            ->assertJsonPath('data.attributes.email', $payload['email']);

        // Update profile
        $newUsername = 'updated_' . Str::lower(Str::random(6));
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/update/profile', [
                'username' => $newUsername,
                'nationality' => 'NG',
            ])
            ->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonMissing(['pin']);

        // Logout
        $this->withHeader('Authorization', 'Bearer ' . $token)
            ->postJson('/api/auth/logout')
            ->assertStatus(200)
            ->assertJson(['status' => true]);
    }
}
