<?php

namespace Tests\Feature;

use App\Helpers\Utility;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class SecurityAuditRemediationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->group(base_path('routes/admin.php'));
        app('router')->getRoutes()->refreshNameLookups();
        app('router')->getRoutes()->refreshActionLookups();
    }

    public function test_stray_public_php_files_are_removed(): void
    {
        $this->assertFileDoesNotExist(public_path('billy.php'));
        $this->assertFileDoesNotExist(public_path('ip.php'));
    }

    public function test_previously_unauthenticated_admin_routes_require_admin_auth(): void
    {
        $loginUrl = route('admin.login');

        $postRoutes = [
            route('admin.settings.2fa'),
            route('admin.settings.alert-email'),
            route('admin.settings.update_treshold'),
            route('admin.settings.new-device-policy'),
            route('kyc_configuaration_settings'),
            route('crypto.settings.percentage.save'),
            route('crypto.settings.provider.save'),
            route('payment.replay', ['id' => 1]),
            route('sugo.replay', ['id' => 1]),
            route('admin.global-requests.store'),
            route('admin.global-requests.resolve', ['id' => 1]),
            route('admin.eligibility.countries.store'),
            route('admin.eligibility.settings.update'),
            route('admin.help-center.articles.store'),
            route('admin.help-center.categories.store'),
            route('admin.help-center.support-team.store'),
        ];

        foreach ($postRoutes as $url) {
            $response = $this->post($url, []);
            $response->assertRedirect($loginUrl);
        }

        $getRoutes = [
            route('payment.index'),
            route('payment.data'),
            route('sugo.index'),
            route('sugo.data'),
            route('kyc.configure'),
            route('providers.index'),
            route('admin.global-requests.builder'),
            route('admin.global-requests.index'),
            route('admin.eligibility.index'),
            route('admin.eligibility.countries'),
            route('admin.help-center.articles.index'),
            route('admin.help-center.categories.index'),
            route('admin.help-center.support-team.index'),
        ];

        foreach ($getRoutes as $url) {
            $response = $this->get($url);
            $response->assertRedirect($loginUrl);
        }
    }

    public function test_korapay_webhook_rejects_missing_invalid_and_unconfigured_signatures(): void
    {
        $servicesConfig = require config_path('services.php');
        $this->assertArrayHasKey('korapay', $servicesConfig);
        $this->assertArrayHasKey('secret_key', $servicesConfig['korapay']);

        $payload = [
            'event' => 'charge.success',
            'data'  => [
                'reference' => 'KPY-TEST-REF-' . uniqid(),
                'amount'    => 5000,
                'status'    => 'success',
            ],
        ];

        // 1. Missing X-Korapay-Signature header -> 401
        config(['services.korapay.secret_key' => 'sk_test_korapay_secret_123']);
        $this->postJson('/api/webhook/korapay', $payload)
            ->assertStatus(401);

        // 2. Invalid signature -> 401
        $this->postJson('/api/webhook/korapay', $payload, [
            'X-Korapay-Signature' => 'deadbeef_forged_signature',
        ])->assertStatus(401);

        // 3. Unconfigured secret_key -> fail closed (401)
        config(['services.korapay.secret_key' => '']);
        $forgedWithEmptyKey = hash_hmac('sha256', json_encode($payload['data'], JSON_UNESCAPED_SLASHES), '');
        $this->postJson('/api/webhook/korapay', $payload, [
            'X-Korapay-Signature' => $forgedWithEmptyKey,
        ])->assertStatus(401);

        // 4. Valid HMAC signature passes the signature enforcement boundary (must NOT return 401)
        config(['services.korapay.secret_key' => 'sk_test_korapay_secret_123']);
        $validSignature = hash_hmac(
            'sha256',
            json_encode($payload['data'], JSON_UNESCAPED_SLASHES),
            'sk_test_korapay_secret_123'
        );

        $response = $this->postJson('/api/webhook/korapay', [
            'event' => 'unknown.noop.event',
            'data'  => $payload['data'],
        ], [
            'X-Korapay-Signature' => $validSignature,
        ]);

        $this->assertNotEquals(401, $response->getStatusCode());
    }

    public function test_utility_get_exception_details_hides_internals_when_app_debug_is_false(): void
    {
        $exception = new RuntimeException('Sensitive SQLSTATE[42S02] details');

        config(['app.debug' => false]);
        $prodDetails = Utility::getExceptionDetails($exception);
        $this->assertSame([], $prodDetails);

        config(['app.debug' => true]);
        $debugDetails = Utility::getExceptionDetails($exception);
        $this->assertArrayHasKey('message', $debugDetails);
        $this->assertArrayHasKey('file', $debugDetails);
        $this->assertSame('Sensitive SQLSTATE[42S02] details', $debugDetails['message']);
    }

    public function test_wallet_helpers_enforce_positive_amounts_and_bcmath_precision(): void
    {
        $user = User::factory()->create([
            'email'             => 'wallet-sec-' . uniqid() . '@reoncash.test',
            'password'          => Hash::make('Password123!'),
            'email_verified_at' => now(),
            'phone'             => '080' . random_int(10000000, 99999999),
        ]);

        $wallet = Wallet::create([
            'user_id' => $user->id,
            'amount'  => '100.10',
            'status'  => 'active',
        ]);

        // Exact bcmath addition (0.10 + 0.20 = 0.30 without float drift)
        Wallet::credit_recipient(0.20, $user->id);
        $wallet->refresh();
        $this->assertSame('100.30', number_format((float) $wallet->amount, 2, '.', ''));

        $this->actingAs($user);

        Wallet::add_to_wallet(10.05);
        $wallet->refresh();
        $this->assertSame('110.35', number_format((float) $wallet->amount, 2, '.', ''));

        Wallet::credit_user_wallet(5.15, $user->id);
        $wallet->refresh();
        $this->assertSame('115.50', number_format((float) $wallet->amount, 2, '.', ''));

        Wallet::remove_From_wallet(15.50);
        $wallet->refresh();
        $this->assertSame('100.00', number_format((float) $wallet->amount, 2, '.', ''));

        // Negative or zero credit must be rejected (returns null, balance unchanged)
        $this->assertNull(Wallet::credit_recipient(-50.00, $user->id));
        $this->assertNull(Wallet::credit_user_wallet(-25.00, $user->id));
        $this->assertNull(Wallet::add_to_wallet(0.00));

        // Negative debit must be rejected (balance unchanged)
        Wallet::remove_From_wallet(-10.00);
        $wallet->refresh();
        $this->assertSame('100.00', number_format((float) $wallet->amount, 2, '.', ''));

        // Overdraft debit must be rejected (balance unchanged)
        Wallet::remove_From_wallet(500.00);
        $wallet->refresh();
        $this->assertSame('100.00', number_format((float) $wallet->amount, 2, '.', ''));
    }

    public function test_epin_permit_route_enforces_idempotency_middleware(): void
    {
        $route = collect(app('router')->getRoutes()->getRoutes())
            ->first(fn ($r) => $r->uri() === 'api/payment/pay/epin/permit');

        $this->assertNotNull($route, 'Route api/payment/pay/epin/permit should exist.');
        $this->assertContains('idempotency:true', $route->gatherMiddleware());
    }
}
