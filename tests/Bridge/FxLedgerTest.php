<?php

namespace BridgeTests;

use App\Exceptions\BridgeException;
use App\Models\Bridge\BridgeAccount;
use App\Models\Bridge\BridgeCustomer;
use App\Models\Bridge\BridgeDeposit;
use App\Models\Bridge\BridgeOperation;
use App\Models\Bridge\BridgePayout;
use App\Models\Bridge\BridgeQuote;
use App\Models\Bridge\BridgeWebhookEvent;
use App\Models\Ledger\CurrencyBalance;
use App\Models\Ledger\FxConversion;
use App\Models\Ledger\FxRateChange;
use App\Models\Ledger\LedgerEntry;
use App\Models\User;
use App\Services\Bridge\BridgeOperations;
use App\Services\Bridge\BridgeService;
use App\Services\Bridge\BridgeWebhookProcessor;
use App\Services\Ledger\FxService;
use App\Services\Ledger\LedgerService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase;

class FxLedgerTest extends TestCase
{
    private User $user;
    private BridgeCustomer $customer;
    private BridgeAccount $wallet;

    protected function getPackageProviders($app): array
    {
        return [\Laravel\Sanctum\SanctumServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('x', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]);
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);
        $app['config']->set('bridge', require __DIR__.'/../../config/bridge.php');
        foreach (['enabled', 'onboarding_enabled', 'receiving_enabled', 'payouts_enabled', 'fx_enabled', 'routes.usd.enabled', 'routes.eur.enabled',
            'routes.usd.rails.ach.enabled', 'routes.eur.rails.sepa.enabled'] as $flag) {
            $app['config']->set('bridge.'.$flag, true);
        }
        $app['config']->set('bridge.api_key', 'test-only-key');
        $app['config']->set('bridge.environment', 'sandbox');
        $app['config']->set('view.paths', [__DIR__.'/../../resources/views']);
    }

    protected function defineRoutes($router): void
    {
        Route::prefix('api')->group(__DIR__.'/../../routes/bridge.php');
        Route::post('/admin/bridge/fx-rates', [\App\Http\Controllers\v1\Admin\FxRateController::class, 'update'])
            ->middleware(['web', \App\Http\Middleware\AdminAuthentication::class])->name('admin.fx.rates.update');
        Route::post('/admin/bridge/fx-rates/bulk', [\App\Http\Controllers\v1\Admin\FxRateController::class, 'bulkUpdate'])
            ->middleware(['web', \App\Http\Middleware\AdminAuthentication::class])->name('admin.fx.rates.bulk');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('settings', function (Blueprint $table) {
            $table->id(); $table->string('key')->unique(); $table->text('value')->nullable(); $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('first_name'); $table->string('last_name'); $table->string('email'); $table->string('pin');
            $table->boolean('is_ban')->default(false); $table->boolean('is_account_restricted')->default(false);
            $table->softDeletes(); $table->timestamps();
        });
        (require __DIR__.'/../../database/migrations/2026_09_08_000001_create_bridge_api_tables.php')->up();
        (require __DIR__.'/../../database/migrations/2026_11_14_000001_add_bridge_payout_route_pricing.php')->up();
        (require __DIR__.'/../../database/migrations/2026_11_16_000001_add_error_detail_to_bridge_operations.php')->up();
        LedgerSchema::create();
        $this->user = User::create(['first_name' => 'Ada', 'last_name' => 'Example', 'email' => 'ada@example.test', 'pin' => password_hash('1234', PASSWORD_BCRYPT)]);
        $this->customer = BridgeCustomer::create(['user_id' => $this->user->id, 'environment' => 'sandbox', 'provider_id' => 'customer_test', 'status' => 'active', 'data' => $this->customerData()]);
        $this->wallet = BridgeAccount::create(['bridge_customer_id' => $this->customer->id, 'kind' => 'wallet', 'resource_key' => 'solana', 'provider_id' => 'wallet_test', 'chain' => 'solana',
            'data' => ['id' => 'wallet_test', 'chain' => 'solana', 'balances' => [['currency' => 'usdc', 'chain' => 'solana', 'balance' => '500.000000']]]]);
        LedgerSchema::fund($this->user->id, 'ngn', '200000.00');
        foreach ([['ngn', 'usd', '0.0006250000'], ['usd', 'ngn', '1550'], ['usd', 'eur', '0.9'], ['eur', 'gbp', '0.85']] as [$from, $to, $rate]) {
            app(FxService::class)->setRate($from, $to, ['rate' => $rate, 'active' => true, 'min_amount' => '1'], 1, false);
        }
        \Laravel\Sanctum\Sanctum::actingAs($this->user);
        Http::preventStrayRequests();
    }

    private function customerData(): array
    {
        return ['id' => 'customer_test', 'first_name' => 'Ada', 'last_name' => 'Example', 'status' => 'active', 'has_accepted_terms_of_service' => true,
            'endorsements' => [['name' => 'base', 'status' => 'approved'], ['name' => 'sepa', 'status' => 'approved']],
            'capabilities' => ['payin_fiat' => 'active', 'payout_fiat' => 'active']];
    }

    private function balance(string $currency): string
    {
        return app(LedgerService::class)->available($this->user->id, $currency);
    }

    private function convert(string $from, string $to, string $amount, string $key): \Illuminate\Testing\TestResponse
    {
        $quote = $this->postJson('/api/bridge/fx/quotes', ['from' => $from, 'to' => $to, 'amount' => $amount])->assertCreated();
        return $this->postJson('/api/bridge/fx/conversions', ['quote_id' => $quote->json('data.id'), 'transaction_pin' => '1234'], ['Idempotency-Key' => $key]);
    }

    public function test_ngn_to_usd_to_eur_to_gbp_moves_only_database_balances(): void
    {
        $this->convert('ngn', 'usd', '160000', 'convert-ngn-usd')->assertCreated()
            ->assertJsonPath('data.from_amount', '160000.00')->assertJsonPath('data.to_amount', '100.00')
            ->assertJsonPath('data.balances.usd.available', '100.00');
        $this->convert('usd', 'eur', '50', 'convert-usd-eur')->assertCreated()->assertJsonPath('data.to_amount', '45.00');
        $this->convert('eur', 'gbp', '45', 'convert-eur-gbp')->assertCreated()->assertJsonPath('data.to_amount', '38.25');

        $this->assertSame('40000.00', $this->balance('ngn'));
        $this->assertSame('50.00', $this->balance('usd'));
        $this->assertSame('0.00', $this->balance('eur'));
        $this->assertSame('38.25', $this->balance('gbp'));
        $this->assertSame(6, LedgerEntry::count());
        // Every leg of every conversion is visible in the transaction history.
        $this->assertSame(['NGN', 'USD', 'EUR'], DB::table('transaction_logs')->where('user_id', $this->user->id)->where('type', 'debit')->orderBy('id')->pluck('currency')->all());
        $this->assertSame(['USD', 'EUR', 'GBP'], DB::table('transaction_logs')->where('user_id', $this->user->id)->where('type', 'credit')->orderBy('id')->pluck('currency')->all());
        $this->getJson('/api/bridge/balances')->assertOk()->assertJsonCount(4, 'data');
        $this->getJson('/api/bridge/balances/history?currency=usd')->assertOk()->assertJsonCount(2, 'data.data');
        Http::assertNothingSent();
    }

    public function test_conversion_is_idempotent_and_quotes_are_single_use(): void
    {
        $quote = $this->postJson('/api/bridge/fx/quotes', ['from' => 'ngn', 'to' => 'usd', 'amount' => '16000'])->assertCreated()->json('data.id');
        $body = ['quote_id' => $quote, 'transaction_pin' => '1234'];
        $first = $this->postJson('/api/bridge/fx/conversions', $body, ['Idempotency-Key' => 'convert-replay'])->assertCreated();
        $this->postJson('/api/bridge/fx/conversions', $body, ['Idempotency-Key' => 'convert-replay'])->assertOk()->assertJsonPath('data.id', $first->json('data.id'));
        $this->postJson('/api/bridge/fx/conversions', $body, ['Idempotency-Key' => 'convert-other'])->assertStatus(409)->assertJsonPath('error_code', 'FX_QUOTE_USED');
        $other = $this->postJson('/api/bridge/fx/quotes', ['from' => 'ngn', 'to' => 'usd', 'amount' => '16000'])->json('data.id');
        $this->postJson('/api/bridge/fx/conversions', ['quote_id' => $other, 'transaction_pin' => '1234'], ['Idempotency-Key' => 'convert-replay'])
            ->assertStatus(409)->assertJsonPath('error_code', 'IDEMPOTENCY_CONFLICT');
        $this->assertSame(1, FxConversion::count());
        $this->assertSame('10.00', $this->balance('usd'));
        $this->assertSame('184000.00', $this->balance('ngn'));
    }

    public function test_quote_and_conversion_guards(): void
    {
        // Pair not configured by admin.
        $this->postJson('/api/bridge/fx/quotes', ['from' => 'gbp', 'to' => 'ngn', 'amount' => '10'])->assertStatus(422)->assertJsonPath('error_code', 'FX_RATE_UNAVAILABLE');
        // Insufficient balance and limits.
        $this->postJson('/api/bridge/fx/quotes', ['from' => 'usd', 'to' => 'ngn', 'amount' => '10'])->assertStatus(422)->assertJsonPath('error_code', 'LEDGER_INSUFFICIENT_FUNDS');
        $this->postJson('/api/bridge/fx/quotes', ['from' => 'ngn', 'to' => 'usd', 'amount' => '0.5'])->assertStatus(422)->assertJsonPath('error_code', 'FX_AMOUNT_LIMIT');
        $this->postJson('/api/bridge/fx/quotes', ['from' => 'ngn', 'to' => 'ngn', 'amount' => '10'])->assertStatus(422);

        $quote = $this->postJson('/api/bridge/fx/quotes', ['from' => 'ngn', 'to' => 'usd', 'amount' => '1600'])->assertCreated()->json('data.id');
        $this->postJson('/api/bridge/fx/conversions', ['quote_id' => $quote, 'transaction_pin' => '9999'], ['Idempotency-Key' => 'convert-bad-pin'])->assertStatus(403);
        $this->postJson('/api/bridge/fx/conversions', ['quote_id' => $quote, 'transaction_pin' => '1234'])->assertStatus(422);
        // Admin disables the pair after the quote: the locked quote is no longer honoured.
        app(FxService::class)->setRate('ngn', 'usd', ['rate' => '0.000625', 'active' => false, 'min_amount' => '1'], 1, false);
        $this->postJson('/api/bridge/fx/conversions', ['quote_id' => $quote, 'transaction_pin' => '1234'], ['Idempotency-Key' => 'convert-disabled'])
            ->assertStatus(422)->assertJsonPath('error_code', 'FX_RATE_UNAVAILABLE');
        $this->getJson('/api/bridge/fx/rates')->assertOk()->assertJsonCount(3, 'data.rates');

        // Expired quote.
        LedgerSchema::fund($this->user->id, 'usd', '10.00');
        $quote = $this->postJson('/api/bridge/fx/quotes', ['from' => 'usd', 'to' => 'ngn', 'amount' => '5'])->assertCreated()->json('data.id');
        $this->travel(61)->seconds();
        $this->postJson('/api/bridge/fx/conversions', ['quote_id' => $quote, 'transaction_pin' => '1234'], ['Idempotency-Key' => 'convert-expired'])
            ->assertStatus(422)->assertJsonPath('error_code', 'FX_QUOTE_EXPIRED');

        // Feature switch and KYC.
        config(['bridge.fx_enabled' => false]);
        $this->postJson('/api/bridge/fx/quotes', ['from' => 'usd', 'to' => 'ngn', 'amount' => '5'])->assertStatus(503);
        config(['bridge.fx_enabled' => true]);
        $this->customer->update(['status' => 'pending']);
        $this->postJson('/api/bridge/fx/quotes', ['from' => 'usd', 'to' => 'ngn', 'amount' => '5'])->assertStatus(403)->assertJsonPath('error_code', 'BRIDGE_KYC_REQUIRED');
        $this->assertSame(0, FxConversion::count());
    }

    public function test_admin_rate_changes_are_audited_and_large_moves_need_confirmation(): void
    {
        $this->postJson('/admin/bridge/fx-rates', [])->assertUnauthorized();
        $this->actingAs($this->user, 'admin');
        $body = ['from' => 'usd', 'to' => 'ngn', 'rate' => '1800', 'active' => '1', 'min_amount' => '1'];
        $this->post('/admin/bridge/fx-rates', $body)->assertRedirect()->assertSessionHasErrors('rate')->assertSessionHas('confirm_pair', 'usd_ngn');
        $this->assertSame('1550.0000000000', app(FxService::class)->rate('usd', 'ngn')->rate);
        $this->post('/admin/bridge/fx-rates', $body + ['confirm_large_change' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('1800.0000000000', app(FxService::class)->rate('usd', 'ngn')->rate);
        $this->post('/admin/bridge/fx-rates', ['from' => 'usd', 'to' => 'ngn', 'rate' => '1810', 'active' => '1', 'min_amount' => '1'])->assertSessionHasNoErrors();
        $change = FxRateChange::latest('id')->first();
        $this->assertSame('1800.0000000000', $change->old_rate);
        $this->assertSame('1810.0000000000', $change->new_rate);
        $this->assertSame($this->user->id, $change->changed_by);
        $this->post('/admin/bridge/fx-rates', ['from' => 'usd', 'to' => 'usd', 'rate' => '1', 'active' => '1', 'min_amount' => '0'])->assertSessionHasErrors('to');
    }

    private function payoutQuote(string $currency, string $amount, string $total, string $sourceTotal, string $beneficiary = 'bank_test'): BridgeQuote
    {
        $account = BridgeAccount::firstOrCreate(['bridge_customer_id' => $this->customer->id, 'kind' => 'beneficiary', 'resource_key' => $beneficiary],
            ['provider_id' => $beneficiary, 'currency' => $currency, 'data' => ['id' => $beneficiary, 'customer_id' => 'customer_test', 'active' => true, 'currency' => $currency]]);
        return BridgeQuote::create(['id' => (string) \Illuminate\Support\Str::uuid(), 'bridge_customer_id' => $this->customer->id,
            'wallet_id' => $this->wallet->id, 'beneficiary_id' => $account->id, 'amount' => $amount, 'currency' => $currency,
            'fee' => bcsub($total, $amount, 2), 'total_debit' => $total, 'source_amount' => $sourceTotal, 'source_fee' => '0.00', 'source_total' => $sourceTotal,
            'data' => ['request' => ['on_behalf_of' => 'customer_test', 'amount' => $sourceTotal, 'developer_fee' => '0.00',
                'source' => ['payment_rail' => 'bridge_wallet', 'currency' => 'usdc', 'bridge_wallet_id' => 'wallet_test'],
                'destination' => ['payment_rail' => 'ach', 'currency' => $currency, 'external_account_id' => $beneficiary]]],
            'expires_at' => now()->addMinutes(5)]);
    }

    public function test_payout_holds_ledger_then_settles_or_releases(): void
    {
        LedgerSchema::fund($this->user->id, 'usd', '150.00');
        $operations = app(BridgeOperations::class);

        // Insufficient ledger balance blocks acceptance even though the provider wallet holds 500 USDC.
        $this->postJson('/api/bridge/payouts', ['quote_id' => $this->payoutQuote('usd', '200.00', '200.00', '200.00')->id, 'transaction_pin' => '1234'], ['Idempotency-Key' => 'payout-too-big'])
            ->assertStatus(422)->assertJsonPath('error_code', 'LEDGER_INSUFFICIENT_FUNDS');
        $this->assertSame(0, BridgePayout::count());
        $this->assertSame(0, BridgeOperation::count());

        $operations->enqueue($this->customer, 'payout', 'payout-processed', ['quote_id' => $this->payoutQuote('usd', '100.00', '101.00', '101.00')->id]);
        $payout = BridgePayout::firstOrFail();
        $this->assertSame('held', $payout->ledger_state);
        $this->assertSame('49.00', $this->balance('usd'));
        $request = BridgeQuote::findOrFail($payout->quote_id)->data['request'];
        app(BridgeService::class)->applyPayout($payout, $request + ['id' => 'transfer_1', 'state' => 'payment_processed', 'updated_at' => now()->toIso8601String()], $this->customer);
        $this->assertSame('debited', $payout->fresh()->ledger_state);
        $row = CurrencyBalance::where('user_id', $this->user->id)->where('currency', 'usd')->first();
        $this->assertSame('49.00', $row->balance);
        $this->assertSame('0.00', $row->locked_balance);
        // A later return does not credit the ledger automatically.
        app(BridgeService::class)->applyPayout($payout->fresh(), $request + ['id' => 'transfer_1', 'state' => 'refunded', 'updated_at' => now()->addMinute()->toIso8601String()], $this->customer);
        $this->assertSame('49.00', $this->balance('usd'));

        $operation = $operations->enqueue($this->customer, 'payout', 'payout-failed', ['quote_id' => $this->payoutQuote('usd', '40.00', '40.00', '40.00')->id]);
        $this->assertSame('9.00', $this->balance('usd'));
        Http::fake(fn () => Http::response(['code' => 'invalid'], 400));
        $operations->process($operation->id);
        $failed = BridgePayout::findOrFail($operation->id);
        $this->assertSame('failed', $failed->status);
        $this->assertSame('released', $failed->ledger_state);
        $this->assertSame('49.00', $this->balance('usd'));
    }

    public function test_eur_payout_quote_debits_eur_and_sends_usd_source_from_prefunded_treasury(): void
    {
        config(['bridge.payout_funding' => 'prefunded', 'bridge.prefunded_account_id' => 'prefunded_test',
            'bridge.routes.eur.rails.sepa.fixed_fee' => '1.00']);
        BridgeAccount::create(['bridge_customer_id' => $this->customer->id, 'kind' => 'beneficiary', 'resource_key' => 'iban_test', 'provider_id' => 'iban_test', 'currency' => 'eur',
            'data' => ['id' => 'iban_test', 'customer_id' => 'customer_test', 'active' => true, 'currency' => 'eur']]);
        $beneficiary = BridgeAccount::where('provider_id', 'iban_test')->firstOrFail();
        $sent = [];
        Http::fake(function ($request) use (&$sent) {
            $url = $request->url();
            if (str_contains($url, '/exchange_rates')) {
                return Http::response(['midmarket_rate' => '0.92', 'buy_rate' => '0.93', 'sell_rate' => '0.91']);
            }
            if (str_ends_with($url, '/customers/customer_test')) {
                return Http::response($this->customerData());
            }
            if (str_ends_with($url, '/wallets/wallet_test')) {
                return Http::response(['id' => 'wallet_test', 'chain' => 'solana', 'balances' => []]);
            }
            if (str_ends_with($url, '/external_accounts/iban_test')) {
                return Http::response(['id' => 'iban_test', 'customer_id' => 'customer_test', 'active' => true, 'currency' => 'eur']);
            }
            $sent[] = $request->data();
            return Http::response(['valid' => true]);
        });
        $body = ['wallet_id' => $this->wallet->id, 'beneficiary_id' => $beneficiary->id, 'currency' => 'eur', 'amount' => '91.00'];

        // No EUR balance: the quote fails on the ledger.
        $operation = app(BridgeOperations::class)->enqueue($this->customer, 'quote', 'eur-quote-empty', $body);
        app(BridgeOperations::class)->process($operation->id);
        $this->assertSame('BRIDGE_INSUFFICIENT_FUNDS', $operation->fresh()->error_code);

        LedgerSchema::fund($this->user->id, 'eur', '92.00');
        $operation = app(BridgeOperations::class)->enqueue($this->customer, 'quote', 'eur-quote-ok', $body);
        app(BridgeOperations::class)->process($operation->id);
        $this->assertSame('succeeded', $operation->fresh()->status);
        $quote = BridgeQuote::findOrFail($operation->id);
        $this->assertSame('92.00', $quote->total_debit);      // EUR: 91 + 1 fee
        $this->assertSame('100.00', $quote->source_amount);   // 91 / 0.91 (least favourable rate)
        $this->assertSame('1.10', $quote->source_fee);        // 1 / 0.91 rounded up
        $this->assertSame(['payment_rail' => 'prefunded', 'currency' => 'usd', 'prefunded_account_id' => 'prefunded_test'], end($sent)['source']);
        $this->assertSame('100.00', end($sent)['amount']);
        $this->assertTrue(end($sent)['dry_run']);
    }

    public function test_usd_payout_quote_is_sent_from_treasury_wallet_without_checking_customer_wallet(): void
    {
        config(['bridge.payout_funding' => 'treasury_wallet', 'bridge.treasury_wallet_id' => 'treasury_wallet_test', 'bridge.treasury_wallet_asset' => 'usdt']);
        $beneficiary = BridgeAccount::create(['bridge_customer_id' => $this->customer->id, 'kind' => 'beneficiary', 'resource_key' => 'ach_test', 'provider_id' => 'ach_test', 'currency' => 'usd',
            'data' => ['id' => 'ach_test', 'customer_id' => 'customer_test', 'active' => true, 'currency' => 'usd']]);
        $sent = [];
        Http::fake(function ($request) use (&$sent) {
            $url = $request->url();
            if (str_ends_with($url, '/customers/customer_test')) {
                return Http::response($this->customerData());
            }
            if (str_ends_with($url, '/wallets/wallet_test')) {
                // The customer's own wallet is empty; it is not the payout source.
                return Http::response(['id' => 'wallet_test', 'chain' => 'solana', 'balances' => []]);
            }
            if (str_ends_with($url, '/external_accounts/ach_test')) {
                return Http::response(['id' => 'ach_test', 'customer_id' => 'customer_test', 'active' => true, 'currency' => 'usd']);
            }
            $sent[] = $request->data();
            return Http::response(['valid' => true]);
        });
        LedgerSchema::fund($this->user->id, 'usd', '100.00');
        $operation = app(BridgeOperations::class)->enqueue($this->customer, 'quote', 'treasury-quote',
            ['wallet_id' => $this->wallet->id, 'beneficiary_id' => $beneficiary->id, 'currency' => 'usd', 'payment_rail' => 'ach', 'amount' => '50.00']);
        app(BridgeOperations::class)->process($operation->id);
        $this->assertSame('succeeded', $operation->fresh()->status, (string) $operation->fresh()->error_code);
        $this->assertSame(['payment_rail' => 'bridge_wallet', 'currency' => 'usdt', 'bridge_wallet_id' => 'treasury_wallet_test'], end($sent)['source']);
        $this->assertSame('bridge_wallet', BridgeQuote::findOrFail($operation->id)->data['funding']);

        config(['bridge.treasury_wallet_id' => null]);
        $operation = app(BridgeOperations::class)->enqueue($this->customer, 'quote', 'treasury-quote-unset',
            ['wallet_id' => $this->wallet->id, 'beneficiary_id' => $beneficiary->id, 'currency' => 'usd', 'payment_rail' => 'ach', 'amount' => '50.00']);
        app(BridgeOperations::class)->process($operation->id);
        $this->assertSame('BRIDGE_TREASURY_NOT_CONFIGURED', $operation->fresh()->error_code);
    }

    public function test_treasury_webhooks_record_balance_and_underfunded_payouts_are_refused(): void
    {
        config(['bridge.payout_funding' => 'treasury_wallet', 'bridge.treasury_wallet_id' => 'treasury_wallet_test', 'bridge.treasury_wallet_asset' => 'usdc']);
        $treasury = app(\App\Services\Bridge\BridgeTreasury::class);
        $processor = app(BridgeWebhookProcessor::class);
        $event = fn (string $id, string $balance, string $at, string $currency = 'usdc') => BridgeWebhookEvent::create(['environment' => 'sandbox', 'event_id' => $id,
            'category' => 'bridge_wallet.activity', 'payload' => ['event_created_at' => $at, 'event_object' => ['id' => 'act_'.$id, 'type' => 'direct_deposit',
                'amount' => '1', 'currency' => $currency, 'bridge_wallet_id' => 'treasury_wallet_test', 'available_balance' => $balance,
                'source' => ['from_address' => '0xabc', 'payment_rail' => 'base']]]]);

        // Treasury activity is recorded (no unmatched retries, no user is credited).
        foreach ([$event('t1', '80.0', '2026-11-26T10:00:00Z'), $event('t2', '30.0', '2026-11-26T09:00:00Z'), $event('t3', '999.0', '2026-11-26T11:00:00Z', 'usdt')] as $webhook) {
            $processor->process($webhook->fresh());
            $this->assertSame('processed', $webhook->fresh()->status);
        }
        // The older event and the other asset did not overwrite the newest USDC balance.
        $this->assertSame('80.00', $treasury->snapshot()['balance']);
        $this->assertSame(0, BridgeDeposit::count());
        $this->assertSame('0.00', $this->balance('usd'));

        $beneficiary = BridgeAccount::create(['bridge_customer_id' => $this->customer->id, 'kind' => 'beneficiary', 'resource_key' => 'ach_test', 'provider_id' => 'ach_test', 'currency' => 'usd',
            'data' => ['id' => 'ach_test', 'customer_id' => 'customer_test', 'active' => true, 'currency' => 'usd']]);
        Http::fake(function ($request) {
            $url = $request->url();
            if (str_ends_with($url, '/customers/customer_test')) {
                return Http::response($this->customerData());
            }
            if (str_ends_with($url, '/wallets/wallet_test')) {
                return Http::response(['id' => 'wallet_test', 'chain' => 'solana', 'balances' => []]);
            }
            if (str_ends_with($url, '/external_accounts/ach_test')) {
                return Http::response(['id' => 'ach_test', 'customer_id' => 'customer_test', 'active' => true, 'currency' => 'usd']);
            }
            return Http::response(['valid' => true]);
        });
        LedgerSchema::fund($this->user->id, 'usd', '500.00');
        $quote = fn (string $key, string $amount) => tap(app(BridgeOperations::class)->enqueue($this->customer, 'quote', $key,
            ['wallet_id' => $this->wallet->id, 'beneficiary_id' => $beneficiary->id, 'currency' => 'usd', 'payment_rail' => 'ach', 'amount' => $amount]),
            fn ($operation) => app(BridgeOperations::class)->process($operation->id));

        // More than the pool holds: refused before any ledger hold.
        $this->assertSame('BRIDGE_TREASURY_INSUFFICIENT', $quote('treasury-big', '100.00')->fresh()->error_code);
        // Within the pool: accepted.
        $ok = $quote('treasury-ok', '50.00')->fresh();
        $this->assertSame('succeeded', $ok->status, (string) $ok->error_code);

        // An accepted payout not yet sent to Bridge counts against the pool for the next quote.
        BridgePayout::create(['id' => (string) \Illuminate\Support\Str::uuid(), 'bridge_customer_id' => $this->customer->id, 'wallet_id' => $this->wallet->id,
            'quote_id' => $ok->id, 'operation_id' => $ok->id, 'amount' => '50.00', 'currency' => 'usd', 'total_debit' => '50.00', 'source_total' => '50.00',
            'status' => 'queued', 'reserved' => true]);
        $this->assertSame('BRIDGE_TREASURY_INSUFFICIENT', $quote('treasury-second', '40.00')->fresh()->error_code);

        // Another treasury wallet configured: the old snapshot no longer applies.
        config(['bridge.treasury_wallet_id' => 'other_treasury']);
        $this->assertNull($treasury->snapshot());
    }

    public function test_pay_ins_settle_into_the_treasury_prefunded_wallet_by_wallet_id(): void
    {
        $prefunded = ['payment_rail' => 'base', 'currency' => 'usdc', 'bridge_wallet_id' => 'prefunded_wallet_test'];
        // Selected but incomplete: refused instead of silently settling into the customer's wallet.
        config(['bridge.payin_destination' => 'treasury_wallet', 'bridge.treasury_wallet_id' => 'prefunded_wallet_test']);
        // One fake for the whole test (repeated Http::fake calls stack, and the first stub keeps answering).
        $handler = fn ($request) => $request->method() === 'GET' ? Http::response($this->customerData()) : Http::response(['id' => 'va_x', 'customer_id' => 'customer_test']);
        Http::fake(function ($request) use (&$handler) {
            return $handler($request);
        });
        $operation = app(BridgeOperations::class)->enqueue($this->customer, 'virtual_account', 'prefunded-va-unset', ['wallet_id' => $this->wallet->id, 'currency' => 'usd']);
        app(BridgeOperations::class)->process($operation->id);
        $this->assertSame('BRIDGE_TREASURY_NOT_CONFIGURED', $operation->fresh()->error_code);

        // New virtual accounts: destination is the prefunded wallet ID on the treasury chain/asset, never an address.
        config(['bridge.treasury_chain' => 'base', 'bridge.treasury_asset' => 'usdc', 'bridge.treasury_address' => 'TJbra6QyHkvaipgdtJyKY5KowDVZnd91ct']);
        $handler = function ($request) use ($prefunded) {
            if ($request->method() === 'GET') {
                return Http::response($this->customerData());
            }
            $this->assertSame($prefunded, $request['destination']);
            return Http::response(['id' => 'va_eur', 'customer_id' => 'customer_test', 'status' => 'activated', 'destination' => $prefunded]);
        };
        $operation = app(BridgeOperations::class)->enqueue($this->customer, 'virtual_account', 'prefunded-va', ['wallet_id' => $this->wallet->id, 'currency' => 'eur']);
        app(BridgeOperations::class)->process($operation->id);
        $this->assertSame('succeeded', $operation->fresh()->status, (string) $operation->fresh()->error_code);

        // Existing accounts (customer wallet or old treasury address) are moved to the wallet ID.
        $this->app[\Illuminate\Contracts\Console\Kernel::class]->registerCommand($this->app->make(\App\Console\Commands\RepointBridgeVirtualAccounts::class));
        $viaAddress = BridgeAccount::create(['bridge_customer_id' => $this->customer->id, 'kind' => 'virtual_account', 'resource_key' => 'usd', 'provider_id' => 'va_usd', 'currency' => 'usd',
            'data' => ['id' => 'va_usd', 'destination' => ['payment_rail' => 'base', 'currency' => 'usdc', 'address' => '0xabc']]]);
        $puts = [];
        $handler = function ($request) use (&$puts) {
            $puts[] = $request->data();
            return Http::response(['id' => 'va_usd', 'status' => 'activated', 'destination' => $request['destination']]);
        };
        $this->artisan('bridge:repoint-virtual-accounts', ['--apply' => true])->expectsOutputToContain('1 updated, 1 already on the treasury, 0 failed')->assertSuccessful();
        $this->assertSame([['destination' => $prefunded]], $puts);
        $this->assertSame($prefunded, $viaAddress->fresh()->data['destination']);

        // Bridge not confirming the wallet ID is treated as a failure, not a success.
        $viaAddress->fresh()->update(['data' => ['id' => 'va_usd', 'destination' => ['payment_rail' => 'base', 'currency' => 'usdc', 'address' => '0xabc']]]);
        $handler = fn ($request) => Http::response(['id' => 'va_usd', 'destination' => ['payment_rail' => 'base', 'currency' => 'usdc', 'address' => '0xabc']]);
        $this->artisan('bridge:repoint-virtual-accounts', ['--apply' => true])->expectsOutputToContain('0 updated, 1 already on the treasury, 1 failed')->assertFailed();

        // Explicitly back to customer wallets: no treasury destination.
        config(['bridge.payin_destination' => 'customer_wallet']);
        $this->assertNull(app(BridgeService::class)->treasuryDestination());
    }

    public function test_existing_virtual_accounts_are_repointed_to_the_treasury_only_with_apply(): void
    {
        $this->app[\Illuminate\Contracts\Console\Kernel::class]->registerCommand($this->app->make(\App\Console\Commands\RepointBridgeVirtualAccounts::class));
        $old = BridgeAccount::create(['bridge_customer_id' => $this->customer->id, 'kind' => 'virtual_account', 'resource_key' => 'usd', 'provider_id' => 'va_old', 'currency' => 'usd',
            'data' => ['id' => 'va_old', 'destination' => ['payment_rail' => 'solana', 'currency' => 'usdc', 'bridge_wallet_id' => 'wallet_test']]]);
        $treasury = ['payment_rail' => 'tron', 'currency' => 'usdt', 'address' => 'TJbra6QyHkvaipgdtJyKY5KowDVZnd91ct'];
        BridgeAccount::create(['bridge_customer_id' => $this->customer->id, 'kind' => 'virtual_account', 'resource_key' => 'eur', 'provider_id' => 'va_new', 'currency' => 'eur',
            'data' => ['id' => 'va_new', 'destination' => $treasury]]);
        $puts = [];
        Http::fake(function ($request) use (&$puts) {
            $this->assertSame('PUT', $request->method());
            $puts[] = [$request->url(), $request->data()];
            return Http::response(['id' => 'va_old', 'status' => 'activated', 'destination' => $request['destination']]);
        });

        // No treasury configured: refuses.
        $this->artisan('bridge:repoint-virtual-accounts')->assertFailed();
        config(['bridge.treasury_address' => $treasury['address'], 'bridge.treasury_chain' => 'tron', 'bridge.treasury_asset' => 'usdt']);

        // Dry run changes nothing.
        $this->artisan('bridge:repoint-virtual-accounts')->expectsOutputToContain('1 to update, 1 already on the treasury, 0 failed')->assertSuccessful();
        $this->assertSame([], $puts);

        $this->artisan('bridge:repoint-virtual-accounts', ['--apply' => true])->expectsOutputToContain('1 updated, 1 already on the treasury')->assertSuccessful();
        $this->assertCount(1, $puts);
        $this->assertStringEndsWith('/customers/customer_test/virtual_accounts/va_old', $puts[0][0]);
        $this->assertSame(['destination' => $treasury], $puts[0][1]);
        $this->assertSame($treasury, $old->fresh()->data['destination']);

        // Running again is a no-op.
        $this->artisan('bridge:repoint-virtual-accounts', ['--apply' => true])->expectsOutputToContain('0 updated, 2 already on the treasury')->assertSuccessful();
        $this->assertCount(1, $puts);
    }

    public function test_virtual_account_pay_in_credits_ledger_once_and_treasury_destination_is_used(): void
    {
        $account = BridgeAccount::create(['bridge_customer_id' => $this->customer->id, 'kind' => 'virtual_account', 'resource_key' => 'eur',
            'provider_id' => 'va_eur', 'currency' => 'eur', 'data' => ['id' => 'va_eur']]);
        $event = fn (string $id, string $type) => BridgeWebhookEvent::create(['environment' => 'sandbox', 'event_id' => $id, 'category' => 'virtual_account.activity',
            'payload' => ['event_object' => ['id' => 'activity_1', 'type' => $type, 'virtual_account_id' => 'va_eur', 'currency' => 'eur',
                'amount' => '250.00', 'developer_fee_amount' => '1.50', 'exchange_fee_amount' => '0.50']]]);
        $processor = app(BridgeWebhookProcessor::class);
        foreach ([$event('evt_1', 'funds_received'), $event('evt_2', 'payment_processed'), $event('evt_3', 'payment_processed')] as $webhook) {
            $processor->process($webhook->fresh());
            $this->assertSame('processed', $webhook->fresh()->status);
        }
        $this->assertSame('248.00', $this->balance('eur'));
        $this->assertSame(1, BridgeDeposit::count());
        $this->assertNotNull(BridgeDeposit::first()->credited_at);

        // The treasury chain, not the customer's wallet chain, is the destination rail.
        config(['bridge.treasury_address' => 'TJbra6QyHkvaipgdtJyKY5KowDVZnd91ct', 'bridge.treasury_chain' => 'tron', 'bridge.treasury_asset' => 'usdt']);
        Http::fake(function ($request) {
            if ($request->method() === 'GET') {
                return Http::response($this->customerData());
            }
            $this->assertSame(['payment_rail' => 'tron', 'currency' => 'usdt', 'address' => 'TJbra6QyHkvaipgdtJyKY5KowDVZnd91ct'], $request['destination']);
            return Http::response(['id' => 'va_usd', 'customer_id' => 'customer_test', 'status' => 'activated']);
        });
        $operation = app(BridgeOperations::class)->enqueue($this->customer, 'virtual_account', 'treasury-va', ['wallet_id' => $this->wallet->id, 'currency' => 'usd']);
        app(BridgeOperations::class)->process($operation->id);
        $this->assertSame('succeeded', $operation->fresh()->status);
    }

    public function test_crypto_sent_to_the_wallet_credits_usd_once_and_can_be_replayed(): void
    {
        Http::fake(fn () => Http::response(['id' => 'wallet_test', 'chain' => 'solana', 'balances' => []]));
        $activity = fn (string $id, string $type, string $currency = 'usdc', ?string $from = '0x6cfa281f6a5b488a89d0caedad0956d9dfa95039') => [
            'id' => $id, 'type' => $type, 'amount' => '20.0', 'currency' => $currency, 'bridge_wallet_id' => 'wallet_test',
            'source' => array_filter(['currency' => $currency, 'from_address' => $from, 'payment_rail' => 'base']),
            'destination' => ['tx_hash' => '0x2340', 'currency' => $currency, 'payment_rail' => 'base'], 'available_balance' => '20.0'];
        $event = fn (string $eventId, array $object) => BridgeWebhookEvent::create(['environment' => 'sandbox', 'event_id' => $eventId,
            'category' => 'bridge_wallet.activity', 'payload' => ['event_category' => 'bridge_wallet.activity', 'event_object' => $object]]);
        $processor = app(BridgeWebhookProcessor::class);

        // Created, then redelivered/updated for the same activity: credited once.
        foreach ([$event('wh_1', $activity('act_1', 'direct_deposit')), $event('wh_2', $activity('act_1', 'direct_deposit'))] as $webhook) {
            $processor->process($webhook->fresh());
            $this->assertSame('processed', $webhook->fresh()->status);
        }
        $this->assertSame('20.00', $this->balance('usd'));
        $deposit = BridgeDeposit::sole();
        $this->assertSame(['wallet', 'usd', 'usdc', $this->wallet->id], [$deposit->source, $deposit->currency, $deposit->asset, $deposit->virtual_account_id]);
        $this->assertStringContainsString('USDC on Base', LedgerEntry::where('reference_type', 'bridge_deposit')->sole()->description);
        // It appears in the app's transaction history (transaction_logs) once, with the on-chain details.
        $log = \App\Models\TransactionLog::where('user_id', $this->user->id)->where('service_type', 'bridge_deposit')->sole();
        $this->assertSame(['USD', 'credit', 'success', '0x2340', 'base', '20.00'], [$log->currency, $log->type, $log->status, $log->tx_hash, $log->network, number_format((float) $log->amount, 2, '.', '')]);

        // Other wallet activity (payouts, fiat settling in, no sender address) only syncs.
        foreach ([$event('wh_3', $activity('act_2', 'transfer')), $event('wh_4', $activity('act_3', 'direct_deposit', 'usdc', null))] as $webhook) {
            $processor->process($webhook->fresh());
            $this->assertSame('processed', $webhook->fresh()->status);
        }
        $this->assertSame('20.00', $this->balance('usd'));

        // An asset with no ledger currency is kept for retry/review instead of being dropped.
        $unsupported = $event('wh_5', $activity('act_4', 'direct_deposit', 'sol'));
        $processor->process($unsupported->fresh());
        $this->assertSame(['pending', 'BRIDGE_DEPOSIT_ASSET_UNSUPPORTED'], [$unsupported->fresh()->status, $unsupported->fresh()->error_code]);

        // An event processed before this handler existed is credited by replaying it, and only once.
        $old = $event('wh_old', $activity('act_old', 'direct_deposit'));
        $old->update(['status' => 'processed']);
        $this->app[\Illuminate\Contracts\Console\Kernel::class]->registerCommand($this->app->make(\App\Console\Commands\ReprocessBridgeWebhook::class));
        $this->artisan('bridge:reprocess-webhook', ['event_id' => ['wh_old']])->expectsOutputToContain('wh_old: processed')->assertSuccessful();
        $this->artisan('bridge:reprocess-webhook', ['event_id' => ['wh_old']])->assertSuccessful();
        $this->assertSame('40.00', $this->balance('usd'));
        $this->artisan('bridge:reprocess-webhook', ['event_id' => ['wh_missing']])->assertFailed();
        // Same tx hash on a second deposit: credited and logged, without breaking the unique tx_hash column.
        $this->assertSame(2, \App\Models\TransactionLog::where('service_type', 'bridge_deposit')->count());
        $this->assertSame(1, \App\Models\TransactionLog::where('tx_hash', '0x2340')->count());
    }

    public function test_backfill_adds_missing_history_rows_for_currency_movements_once(): void
    {
        LedgerSchema::fund($this->user->id, 'ngn', '200000.00');
        $this->convert('ngn', 'usd', '16000', 'convert-backfill')->assertCreated();
        $ngnLogs = \App\Models\TransactionLog::where('currency', 'NGN')->count();
        // Simulate movements recorded before USD/EUR/GBP were mirrored into transaction_logs.
        \App\Models\TransactionLog::where('currency', '!=', 'NGN')->delete();
        $migration = require __DIR__.'/../../database/migrations/2026_11_24_000002_backfill_currency_ledger_transaction_logs.php';
        $migration->up();
        $migration->up();
        $usd = \App\Models\TransactionLog::where('currency', 'USD')->sole();
        $this->assertSame(['credit', '10.00'], [$usd->type, number_format((float) $usd->amount, 2, '.', '')]);
        $this->assertSame($ngnLogs, \App\Models\TransactionLog::where('currency', 'NGN')->count());
    }

    /** The page submits every row; rows mirror what the form renders. */
    private function bulkRows(array $overrides = []): array
    {
        $rows = [];
        foreach (FxService::pairs() as [$from, $to]) {
            $rate = \App\Models\Ledger\FxRate::where('from_currency', $from)->where('to_currency', $to)->first();
            $rows[$from.'_'.$to] = ['rate' => $rate ? rtrim(rtrim((string) $rate->rate, '0'), '.') : '', 'active' => $rate && $rate->active ? '1' : '0',
                'min_amount' => $rate ? (string) $rate->min_amount : '0', 'max_amount' => $rate?->max_amount ? (string) $rate->max_amount : '',
                'expires_at' => $rate?->expires_at?->format('Y-m-d\TH:i') ?? ''];
        }
        return array_replace_recursive($rows, $overrides);
    }

    public function test_admin_bulk_save_is_all_or_nothing_and_skips_unchanged_rows(): void
    {
        $this->postJson('/admin/bridge/fx-rates/bulk', ['rates' => $this->bulkRows()])->assertUnauthorized();
        $this->actingAs($this->user, 'admin');
        $history = FxRateChange::count();

        // Nothing changed: nothing recorded.
        $this->post('/admin/bridge/fx-rates/bulk', ['rates' => $this->bulkRows()])->assertSessionHasNoErrors()->assertSessionHas('success', 'No changes to save.');
        $this->assertSame($history, FxRateChange::count());

        // One small change, one new pair, one large change: nothing is saved until the large one is confirmed.
        $rows = $this->bulkRows(['usd_ngn' => ['rate' => '1560'], 'gbp_ngn' => ['rate' => '2000', 'active' => '1', 'min_amount' => '5'], 'usd_eur' => ['rate' => '0.5']]);
        $this->post('/admin/bridge/fx-rates/bulk', ['rates' => $rows])->assertSessionHasErrors('rates')->assertSessionHas('confirm_pairs', ['usd_eur']);
        $this->assertSame($history, FxRateChange::count());
        $this->assertSame('1550.0000000000', app(FxService::class)->rate('usd', 'ngn')->rate);

        $rows['usd_eur']['confirm_large_change'] = '1';
        $this->post('/admin/bridge/fx-rates/bulk', ['rates' => $rows])->assertSessionHasNoErrors()
            ->assertSessionHas('success', '3 rate(s) saved: USD → NGN, USD → EUR, GBP → NGN.');
        $this->assertSame($history + 3, FxRateChange::count());
        $this->assertSame('1560.0000000000', app(FxService::class)->rate('usd', 'ngn')->rate);
        $this->assertSame('0.5000000000', app(FxService::class)->rate('usd', 'eur')->rate);
        $this->assertSame('5.00', app(FxService::class)->rate('gbp', 'ngn')->min_amount);
        $this->assertSame($this->user->id, FxRateChange::latest('id')->first()->changed_by);
    }

    public function test_admin_bulk_save_validates_rows(): void
    {
        $this->actingAs($this->user, 'admin');
        $history = FxRateChange::count();
        // A pair that was set cannot be blanked; max below min is rejected; nothing is saved.
        $this->post('/admin/bridge/fx-rates/bulk', ['rates' => $this->bulkRows(['usd_ngn' => ['rate' => ''], 'ngn_usd' => ['min_amount' => '10', 'max_amount' => '5'], 'eur_gbp' => ['rate' => '0.86']])])
            ->assertSessionHasErrors(['rates.usd_ngn.rate', 'rates.ngn_usd.max_amount']);
        $this->post('/admin/bridge/fx-rates/bulk', ['rates' => ['usd_xyz' => ['rate' => '1']]])->assertSessionHasErrors('rates');
        $this->assertSame($history, FxRateChange::count());

        // An already-expired pair resubmitted unchanged does not block saving the other rows.
        \App\Models\Ledger\FxRate::where('from_currency', 'eur')->where('to_currency', 'gbp')->update(['expires_at' => now()->subHour()]);
        $this->post('/admin/bridge/fx-rates/bulk', ['rates' => $this->bulkRows(['usd_ngn' => ['rate' => '1555']])])->assertSessionHasNoErrors();
        $this->assertSame($history + 1, FxRateChange::count());
        // Setting a new past expiry is rejected.
        $this->post('/admin/bridge/fx-rates/bulk', ['rates' => $this->bulkRows(['usd_ngn' => ['expires_at' => now()->subDay()->format('Y-m-d\TH:i')]])])
            ->assertSessionHasErrors('rates.usd_ngn.expires_at');
    }

    public function test_ledger_rejects_conflicting_reference_reuse(): void
    {
        $ledger = app(LedgerService::class);
        $ledger->credit($this->user->id, 'usd', '10', 'test', 'ref-1');
        $ledger->credit($this->user->id, 'usd', '10', 'test', 'ref-1');
        $this->assertSame('10.00', $this->balance('usd'));
        $this->expectException(BridgeException::class);
        $ledger->credit($this->user->id, 'usd', '11', 'test', 'ref-1');
    }
}
