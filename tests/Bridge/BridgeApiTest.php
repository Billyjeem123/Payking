<?php

namespace BridgeTests;

use App\Http\Controllers\v1\Bridge\BridgeController;
use App\Models\Bridge\BridgeAccount;
use App\Models\Bridge\BridgeCustomer;
use App\Models\Bridge\BridgeOperation;
use App\Models\Bridge\BridgePayout;
use App\Models\Bridge\BridgeQuote;
use App\Models\Bridge\BridgeWebhookEvent;
use App\Models\User;
use App\Services\Bridge\BridgeClient;
use App\Services\Bridge\BridgeOperations;
use App\Services\Bridge\BridgeService;
use App\Services\Bridge\BridgeWebhookSignature;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Orchestra\Testbench\TestCase;

class BridgeApiTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [\Laravel\Sanctum\SanctumServiceProvider::class];
    }
    private User $user;
    private BridgeCustomer $customer;
    private BridgeAccount $wallet;
    private BridgeAccount $beneficiary;

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('x', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]);
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);
        $app['config']->set('bridge', require __DIR__.'/../../config/bridge.php');
        foreach (['enabled', 'onboarding_enabled', 'receiving_enabled', 'payouts_enabled', 'routes.usd.enabled', 'routes.eur.enabled',
            'routes.usd.rails.ach.enabled', 'routes.eur.rails.sepa.enabled', 'routes.gbp.rails.faster_payments.enabled'] as $flag) {
            $app['config']->set('bridge.'.$flag, true);
        }
        $app['config']->set('bridge.api_key', 'test-only-key');
        $app['config']->set('bridge.environment', 'sandbox');
        $app['config']->set('view.paths', [__DIR__.'/../../resources/views']);
    }

    protected function defineRoutes($router): void
    {
        Route::prefix('api')->group(__DIR__.'/../../routes/bridge.php');
        Route::middleware('web')->group(__DIR__.'/../../routes/bridge-web.php');
        Route::post('/admin/bridge/settings', [\App\Http\Controllers\v1\Admin\BridgeSettingsController::class, 'update'])->middleware(\App\Http\Middleware\AdminAuthentication::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('settings', function (Blueprint $table) {
            $table->id(); $table->string('key')->unique(); $table->text('value')->nullable(); $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email');
            $table->string('pin');
            $table->boolean('is_ban')->default(false);
            $table->boolean('is_account_restricted')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });
        (require __DIR__.'/../../database/migrations/2026_09_08_000001_create_bridge_api_tables.php')->up();
        (require __DIR__.'/../../database/migrations/2026_11_14_000001_add_bridge_payout_route_pricing.php')->up();
        (require __DIR__.'/../../database/migrations/2026_11_16_000001_add_error_detail_to_bridge_operations.php')->up();
        LedgerSchema::create();
        $this->user = User::create(['first_name' => 'Ada', 'last_name' => 'Example', 'email' => 'ada@example.test', 'pin' => password_hash('1234', PASSWORD_BCRYPT)]);
        $this->customer = BridgeCustomer::create(['user_id' => $this->user->id, 'environment' => 'sandbox', 'provider_id' => 'customer_test', 'status' => 'active', 'data' => $this->customerData()]);
        $this->wallet = BridgeAccount::create(['bridge_customer_id' => $this->customer->id, 'kind' => 'wallet', 'resource_key' => 'solana', 'provider_id' => 'wallet_test', 'chain' => 'solana', 'data' => $this->walletData()]);
        $this->beneficiary = BridgeAccount::create(['bridge_customer_id' => $this->customer->id, 'kind' => 'beneficiary', 'resource_key' => 'bank_test', 'provider_id' => 'bank_test', 'currency' => 'usd', 'data' => $this->bankData()]);
        LedgerSchema::fund($this->user->id, 'usd', '500.00');
        \Laravel\Sanctum\Sanctum::actingAs($this->user);
        Http::preventStrayRequests();
    }

    public static function unresolvedOnboardingStatuses(): array
    {
        return [['pending'], ['processing'], ['review']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unresolvedOnboardingStatuses')]
    public function test_onboarding_conflict_returns_existing_operation_for_polling(string $status): void
    {
        $first = $this->postJson('/api/bridge/onboarding', [], ['Idempotency-Key' => 'onboarding-original'])
            ->assertStatus(202);
        $id = $first->json('data.operation_id');
        BridgeOperation::findOrFail($id)->update(['status' => $status]);

        $response = $this->postJson('/api/bridge/onboarding', [], ['Idempotency-Key' => 'onboarding-new-key'])
            ->assertStatus(409)
            ->assertJsonPath('status', false)
            ->assertJsonPath('error_code', 'BRIDGE_OPERATION_PENDING')
            ->assertJsonPath('data.operation_id', $id)
            ->assertJsonPath('data.status', $status)
            ->assertJsonPath('data.status_url', $first->json('data.status_url'));

        $this->getJson($response->json('data.status_url'))->assertOk()
            ->assertJsonPath('data.id', $id)->assertJsonPath('data.status', $status);
        $this->assertSame(1, BridgeOperation::count());
        Http::assertNothingSent();
    }

    private function customerData(): array
    {
        return ['id' => 'customer_test', 'first_name' => 'Ada', 'last_name' => 'Example', 'status' => 'active', 'has_accepted_terms_of_service' => true,
            'residential_address' => ['country' => 'NGA'], 'endorsements' => [['name' => 'base', 'status' => 'approved'], ['name' => 'sepa', 'status' => 'approved']],
            'capabilities' => ['payin_fiat' => 'active', 'payout_fiat' => 'active']];
    }

    private function walletData(): array
    {
        return ['id' => 'wallet_test', 'chain' => 'solana', 'balances' => [['currency' => 'usdc', 'chain' => 'solana', 'balance' => '500.000000']]];
    }

    private function bankData(): array
    {
        return ['id' => 'bank_test', 'customer_id' => 'customer_test', 'active' => true, 'currency' => 'usd', 'account_owner_name' => 'Ada Example', 'last_4' => '1234'];
    }

    private function quote(): BridgeQuote
    {
        return BridgeQuote::create(['id' => (string) Str::uuid(), 'bridge_customer_id' => $this->customer->id,
            'wallet_id' => $this->wallet->id, 'beneficiary_id' => $this->beneficiary->id, 'amount' => '100.00', 'currency' => 'usd',
            'total_debit' => '100.00', 'source_amount' => '100.00', 'source_fee' => '0.00', 'source_total' => '100.00',
            'data' => ['request' => ['on_behalf_of' => 'customer_test', 'amount' => '100.00', 'developer_fee' => '0.00',
                'source' => ['payment_rail' => 'bridge_wallet', 'currency' => 'usdc', 'bridge_wallet_id' => 'wallet_test'],
                'destination' => ['payment_rail' => 'ach', 'currency' => 'usd', 'external_account_id' => 'bank_test']]], 'expires_at' => now()->addMinutes(5)]);
    }

    private function fakeProvider(callable $transfers): void
    {
        Http::fake(function ($request) use ($transfers) {
            if (str_ends_with($request->url(), '/transfers') || str_contains($request->url(), '/transfers/')) {
                return $transfers($request);
            }
            if (str_ends_with($request->url(), '/wallets/wallet_test')) {
                return Http::response($this->walletData());
            }
            if (str_ends_with($request->url(), '/external_accounts/bank_test')) {
                return Http::response($this->bankData());
            }
            if (str_ends_with($request->url(), '/customers/customer_test')) {
                return Http::response($this->customerData());
            }
            throw new \RuntimeException('Unexpected fake request: '.$request->url());
        });
    }

    public function test_payout_acceptance_replays_without_storing_pin_or_double_reserving(): void
    {
        $body = ['quote_id' => $this->quote()->id, 'transaction_pin' => '1234'];
        $headers = ['Idempotency-Key' => 'payout-key-123'];
        $first = $this->postJson('/api/bridge/payouts', $body, $headers)->assertStatus(202);
        $this->postJson('/api/bridge/payouts', $body, $headers)->assertStatus(202)->assertJsonPath('data.operation_id', $first->json('data.operation_id'));
        $this->assertSame(1, BridgePayout::count());
        $this->assertSame(1, BridgeOperation::count());
        $operation = BridgeOperation::first();
        $this->assertArrayNotHasKey('transaction_pin', $operation->payload);
        $this->assertStringNotContainsString('quote_id', DB::table('bridge_operations')->value('payload'));
        Http::assertNothingSent();
    }

    public function test_beneficiary_delete_is_blocked_while_paying_then_hides_and_frees_the_account(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->postJson('/api/bridge/payouts', ['quote_id' => $this->quote()->id, 'transaction_pin' => '1234'], ['Idempotency-Key' => 'payout-delete-1'])->assertStatus(202);
        $deletes = 0;
        Http::fake(function ($request) use (&$deletes) {
            $this->assertSame('DELETE', $request->method());
            $this->assertStringEndsWith('/customers/customer_test/external_accounts/bank_test', $request->url());
            $deletes++;
            return Http::response(['id' => 'bank_test', 'active' => false]);
        });
        $this->deleteJson('/api/bridge/beneficiaries/'.$this->beneficiary->id)->assertStatus(409)->assertJsonPath('error_code', 'BRIDGE_BENEFICIARY_IN_USE');
        $this->assertSame(0, $deletes);

        BridgePayout::query()->update(['status' => 'processed']);
        $this->deleteJson('/api/bridge/beneficiaries/'.$this->beneficiary->id)->assertOk()->assertJsonPath('data.deleted', true);
        $this->deleteJson('/api/bridge/beneficiaries/'.$this->beneficiary->id)->assertOk();
        $this->assertSame(1, $deletes);
        $this->assertSame('deleted:'.$this->beneficiary->id, DB::table('bridge_accounts')->where('id', $this->beneficiary->id)->value('resource_key'));

        // Hidden from the list and unusable for new quotes; other customers' and non-beneficiary ids are 404.
        $this->getJson('/api/bridge/beneficiaries')->assertOk()->assertJsonCount(0, 'data.data');
        $this->postJson('/api/bridge/payout-quotes', ['wallet_id' => $this->wallet->id, 'beneficiary_id' => $this->beneficiary->id, 'currency' => 'usd', 'amount' => '10.00'],
            ['Idempotency-Key' => 'quote-deleted-1'])->assertStatus(422)->assertJsonPath('error_code', 'BRIDGE_ACCOUNT_DELETED');
        $this->deleteJson('/api/bridge/beneficiaries/'.$this->wallet->id)->assertNotFound();
    }

    public function test_same_key_changed_payload_conflicts_and_second_payout_cannot_spend_reserved_wallet(): void
    {
        $operations = app(BridgeOperations::class);
        $operations->enqueue($this->customer, 'payout', 'same-key-123', ['quote_id' => $this->quote()->id]);
        $other = $this->quote();
        $this->postJson('/api/bridge/payouts', ['quote_id' => $other->id, 'transaction_pin' => '1234'], ['Idempotency-Key' => 'same-key-123'])->assertStatus(409)->assertJsonPath('error_code', 'IDEMPOTENCY_CONFLICT');
        $this->postJson('/api/bridge/payouts', ['quote_id' => $other->id, 'transaction_pin' => '1234'], ['Idempotency-Key' => 'new-key-1234'])->assertStatus(409)->assertJsonPath('error_code', 'BRIDGE_WALLET_BUSY');
        $this->assertSame(1, BridgeOperation::count());
        $this->assertNull($other->fresh()->consumed_at);
    }

    public function test_pin_and_feature_switch_are_enforced(): void
    {
        $body = ['quote_id' => $this->quote()->id, 'transaction_pin' => '9999'];
        $this->postJson('/api/bridge/payouts', $body, ['Idempotency-Key' => 'pin-test-1234'])->assertStatus(403);
        config(['bridge.payouts_enabled' => false]);
        $body['transaction_pin'] = '1234';
        $this->postJson('/api/bridge/payouts', $body, ['Idempotency-Key' => 'pin-test-1234'])->assertStatus(503);
        $this->assertSame(0, BridgeOperation::count());
    }

    public function test_cross_customer_resources_are_not_accessible(): void
    {
        $quote = $this->quote();
        $other = User::create(['first_name' => 'Other', 'last_name' => 'User', 'email' => 'other@example.test', 'pin' => password_hash('1234', PASSWORD_BCRYPT)]);
        \Laravel\Sanctum\Sanctum::actingAs($other);
        $this->getJson('/api/bridge/accounts/'.$this->wallet->id)->assertStatus(404);
        $this->getJson('/api/bridge/payout-quotes/'.$quote->id)->assertStatus(404);
        $this->postJson('/api/bridge/payouts', ['quote_id' => $quote->id, 'transaction_pin' => '1234'], ['Idempotency-Key' => 'other-key-123'])->assertStatus(404);
        $this->assertSame(0, BridgeOperation::count());
    }

    public function test_provider_preview_is_dry_run_and_exact_amount_is_preserved(): void
    {
        $this->fakeProvider(fn ($request) => Http::response(['valid' => true], 200));
        $response = $this->postJson('/api/bridge/payout-quotes', ['wallet_id' => $this->wallet->id, 'beneficiary_id' => $this->beneficiary->id, 'currency' => 'usd', 'amount' => '100.10'], ['Idempotency-Key' => 'quote-key-1234'])->assertStatus(202);
        app(BridgeOperations::class)->process($response->json('data.operation_id'));
        $quote = BridgeQuote::firstOrFail();
        $this->assertSame('100.10', $quote->amount);
        $this->assertSame('100.10', $quote->data['destination_amount']);
        $this->assertSame('100.10', $quote->source_total);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['dry_run'] === true && $request['amount'] === '100.10');
        $this->assertSame(0, BridgePayout::count());
    }

    public function test_timeout_reuses_frozen_provider_key_and_holds_until_processed(): void
    {
        $operation = app(BridgeOperations::class)->enqueue($this->customer, 'payout', 'timeout-key-123', ['quote_id' => $this->quote()->id]);
        $bodies = [];
        $keys = [];
        $this->fakeProvider(function ($request) use (&$bodies, &$keys) {
            $bodies[] = $request->data();
            $keys[] = $request->header('Idempotency-Key')[0];
            if (count($keys) === 1) {
                throw new \Illuminate\Http\Client\ConnectionException('Simulated uncertain submission');
            }
            return Http::response($request->data() + ['id' => 'transfer_test', 'state' => 'payment_processed', 'updated_at' => now()->toIso8601String()], 201);
        });
        app(BridgeOperations::class)->process($operation->id);
        $this->assertSame('pending', $operation->fresh()->status);
        $this->assertTrue(BridgePayout::first()->reserved);
        $operation->fresh()->update(['next_attempt_at' => now()->subSecond()]);
        app(BridgeOperations::class)->process($operation->id);
        $this->assertSame('succeeded', $operation->fresh()->status);
        $this->assertSame('processed', BridgePayout::first()->status);
        $this->assertFalse(BridgePayout::first()->reserved);
        $this->assertSame($keys[0], $keys[1]);
        $this->assertSame($bodies[0], $bodies[1]);
    }

    public function test_expired_retry_window_never_creates_new_transfer(): void
    {
        $operation = app(BridgeOperations::class)->enqueue($this->customer, 'payout', 'expired-key-123', ['quote_id' => $this->quote()->id]);
        $operation->update(['first_attempt_at' => now()->subHours(24)]);
        app(BridgeOperations::class)->process($operation->id);
        $this->assertSame('review', $operation->fresh()->status);
        $this->assertTrue(BridgePayout::first()->reserved);
        Http::assertNothingSent();
    }

    public function test_return_after_processed_does_not_credit_any_local_wallet_and_stale_events_do_not_regress(): void
    {
        $operation = app(BridgeOperations::class)->enqueue($this->customer, 'payout', 'return-key-123', ['quote_id' => $this->quote()->id]);
        $payout = BridgePayout::first();
        $data = $this->quoteDataFor($payout) + ['id' => 'transfer_test', 'state' => 'payment_processed', 'updated_at' => '2026-09-08T10:00:00Z'];
        $service = app(BridgeService::class);
        $service->applyPayout($payout, $data, $this->customer);
        $data['state'] = 'returned';
        $data['updated_at'] = '2026-09-08T11:00:00Z';
        $service->applyPayout($payout->fresh(), $data, $this->customer);
        $this->assertSame('return_pending', $payout->fresh()->status);
        $this->assertTrue($payout->fresh()->reserved);
        $data['state'] = 'payment_submitted';
        $data['updated_at'] = '2026-09-08T12:00:00Z';
        $service->applyPayout($payout->fresh(), $data, $this->customer);
        $this->assertSame('return_pending', $payout->fresh()->status);
    }

    private function quoteDataFor(BridgePayout $payout): array
    {
        return BridgeQuote::findOrFail($payout->quote_id)->data['request'];
    }

    public function test_webhook_signature_requires_raw_body_fresh_timestamp_and_deduplicates(): void
    {
        $key = openssl_pkey_new(['config' => __DIR__.'/openssl.cnf', 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $public = openssl_pkey_get_details($key)['key'];
        config(['bridge.webhook_public_key' => $public, 'bridge.enabled' => false]);
        $body = json_encode(['event_id' => 'event_test', 'event_category' => 'customer', 'event_type' => 'customer.updated', 'event_object' => ['id' => 'customer_test']]);
        $timestamp = (string) (int) floor(microtime(true) * 1000);
        openssl_sign(hash('sha256', $timestamp.'.'.$body, true), $signature, $key, OPENSSL_ALGO_SHA256);
        $header = 't='.$timestamp.',v0='.base64_encode($signature);
        $verifier = app(BridgeWebhookSignature::class);
        $this->assertTrue($verifier->valid($body, $header, $public, (int) $timestamp, 600));
        $this->assertFalse($verifier->valid($body.' ', $header, $public, (int) $timestamp, 600));
        $this->assertFalse($verifier->valid($body, $header, $public, (int) $timestamp + 601000, 600));
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_WEBHOOK_SIGNATURE' => $header];
        $this->call('POST', '/api/webhook/bridge', [], [], [], $server, $body)->assertOk();
        $this->call('POST', '/api/webhook/bridge', [], [], [], $server, $body)->assertOk();
        $this->assertSame(1, BridgeWebhookEvent::count());
        $this->postJson('/api/webhook/bridge', [])->assertStatus(400);
    }

    public function test_missing_idempotency_header_and_numeric_amount_are_rejected(): void
    {
        $this->postJson('/api/bridge/accounts', [])->assertStatus(422);
        $this->postJson('/api/bridge/payout-quotes', ['wallet_id' => $this->wallet->id, 'beneficiary_id' => $this->beneficiary->id, 'currency' => 'usd', 'amount' => 100.10], ['Idempotency-Key' => 'invalid-amount-123'])->assertStatus(422);
    }

    private function fakeOnboardingProvider(): void
    {
        Http::fake(function ($request) {
            $url = strtok($request->url(), '?');
            if ($request->method() === 'POST' && str_ends_with($url, '/customers/tos_links')) {
                return Http::response(['url' => 'https://example.test/terms?session_token=abc']);
            }
            if ($request->method() === 'POST' && str_ends_with($url, '/customers')) {
                return Http::response(['id' => 'customer_new', 'status' => 'not_started', 'first_name' => 'Ada', 'last_name' => 'Example'], 201);
            }
            if (str_ends_with($url, '/customers/customer_new/kyc_link')) {
                return Http::response(['url' => 'https://example.test/kyc']);
            }
            if (str_ends_with($url, '/customers/customer_new')) {
                return Http::response(['id' => 'customer_new', 'status' => 'not_started']);
            }
            throw new \RuntimeException('Unexpected fake request: '.$request->url());
        });
    }

    private function callbackPathFrom(string $tosLink): string
    {
        parse_str((string) parse_url($tosLink, PHP_URL_QUERY), $query);
        $this->assertSame('abc', $query['session_token']);
        $this->assertStringStartsWith(url('/bridge/callback/'), $query['redirect_uri']);
        return parse_url($query['redirect_uri'], PHP_URL_PATH);
    }

    public function test_onboarding_returns_terms_link_inline_and_callback_creates_customer_then_redirects_to_kyc(): void
    {
        $this->customer->update(['provider_id' => null, 'status' => 'not_started', 'data' => []]);
        $this->fakeOnboardingProvider();
        $response = $this->postJson('/api/bridge/onboarding', [], ['Idempotency-Key' => 'onboarding-test-123'])->assertOk()
            ->assertJsonPath('data.status', 'succeeded')->assertJsonPath('data.result.stage', 'awaiting_terms');
        $this->assertNull($this->customer->fresh()->provider_id);
        Http::assertSentCount(1);
        $callback = $this->callbackPathFrom($response->json('data.result.tos_link'));

        $this->get($callback.'?signed_agreement_id=signed_123')->assertRedirect('https://example.test/kyc');
        $customer = $this->customer->fresh();
        $this->assertSame('customer_new', $customer->provider_id);
        $this->assertSame('kyc', $customer->data['onboarding_stage']);
        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/customers')
            && $request['email'] === 'ada@example.test' && $request['type'] === 'individual' && $request['signed_agreement_id'] === 'signed_123');
        Http::assertSent(fn ($request) => str_contains($request->url(), '/customers/customer_new/kyc_link')
            && $request['redirect_uri'] === url('/bridge/callback'));

        // Reloading the callback must not create a second Bridge customer.
        $this->get($callback.'?signed_agreement_id=signed_123')->assertRedirect('https://example.test/kyc');
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($pair) => $pair[0]->method() === 'POST' && str_ends_with($pair[0]->url(), '/customers'))->count());

        // A later onboarding call for the existing customer returns a fresh KYC link.
        $this->postJson('/api/bridge/onboarding', [], ['Idempotency-Key' => 'onboarding-test-456'])->assertOk()
            ->assertJsonPath('data.result.stage', 'kyc')->assertJsonPath('data.result.kyc_link', 'https://example.test/kyc');
    }

    public function test_onboarding_still_accepts_a_client_submitted_signed_agreement_and_uses_configured_kyc_redirect(): void
    {
        $this->customer->update(['provider_id' => null, 'status' => 'not_started', 'data' => []]);
        config(['bridge.redirect_uri' => 'https://app.example.test/done']);
        $this->fakeOnboardingProvider();
        $this->postJson('/api/bridge/onboarding', ['signed_agreement_id' => 'signed_456'], ['Idempotency-Key' => 'onboarding-test-789'])->assertOk()
            ->assertJsonPath('data.result.stage', 'kyc')->assertJsonPath('data.result.kyc_link', 'https://example.test/kyc')
            ->assertJsonPath('data.result.provider_id', 'customer_new');
        Http::assertSent(fn ($request) => str_contains($request->url(), '/kyc_link') && $request['redirect_uri'] === 'https://app.example.test/done');
    }

    public function test_terms_callback_rejects_forged_expired_and_incomplete_requests(): void
    {
        $this->customer->update(['provider_id' => null, 'status' => 'not_started', 'data' => []]);
        $service = app(BridgeService::class);
        $token = $service->callbackToken($this->customer);
        [$id, $expires, $signature] = explode('.', $token);

        $forged = ($id + 1).'.'.$expires.'.'.$signature;
        $this->get('/bridge/callback/'.$forged.'?signed_agreement_id=signed_123')->assertOk()->assertSee('This link has expired');
        $this->get('/bridge/callback/'.$token)->assertOk()->assertSee('This link has expired');
        $this->get('/bridge/callback/not-a-token?signed_agreement_id=signed_123')->assertNotFound();
        $this->travel(2)->days();
        $this->get('/bridge/callback/'.$token.'?signed_agreement_id=signed_123')->assertOk()->assertSee('This link has expired');
        $this->travelBack();

        $this->get('/bridge/callback?signed_agreement_id=signed_123')->assertOk()->assertSee('Terms accepted')->assertSee('signed_123');
        $this->get('/bridge/callback')->assertOk()->assertSee('Verification submitted');
        $this->assertSame(0, BridgeOperation::count());
        Http::assertNothingSent();
    }

    public function test_terms_callback_shows_failure_page_when_bridge_rejects_customer_creation(): void
    {
        $this->customer->update(['provider_id' => null, 'status' => 'not_started', 'data' => []]);
        Http::fake(['*/customers' => Http::response(['code' => 'invalid_parameters', 'message' => 'Invalid signed agreement'], 400)]);
        $token = app(BridgeService::class)->callbackToken($this->customer);
        $this->get('/bridge/callback/'.$token.'?signed_agreement_id=bad')->assertOk()->assertSee('We could not continue');
        $this->assertNull($this->customer->fresh()->provider_id);
        $this->assertSame('BRIDGE_HTTP_400', BridgeOperation::first()->error_code);
    }

    public function test_usd_eur_and_gbp_receiving_accounts_share_the_existing_wallet(): void
    {
        config(['bridge.routes.gbp.enabled' => true]);
        Http::fake(function ($request) {
            if ($request->method() === 'GET') {
                $data = $this->customerData();
                $data['endorsements'][] = ['name' => 'faster_payments', 'status' => 'approved'];
                return Http::response($data);
            }
            $this->assertSame(0, DB::transactionLevel());
            $this->assertSame('wallet_test', $request['destination']['bridge_wallet_id']);
            return Http::response(['id' => 'va_'.$request['source']['currency'], 'customer_id' => 'customer_test', 'status' => 'activated']);
        });
        foreach (['usd', 'eur', 'gbp'] as $currency) {
            $operation = app(BridgeOperations::class)->enqueue($this->customer, 'virtual_account', 'receiving-'.$currency, ['wallet_id' => $this->wallet->id, 'currency' => $currency]);
            app(BridgeOperations::class)->process($operation->id);
            $this->assertSame('succeeded', $operation->fresh()->status);
        }
        $this->assertSame(1, BridgeAccount::where('kind', 'wallet')->count());
        $this->assertSame(3, BridgeAccount::where('kind', 'virtual_account')->count());
    }

    public function test_country_allowlist_is_not_required_but_kyc_still_is(): void
    {
        $data = $this->customerData();
        $data['residential_address']['country'] = 'GBR';
        $this->customer->update(['data' => $data]);
        app(\App\Services\Bridge\BridgeAccess::class)->eligible($this->customer, 'usd', 'payout_fiat');
        $this->assertTrue(true);
        $this->customer->update(['status' => 'pending']);
        $this->expectException(\App\Exceptions\BridgeException::class);
        app(\App\Services\Bridge\BridgeAccess::class)->eligible($this->customer, 'usd', 'payout_fiat');
    }

    public function test_admin_settings_apply_to_api_and_disabled_writes(): void
    {
        \App\Models\Settings::set('bridge_settings', json_encode(['enabled' => false, 'environment' => 'production', 'gbp_enabled' => true]));
        $this->getJson('/api/bridge/capabilities')->assertOk()->assertJsonPath('data.enabled', false)->assertJsonPath('data.environment', 'production');
        $this->postJson('/api/bridge/onboarding', [], ['Idempotency-Key' => 'settings-disabled-123'])->assertStatus(503);
        $this->assertSame('sandbox', config('bridge.environment'));
        $this->assertSame('test-only-key', config('bridge.api_key'));
        Http::assertNothingSent();
    }

    public function test_settings_require_admin_and_validate_before_persisting(): void
    {
        $this->postJson('/admin/bridge/settings', [])->assertUnauthorized();
        $this->actingAs($this->user, 'admin');
        $values = app(\App\Services\Bridge\BridgeSettings::class)->values();
        $values['environment'] = 'invalid';
        $this->postJson('/admin/bridge/settings', $values)->assertUnprocessable();
        $this->assertDatabaseMissing('settings', ['key' => 'bridge_settings']);
        $values['environment'] = 'sandbox';
        $values['gbp_enabled'] = true;
        $values['api_key'] = 'must-not-be-saved';
        $this->postJson('/admin/bridge/settings', $values)->assertRedirect();
        $stored = json_decode(\App\Models\Settings::get('bridge_settings'), true);
        $this->assertTrue($stored['gbp_enabled']);
        $this->assertArrayNotHasKey('api_key', $stored);
        $this->getJson('/api/bridge/capabilities')->assertOk()->assertJsonPath('data.environment', 'sandbox');

        // A Tron treasury only works with USDT.
        $values = array_merge($values, ['treasury_address' => 'TJbra6QyHkvaipgdtJyKY5KowDVZnd91ct', 'treasury_chain' => 'tron', 'treasury_asset' => 'usdc']);
        $this->postJson('/admin/bridge/settings', $values)->assertUnprocessable()->assertJsonValidationErrors('treasury_asset');
        $values['treasury_asset'] = '';
        $this->postJson('/admin/bridge/settings', $values)->assertUnprocessable()->assertJsonValidationErrors('treasury_asset');
        $values = array_merge($values, ['treasury_asset' => 'usdt', 'payout_funding' => 'treasury_wallet',
            'treasury_wallet_id' => '9a5e0020-ffe3-4ad0-af6b-5e6b2befccad', 'treasury_wallet_asset' => 'usdt']);
        $this->postJson('/admin/bridge/settings', $values)->assertRedirect();
        $stored = json_decode(\App\Models\Settings::get('bridge_settings'), true);
        $this->assertSame(['tron', 'usdt', 'usdt', 'treasury_wallet'],
            [$stored['treasury_chain'], $stored['treasury_asset'], $stored['treasury_wallet_asset'], $stored['payout_funding']]);
    }

    public function test_worker_loads_saved_settings_on_every_pass(): void
    {
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->registerCommand(new \App\Console\Commands\ProcessBridge());
        \App\Models\Settings::set('bridge_settings', json_encode(['environment' => 'production']));
        $operation = app(BridgeOperations::class)->enqueue($this->customer, 'wallet', 'worker-settings-123', []);
        $this->artisan('bridge:process')->assertSuccessful();
        $this->assertSame('pending', $operation->fresh()->status);
        Http::assertNothingSent();
        \App\Models\Settings::set('bridge_settings', json_encode(['environment' => 'sandbox']));
        Http::fake(['*/customers/customer_test' => Http::response($this->customerData())]);
        $this->artisan('bridge:process')->assertSuccessful();
        $this->assertSame('succeeded', $operation->fresh()->status);
    }

    public function test_invalid_gbp_bank_fields_and_gdp_currency_are_rejected(): void
    {
        $this->postJson('/api/bridge/beneficiaries', ['currency' => 'gbp', 'account' => ['account_number' => '123', 'sort_code' => '123']],
            ['Idempotency-Key' => 'gbp-invalid-123'])->assertUnprocessable()->assertJsonValidationErrors(['account.account_number', 'account.sort_code']);
        $this->postJson('/api/bridge/virtual-accounts', ['currency' => 'gdp', 'wallet_id' => $this->wallet->id],
            ['Idempotency-Key' => 'gdp-invalid-123'])->assertUnprocessable()->assertJsonValidationErrors('currency');
        Http::assertNothingSent();
    }

    public function test_gbp_beneficiary_uses_faster_payments_and_verified_owner(): void
    {
        \App\Models\Settings::set('bridge_settings', json_encode(['gbp_enabled' => true]));
        $data = $this->customerData();
        $data['endorsements'][] = ['name' => 'faster_payments', 'status' => 'approved'];
        Http::fake(['*/customers/customer_test' => Http::response($data),
            '*/external_accounts' => Http::response(['id' => 'bank_gbp', 'customer_id' => 'customer_test', 'currency' => 'gbp', 'active' => true])]);
        $response = $this->postJson('/api/bridge/beneficiaries', [
            'currency' => 'gbp', 'bank_name' => 'Sandbox Bank', 'account' => ['account_number' => '34567890', 'sort_code' => '123456'],
            'address' => ['street_line_1' => '1 Test Road', 'city' => 'London', 'postal_code' => 'SW1A 1AA', 'country' => 'GBR'],
        ], ['Idempotency-Key' => 'gbp-beneficiary-123'])->assertOk()
            // Created inline: no polling needed.
            ->assertJsonPath('data.status', 'succeeded')->assertJsonPath('data.beneficiary.provider_id', 'bank_gbp')
            ->assertJsonPath('data.beneficiary.currency', 'gbp');
        $this->assertSame($response->json('data.result.account_id'), $response->json('data.beneficiary.id'));
        app(\App\Services\Bridge\BridgeSettings::class)->apply();
        Http::assertSent(fn ($request) => $request->method() === 'POST' && $request['account_type'] === 'gb'
            && $request['account']['sort_code'] === '123456' && $request['account_owner_name'] === 'Ada Example');
        $this->assertSame('faster_payments', app(\App\Services\Bridge\BridgeAccess::class)->route('gbp')['rail']);
        $this->assertDatabaseHas('bridge_accounts', ['currency' => 'gbp', 'provider_id' => 'bank_gbp']);
    }

    public function test_beneficiary_rejected_by_bridge_fails_inline_and_uncertain_one_stays_pending(): void
    {
        $body = ['currency' => 'usd', 'bank_name' => 'Lead Bank',
            'account' => ['account_number' => '219876395763', 'routing_number' => '101019644', 'checking_or_savings' => 'checking'],
            'address' => ['street_line_1' => '1801 Main St', 'city' => 'Kansas City', 'state' => 'MO', 'postal_code' => '64108', 'country' => 'USA']];
        $reply = Http::response(['code' => 'invalid_parameters', 'message' => 'Please resubmit the following parameters that are either missing or invalid',
            'source' => ['location' => 'body', 'key' => ['address.state' => 'is not a valid subdivision code', 'account.routing_number' => 'is invalid']]], 400);
        Http::fake(function ($request) use (&$reply) {
            return $request->method() === 'GET' ? Http::response($this->customerData()) : ($reply instanceof \Closure ? $reply() : $reply);
        });
        $this->postJson('/api/bridge/beneficiaries', $body, ['Idempotency-Key' => 'bank-rejected-1'])->assertStatus(422)
            ->assertJsonPath('status', false)->assertJsonPath('error_code', 'BRIDGE_HTTP_400')
            ->assertJsonPath('data.status', 'failed')
            // Bridge's list of offending parameters is kept, not just its generic sentence.
            ->assertJsonPath('message', 'Please resubmit the following parameters that are either missing or invalid'
                .' (address.state: is not a valid subdivision code; account.routing_number: is invalid)')
            ->assertJson(['data' => ['error_detail' => ['provider_fields' => ['address.state' => 'is not a valid subdivision code']]]]);
        $this->assertSame(1, BridgeAccount::where('kind', 'beneficiary')->count()); // only the setUp beneficiary

        // A timeout leaves the outcome uncertain: 202 and the worker retries with the same frozen request.
        $reply = fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout');
        $this->postJson('/api/bridge/beneficiaries', $body, ['Idempotency-Key' => 'bank-uncertain-1'])->assertStatus(202)
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.error_code', 'BRIDGE_UNAVAILABLE');
    }

    public function test_same_bank_account_cannot_be_saved_twice_until_deleted(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $posts = 0;
        Http::fake(function ($request) use (&$posts) {
            if ($request->method() === 'GET') {
                return Http::response($this->customerData());
            }
            if ($request->method() === 'DELETE') {
                return Http::response(['id' => 'x', 'active' => false]);
            }
            $posts++;
            return Http::response(['id' => 'bank_new_'.$posts, 'customer_id' => 'customer_test', 'active' => true, 'currency' => 'usd']);
        });
        $body = ['currency' => 'usd', 'bank_name' => 'Lead Bank',
            'account' => ['account_number' => '219876395763', 'routing_number' => '101019644', 'checking_or_savings' => 'checking'],
            'address' => ['street_line_1' => '1801 Main St', 'city' => 'Kansas City', 'state' => 'MO', 'postal_code' => '64108', 'country' => 'USA']];
        $id = $this->postJson('/api/bridge/beneficiaries', $body, ['Idempotency-Key' => 'dup-bank-1'])->assertOk()->json('data.beneficiary.id');

        // Same key replays the success; a new key with the same account (differently typed details) is a duplicate.
        $this->postJson('/api/bridge/beneficiaries', $body, ['Idempotency-Key' => 'dup-bank-1'])->assertOk()->assertJsonPath('data.beneficiary.id', $id);
        $retyped = array_replace_recursive($body, ['bank_name' => 'LEAD BANK', 'address' => ['street_line_1' => '1801 Main Street'],
            'account' => ['checking_or_savings' => 'savings']]);
        $this->postJson('/api/bridge/beneficiaries', $retyped, ['Idempotency-Key' => 'dup-bank-2'])->assertStatus(409)
            ->assertJsonPath('error_code', 'BRIDGE_BENEFICIARY_EXISTS')->assertJsonPath('data.beneficiary.id', $id)
            ->assertJsonPath('data.error_detail.beneficiary_id', $id);
        $this->postJson('/api/bridge/beneficiaries', $body, ['Idempotency-Key' => 'dup-bank-3'])->assertStatus(409);
        $this->assertSame(1, $posts);

        // A different account number is a different beneficiary.
        $other = array_replace_recursive($body, ['account' => ['account_number' => '219876395764']]);
        $this->postJson('/api/bridge/beneficiaries', $other, ['Idempotency-Key' => 'dup-bank-4'])->assertOk();

        // After deleting, the same account can be saved again as a new beneficiary.
        $this->deleteJson('/api/bridge/beneficiaries/'.$id)->assertOk();
        $this->postJson('/api/bridge/beneficiaries', $body, ['Idempotency-Key' => 'dup-bank-5'])->assertOk()
            ->assertJsonMissingPath('error_code');
        $this->assertSame(3, $posts);
        $this->assertNotSame($id, BridgeAccount::where('kind', 'beneficiary')->whereNull('deleted_at')->latest('id')->value('id'));
    }

    public function test_provider_wallet_with_required_initiation_is_not_submitted(): void
    {
        Http::fake(function ($request) {
            return Http::response(str_ends_with($request->url(), '/customers/customer_test') ? $this->customerData()
                : (str_contains($request->url(), '/wallets/') ? $this->walletData() + ['initiation_required' => true] : $this->bankData()));
        });
        $operation = app(BridgeOperations::class)->enqueue($this->customer, 'payout', 'sca-required-123', ['quote_id' => $this->quote()->id]);
        app(BridgeOperations::class)->process($operation->id);
        $this->assertSame('BRIDGE_INITIATION_REQUIRED', $operation->fresh()->error_code);
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    }

    public function test_provider_resource_payload_is_frozen_across_beneficiary_retry(): void
    {
        $input = ['currency' => 'usd', 'bank_name' => 'Example Bank',
            'account' => ['account_number' => '000123456789', 'routing_number' => '021000021', 'checking_or_savings' => 'checking'],
            'address' => ['street_line_1' => '123 Test Street', 'city' => 'New York', 'postal_code' => '10001', 'country' => 'USA']];
        $operation = app(BridgeOperations::class)->enqueue($this->customer, 'beneficiary', 'bank-retry-123', $input);
        $bodies = [];
        Http::fake(function ($request) use (&$bodies) {
            if ($request->method() === 'GET') {
                return Http::response($this->customerData());
            }
            $bodies[] = $request->data();
            if (count($bodies) === 1) {
                throw new \Illuminate\Http\Client\ConnectionException('Uncertain account creation');
            }
            return Http::response(['id' => 'bank_new', 'customer_id' => 'customer_test', 'active' => true, 'last_4' => '6789']);
        });
        app(BridgeOperations::class)->process($operation->id);
        $operation->fresh()->update(['next_attempt_at' => now()->subSecond()]);
        app(BridgeOperations::class)->process($operation->id);
        $this->assertSame('succeeded', $operation->fresh()->status);
        $this->assertSame($bodies[0], $bodies[1]);
        $this->assertSame('Ada Example', $bodies[1]['account_owner_name']);
        $this->assertArrayNotHasKey('_provider_request', $bodies[1]);
    }
}
