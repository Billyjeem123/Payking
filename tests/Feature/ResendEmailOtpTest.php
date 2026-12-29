<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class ResendEmailOtpTest extends TestCase
{
    use DatabaseTransactions;

    private function createTestUser(): User
    {
        $suffix = Str::lower(Str::random(6));

        return User::create([
            'first_name' => 'Jane',
            'last_name' => 'Smith',
            'email' => "jane.{$suffix}@payking.test",
            'phone' => '080' . random_int(10000000, 99999999),
            'username' => "janesmith_{$suffix}",
            'password' => bcrypt('Secret123!'),
            'pin' => bcrypt('1234'),
            'role' => 'user',
            'account_level' => 'tier_1',
            'account_type' => 'local',
            'has_completed_onboarding' => true,
        ]);
    }

    public function test_resend_email_otp_renders_mailable_caches_otp_and_sends_via_real_mailer_pipeline(): void
    {
        // Use real 'array' transport (NOT Mail::fake()) so Blade rendering & Symfony Mailer run completely
        config([
            'mail.default' => 'array',
            'mail.from.address' => 'no-reply@paykingweb.com',
            'mail.from.name' => 'PayKing',
        ]);

        $user = $this->createTestUser();

        $response = $this->postJson('/api/auth/resend-email-otp', [
            'email' => $user->email,
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => true,
                'message' => 'OTP sent to your email address.',
            ]);

        $cachedOtp = Cache::get('verify_email_' . $user->email);
        $this->assertNotNull($cachedOtp);
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $cachedOtp);

        // Verify actual rendered email message in array transport
        $sentMessages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertNotEmpty($sentMessages);

        $latestHtml = $sentMessages[count($sentMessages) - 1]->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString((string) $cachedOtp, (string) $latestHtml);
    }

    public function test_resend_email_otp_returns_422_for_unknown_or_invalid_email(): void
    {
        $this->postJson('/api/auth/resend-email-otp', [
            'email' => 'nonexistent_' . Str::random(8) . '@payking.test',
        ])->assertStatus(422);

        $this->postJson('/api/auth/resend-email-otp', [
            'email' => 'not-an-email',
        ])->assertStatus(422);
    }

    public function test_resend_email_otp_returns_500_when_smtp_transport_fails(): void
    {
        $user = $this->createTestUser();

        Mail::shouldReceive('to')
            ->once()
            ->with($user->email)
            ->andThrow(new TransportException('Connection could not be established with host "mailpit:1025"'));

        $response = $this->postJson('/api/auth/resend-email-otp', [
            'email' => $user->email,
        ]);

        $response->assertStatus(500)
            ->assertJson([
                'status' => false,
                'message' => 'Failed to send OTP. Try again later.',
            ]);
    }
}
