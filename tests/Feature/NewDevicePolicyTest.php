<?php

namespace Tests\Feature;

use App\Mail\NewDeviceVerificationMail;
use App\Models\Admin;
use App\Models\Settings;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\UserDevice;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class NewDevicePolicyTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::fake();

        Route::middleware('web')->group(base_path('routes/admin.php'));
        app('router')->getRoutes()->refreshNameLookups();
        app('router')->getRoutes()->refreshActionLookups();
    }

    private function createAdmin(): Admin
    {
        return Admin::create([
            'first_name' => 'Policy',
            'last_name'  => 'Admin',
            'email'      => 'ndp-admin-' . uniqid() . '@reoncash.test',
            'password'   => Hash::make('secret123'),
            'role'       => 'super_admin',
            'is_active'  => true,
        ]);
    }

    private function createUserWithWallet(float $balance = 200000.0): array
    {
        $user = User::factory()->create([
            'email'                 => 'ndp-user-' . uniqid() . '@reoncash.test',
            'password'              => Hash::make('Password123!'),
            'email_verified_at'     => now(),
            'account_level'         => 'tier_3',
            'is_active'             => true,
            'is_ban'                => false,
            'is_account_restricted' => false,
            'phone'                 => '080' . random_int(10000000, 99999999),
        ]);

        $wallet = Wallet::create([
            'user_id' => $user->id,
            'amount'  => number_format($balance, 2, '.', ''),
            'status'  => 'active',
        ]);

        return [$user, $wallet];
    }

    public function test_unauthenticated_guest_cannot_update_new_device_policy(): void
    {
        $this->post(route('admin.settings.new-device-policy'), [
            'new_device_policy_enabled' => '1',
            'new_device_limit'          => 25000,
        ])->assertRedirect(route('admin.login'));
    }

    public function test_admin_can_enable_policy_with_custom_limit_enforce_spend_and_disable_cleanly(): void
    {
        $admin = $this->createAdmin();
        [$user, $wallet] = $this->createUserWithWallet(200000.0);

        // 1. Admin enables policy with custom ₦25,000.00 limit
        $this->actingAs($admin, 'admin')
            ->post(route('admin.settings.new-device-policy'), [
                'new_device_policy_enabled' => '1',
                'new_device_limit'          => 25000,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('1', (string) Settings::get('new_device_policy_enabled'));
        $this->assertSame('25000.00', (string) Settings::get('new_device_limit'));

        // 2. New device login triggers NewDeviceVerificationMail with dynamic amount = 25000.0 and policy_enabled = true
        $this->app['auth']->forgetGuards();
        $deviceId = 'new-dev-' . uniqid();

        $this->postJson('/api/auth/login', [
            'email_or_username' => $user->email,
            'password'          => 'Password123!',
            'device_id'         => $deviceId,
        ])->assertOk();

        Mail::assertSent(NewDeviceVerificationMail::class, function (NewDeviceVerificationMail $mail) use ($user) {
            $html = $mail->render();

            return $mail->user->id === $user->id
                && (float) ($mail->deviceInfo['amount'] ?? 0) === 25000.0
                && !empty($mail->deviceInfo['policy_enabled'])
                && str_contains($html, '25,000.00');
        });

        $device = UserDevice::where('user_id', $user->id)->where('device_id', $deviceId)->firstOrFail();
        $this->assertTrue((bool) $device->is_new_device);
        $this->assertNotNull($device->restriction_lifted_at);

        // 3. Spending within ₦25,000.00 is allowed
        [$allowed1, $msg1] = TransactionLog::checkLimits($user->fresh(), 15000.00, $wallet);
        $this->assertTrue($allowed1, (string) $msg1);

        // Record a ₦15,000 debit since verification
        TransactionLog::create([
            'user_id'               => $user->id,
            'wallet_id'             => $wallet->id,
            'transaction_reference' => 'NDP-TX-' . uniqid(),
            'type'                  => 'debit',
            'category'              => 'external_bank_transfer',
            'service_type'          => 'external_bank_transfer',
            'amount'                => '15000.00',
            'status'                => 'successful',
            'currency'              => 'NGN',
            'provider'              => 'nomba',
        ]);

        // Another ₦10,000 (total ₦25,000) is allowed
        [$allowed2, $msg2] = TransactionLog::checkLimits($user->fresh(), 10000.00, $wallet);
        $this->assertTrue($allowed2, (string) $msg2);

        // Another ₦10,000.01 (total ₦25,000.01 > ₦25,000) is BLOCKED with the dynamic limit in the message
        [$blocked, $blockMsg, $meta] = TransactionLog::checkLimits($user->fresh(), 10000.01, $wallet);
        $this->assertFalse($blocked);
        $this->assertStringContainsString('25,000.00', (string) $blockMsg);
        $this->assertSame('NEW_DEVICE_LIMIT_EXCEEDED', $meta['error_code'] ?? null);

        // 4. Admin disables the policy -> enforcement lifts immediately & new device logins send NO verification email
        $this->actingAs($admin, 'admin')
            ->post(route('admin.settings.new-device-policy'), [
                'new_device_policy_enabled' => '0',
                'new_device_limit'          => 25000,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('0', (string) Settings::get('new_device_policy_enabled'));

        // Same ₦10,000.01 transaction is now ALLOWED immediately
        [$allowedAfterDisable, $msgAfterDisable] = TransactionLog::checkLimits($user->fresh(), 10000.01, $wallet);
        $this->assertTrue($allowedAfterDisable, (string) $msgAfterDisable);

        // Fresh login on another brand-new device sends NO NewDeviceVerificationMail when policy is disabled
        Mail::fake();
        $user->forceFill(['email_verified_at' => now()])->save();
        $this->app['auth']->forgetGuards();

        $secondDeviceId = 'new-dev-off-' . uniqid();
        $this->postJson('/api/auth/login', [
            'email_or_username' => $user->email,
            'password'          => 'Password123!',
            'device_id'         => $secondDeviceId,
        ])->assertOk();

        Mail::assertNotSent(NewDeviceVerificationMail::class);

        $secondDevice = UserDevice::where('user_id', $user->id)->where('device_id', $secondDeviceId)->firstOrFail();
        $this->assertFalse((bool) $secondDevice->is_new_device);
    }
}
