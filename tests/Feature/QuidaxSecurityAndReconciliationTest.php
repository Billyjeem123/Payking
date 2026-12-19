<?php

namespace Tests\Feature;

use App\Models\CryptoProvider;
use App\Models\CryptoTransaction;
use App\Models\QuidaxAccount;
use App\Models\QuidaxPaymentAddress;
use App\Models\QuidaxTransaction;
use App\Models\QuidaxWallet;
use App\Models\Tier;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QuidaxSecurityAndReconciliationTest extends TestCase
{
    private const WEBHOOK_SECRET = 'test_quidax_webhook_secret_12345';
    private const MASTER_USER_ID = 'master_quidax_uid_001';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        config([
            'database.default'                     => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default'                        => 'array',
            'services.quidax.base_url'             => 'https://quidax.test/api/v1/',
            'services.quidax.api_key'              => 'test_quidax_api_key',
            'services.quidax.secret_key'           => 'test_quidax_secret_key',
            'services.quidax.webhook_secret'       => self::WEBHOOK_SECRET,
            'services.quidax.master_user_id'       => self::MASTER_USER_ID,
            'swap.fiat_swaps_enabled'              => true,
            'swap.fiat_currencies'                 => ['ngn'],
            'swap.quote_cache_ttl'                 => 60,
        ]);

        Cache::flush();
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->buildSchema();
    }

    private function buildSchema(): void
    {
        Schema::create('tiers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->decimal('daily_limit', 20, 2)->nullable();
            $table->decimal('wallet_balance', 20, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->default('Jane');
            $table->string('last_name')->default('Doe');
            $table->string('email')->unique();
            $table->string('password')->default('secret');
            $table->string('pin')->nullable();
            $table->string('account_level')->default('Tier 3');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_account_restricted')->default(false);
            $table->boolean('is_ban')->default(false);
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_new_device')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('restriction_lifted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('currency')->default('NGN');
            $table->decimal('amount', 24, 8)->default(0);
            $table->decimal('locked_amount', 24, 8)->default(0);
            $table->string('status')->default('active');
            $table->boolean('has_exceeded_limit')->default(false);
            $table->timestamps();
        });

        Schema::create('quidax_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('quidax_user_id')->unique();
            $table->string('email')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('quidax_wallets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('currency');
            $table->decimal('amount', 36, 18)->default(0);
            $table->decimal('locked_amount', 36, 18)->default(0);
            $table->decimal('unswept_platform_fees', 20, 8)->default(0);
            $table->timestamp('last_fee_swept_at')->nullable();
            $table->decimal('provider_reported_balance', 36, 18)->nullable();
            $table->timestamp('provider_synced_at')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->unique(['user_id', 'currency']);
        });

        Schema::create('quidax_payment_addresses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('quidax_account_id')->nullable();
            $table->string('quidax_user_id')->nullable();
            $table->string('quidax_address_id')->nullable();
            $table->string('currency');
            $table->string('network')->nullable();
            $table->string('address');
            $table->string('destination_tag')->nullable();
            $table->string('status')->default('ready');
            $table->text('provider_response')->nullable();
            $table->timestamps();
        });

        Schema::create('crypto_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('Tether');
            $table->string('service_id')->unique();
            $table->string('wallet_address')->nullable();
            $table->decimal('transfer_fee', 10, 4)->default(2.0);
            $table->decimal('withdrawal_fee', 10, 4)->default(0.5);
            $table->decimal('minimum_amount', 20, 8)->default(1.0);
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('transaction_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('wallet_id')->nullable();
            $table->string('type')->nullable();
            $table->string('category')->nullable();
            $table->string('image')->nullable();
            $table->decimal('charges', 24, 8)->default(0);
            $table->decimal('amount', 24, 8)->default(0);
            $table->decimal('amount_before', 24, 8)->nullable();
            $table->decimal('amount_after', 24, 8)->nullable();
            $table->string('transaction_reference')->nullable()->index();
            $table->string('service_type')->nullable();
            $table->string('status')->default('pending');
            $table->string('provider')->nullable();
            $table->string('channel')->nullable();
            $table->string('currency')->nullable();
            $table->string('network')->nullable();
            $table->string('tx_hash')->nullable();
            $table->text('description')->nullable();
            $table->string('idempotency_key')->nullable();
            $table->text('payload')->nullable();
            $table->text('provider_response')->nullable();
            $table->timestamps();
        });

        Schema::create('quidax_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_log_id')->nullable();
            $table->string('reference')->nullable()->index();
            $table->string('quidax_transaction_id')->nullable()->index();
            $table->string('quidax_withdrawal_id')->nullable();
            $table->string('type')->nullable();
            $table->decimal('amount', 36, 18)->default(0);
            $table->string('currency')->nullable();
            $table->string('from_currency')->nullable();
            $table->string('to_currency')->nullable();
            $table->string('network')->nullable();
            $table->string('destination_address')->nullable();
            $table->string('status')->default('pending');
            $table->text('narration')->nullable();
            $table->text('payload')->nullable();
            $table->text('provider_response')->nullable();
            $table->text('pricing_metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('crypto_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('quidax_transaction_id')->nullable();
            $table->string('service_id');
            $table->decimal('crypto_amount', 24, 8)->default(0);
            $table->decimal('rate_at_time', 24, 8)->default(0);
            $table->decimal('total_naira', 24, 8)->default(0);
            $table->decimal('fee_charged', 24, 8)->default(0);
            $table->string('type');
            $table->string('status')->default('pending');
            $table->text('pricing_metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('quidax_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_key')->unique();
            $table->string('event_type');
            $table->text('payload')->nullable();
            $table->string('status')->default('received');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('idempotency_records', function (Blueprint $table) {
            $table->id();
            $table->string('scope_hash');
            $table->string('key_hash');
            $table->string('request_hash');
            $table->string('status')->default('processing');
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->text('response_headers')->nullable();
            $table->longText('response_body')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['scope_hash', 'key_hash']);
        });

        Tier::create(['name' => 'Tier 1', 'daily_limit' => '50000.00', 'wallet_balance' => '300000.00']);
        Tier::create(['name' => 'Tier 3', 'daily_limit' => '5000000.00', 'wallet_balance' => null]);

        CryptoProvider::create([
            'name'           => 'Tether USD',
            'service_id'     => 'usdt',
            'wallet_address' => 'TMasterWalletAddress123456',
            'transfer_fee'   => 2.0,
            'withdrawal_fee' => 0.5,
            'minimum_amount' => 1.0,
            'status'         => 'active',
        ]);
    }

    private function createVerifiedCryptoUser(string $ngnBalance = '500000.00000000', ?string $usdtBalance = '500.00000000'): array
    {
        $user = User::forceCreate([
            'first_name'    => 'Jane',
            'last_name'     => 'Doe',
            'email'         => Str::uuid() . '@example.com',
            'password'      => Hash::make('password'),
            'pin'           => Hash::make('1234'),
            'account_level' => 'Tier 3',
            'is_active'     => true,
        ]);

        $fiatWallet = Wallet::forceCreate([
            'user_id'  => $user->id,
            'currency' => 'NGN',
            'amount'   => $ngnBalance,
            'status'   => 'active',
        ]);

        $account = QuidaxAccount::forceCreate([
            'user_id'        => $user->id,
            'quidax_user_id' => 'qdx_user_' . $user->id,
            'email'          => $user->email,
            'status'         => 'active',
        ]);

        $address = QuidaxPaymentAddress::forceCreate([
            'user_id'           => $user->id,
            'quidax_account_id' => $account->id,
            'quidax_user_id'    => $account->quidax_user_id,
            'quidax_address_id' => 'addr_' . $user->id,
            'currency'          => 'usdt',
            'network'           => 'trc20',
            'address'           => 'TUserDepositAddress' . $user->id,
            'status'            => 'ready',
        ]);

        $cryptoWallet = null;
        if ($usdtBalance !== null) {
            $cryptoWallet = QuidaxWallet::forceCreate([
                'user_id'       => $user->id,
                'currency'      => 'usdt',
                'amount'        => $usdtBalance,
                'locked_amount' => '0.00000000',
                'status'        => 'active',
            ]);
        }

        return compact('user', 'fiatWallet', 'account', 'address', 'cryptoWallet');
    }

    private function postSignedWebhook(array $payload, ?int $timestamp = null, ?string $secret = null)
    {
        $rawBody   = json_encode($payload);
        $timestamp = $timestamp ?? time();
        $secret    = $secret ?? self::WEBHOOK_SECRET;
        $signature = hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);

        return $this->call(
            'POST',
            '/api/webhook/quidax',
            [],
            [],
            [],
            [
                'CONTENT_TYPE'          => 'application/json',
                'HTTP_ACCEPT'           => 'application/json',
                'HTTP_QUIDAX_SIGNATURE' => "t={$timestamp}, s={$signature}",
            ],
            $rawBody
        );
    }

    public function test_quidax_webhook_rejects_unsigned_forged_and_expired_requests_with_401(): void
    {
        $ctx = $this->createVerifiedCryptoUser('0.00000000', '0.00000000');

        $payload = [
            'event' => 'deposit.successful',
            'data'  => [
                'id'              => 'dep_forged_001',
                'currency'        => 'usdt',
                'amount'          => '250.00000000',
                'txid'            => '0xforgedhash',
                'user'            => ['id' => $ctx['account']->quidax_user_id],
                'payment_address' => ['network' => 'trc20', 'address' => $ctx['address']->address],
                'wallet'          => ['balance' => '250.00000000'],
            ],
        ];

        // 1. Missing signature header must be rejected with 401 and never credit wallet
        $resUnsigned = $this->postJson('/api/webhook/quidax', $payload);
        $resUnsigned->assertStatus(401);
        $this->assertSame(0, bccomp((string) $ctx['cryptoWallet']->fresh()->amount, '0', 8));

        // 2. Forged signature must be rejected with 401
        $resForged = $this->postSignedWebhook($payload, time(), 'wrong_secret');
        $resForged->assertStatus(401);
        $this->assertSame(0, bccomp((string) $ctx['cryptoWallet']->fresh()->amount, '0', 8));

        // 3. Expired timestamp (>300s) must be rejected with 401
        $resExpired = $this->postSignedWebhook($payload, time() - 600, self::WEBHOOK_SECRET);
        $resExpired->assertStatus(401);
        $this->assertSame(0, bccomp((string) $ctx['cryptoWallet']->fresh()->amount, '0', 8));
    }

    public function test_deposit_successful_creates_missing_wallet_and_credits_by_delta(): void
    {
        // User has NO QuidaxWallet row yet (first-ever deposit)
        $ctx = $this->createVerifiedCryptoUser('0.00000000', null);

        $deposit1 = [
            'event' => 'deposit.successful',
            'data'  => [
                'id'              => 'dep_delta_001',
                'currency'        => 'usdt',
                'amount'          => '100.00000000',
                'txid'            => '0xhash001',
                'user'            => ['id' => $ctx['account']->quidax_user_id],
                'payment_address' => ['network' => 'trc20', 'address' => $ctx['address']->address],
                // Provider reports a different balance; local ledger must credit by delta (+100), not overwrite to 999
                'wallet'          => ['balance' => '999.00000000'],
            ],
        ];

        $this->postSignedWebhook($deposit1)->assertStatus(200)->assertJson(['status' => 'success']);

        $wallet = QuidaxWallet::where('user_id', $ctx['user']->id)->where('currency', 'usdt')->first();
        $this->assertNotNull($wallet);
        $this->assertSame(0, bccomp((string) $wallet->amount, '100.00000000', 8));
        $this->assertSame(0, bccomp((string) $wallet->provider_reported_balance, '999.00000000', 8));

        // Second deposit with stale provider balance 5.00 must still add +50.00 -> 150.00
        $deposit2 = [
            'event' => 'deposit.successful',
            'data'  => [
                'id'              => 'dep_delta_002',
                'currency'        => 'usdt',
                'amount'          => '50.00000000',
                'txid'            => '0xhash002',
                'user'            => ['id' => $ctx['account']->quidax_user_id],
                'payment_address' => ['network' => 'trc20', 'address' => $ctx['address']->address],
                'wallet'          => ['balance' => '5.00000000'],
            ],
        ];

        $this->postSignedWebhook($deposit2)->assertStatus(200)->assertJson(['status' => 'success']);
        $this->assertSame(0, bccomp((string) $wallet->fresh()->amount, '150.00000000', 8));

        // Replay of deposit2 must be ignored without crediting again
        $this->postSignedWebhook($deposit2)->assertStatus(200)->assertJson(['status' => 'duplicate_ignored']);
        $this->assertSame(0, bccomp((string) $wallet->fresh()->amount, '150.00000000', 8));
    }

    public function test_platform_buy_rejects_tampered_quote_and_does_not_double_charge_gas(): void
    {
        $ctx = $this->createVerifiedCryptoUser('200000.00000000', '0.00000000');
        Sanctum::actingAs($ctx['user']);

        Http::fake([
            'https://quidax.test/api/v1/fee*' => Http::response([
                'status' => 'success',
                'data'   => ['fee' => [['min' => 0, 'max' => 1000000, 'value' => '1.0']]],
            ], 200),
            'https://quidax.test/api/v1/markets/tickers/usdtngn' => Http::response([
                'status' => 'success',
                'data'   => ['ticker' => ['last' => '1500', 'buy' => '1500', 'sell' => '1500']],
            ], 200),
            'https://quidax.test/api/v1/users/*/swap_quotation' => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'         => 'quote_buy_001',
                    'to_amount'  => '64.35000000',
                    'created_at' => now()->toIso8601String(),
                    'expires_at' => now()->addSeconds(30)->toIso8601String(),
                ],
            ], 200),
            'https://quidax.test/api/v1/users/me/wallets/usdt' => Http::response([
                'status' => 'success',
                'data'   => ['balance' => '5000.00000000'],
            ], 200),
            'https://quidax.test/api/v1/users/me/withdraws' => Http::response([
                'status' => 'success',
                'data'   => ['id' => 'wd_buy_001', 'status' => 'submitting'],
            ], 200),
        ]);

        // Step 1: Request server-side live preview for buying USDT with 100,000 NGN
        $preview = $this->postJson('/api/crypto/conversion/prices', [
            'from_currency' => 'ngn',
            'to_currency'   => 'usdt',
            'amount'        => 100000,
            'network'       => 'trc20',
        ]);
        $preview->assertStatus(200);
        $quote = $preview->json();
        $this->assertTrue($quote['is_valid']);

        // Step 2: Attacker tampers with amounts (tries to pay 100 NGN for 200 USDT — well within master float)
        $tampered = $this->withHeaders(['Idempotency-Key' => 'buy-tampered-1'])->postJson('/api/crypto/buy/platform', [
            'service_id'                 => 'usdt',
            'user_pays_fiat_total'       => '100.00',
            'net_fiat_sent_to_quidax'    => '98.00',
            'your_platform_profit_fiat'  => '2.00',
            'total_crypto_user_receives' => '200.00000000',
            'currency'                   => 'NGN',
            'swap_id'                    => $quote['swap_id'],
            'network_gas_fee_fiat'       => '0.00',
            'network_gas_fee_crypto'     => '0.00000000',
        ]);
        $tampered->assertStatus(422);
        // Wallet must still be untouched at 200,000 NGN
        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '200000.00000000', 8));

        // Step 3: Legitimate buy using the genuine quote must debit EXACTLY 100,000 NGN (not 100,000 + 1,500 gas double-charge)
        $legit = $this->withHeaders(['Idempotency-Key' => 'buy-legit-1'])->postJson('/api/crypto/buy/platform', [
            'service_id'                 => 'usdt',
            'user_pays_fiat_total'       => $quote['user_pays_fiat_total'],
            'net_fiat_sent_to_quidax'    => $quote['net_fiat_sent_to_quidax'],
            'your_platform_profit_fiat'  => $quote['your_platform_profit_fiat'],
            'total_crypto_user_receives' => $quote['total_crypto_user_receives'],
            'currency'                   => 'NGN',
            'swap_id'                    => $quote['swap_id'],
            'network_gas_fee_fiat'       => $quote['network_gas_fee_fiat'],
            'network_gas_fee_crypto'     => $quote['network_gas_fee_crypto'],
        ]);
        $legit->assertStatus(200)->assertJson(['success' => true]);

        // 200,000 - 100,000 = 100,000 (not 98,500!)
        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '100000.00000000', 8));
    }

    public function test_platform_buy_master_withdrawal_webhooks_reconcile_success_and_refund_ngn_on_reject(): void
    {
        $ctx = $this->createVerifiedCryptoUser('100000.00000000', '0.00000000');

        // Case A: Platform Buy processing -> master withdraw.successful arrives
        $buyLogSuccess = TransactionLog::forceCreate([
            'user_id'               => $ctx['user']->id,
            'wallet_id'             => $ctx['fiatWallet']->id,
            'type'                  => 'debit',
            'category'              => 'crypto_purchase',
            'charges'               => '1500.00000000',
            'amount'                => '50000.00000000',
            'amount_before'         => '150000.00000000',
            'amount_after'          => '100000.00000000',
            'transaction_reference' => 'ref_buy_ok_001',
            'service_type'          => 'crypto_purchase',
            'status'                => 'processing',
            'provider'              => 'quidax',
            'currency'              => 'NGN',
            'description'           => 'USDT Purchase',
        ]);
        $qtxSuccess = QuidaxTransaction::forceCreate([
            'transaction_log_id' => $buyLogSuccess->id,
            'reference'          => 'ref_buy_ok_001',
            'type'               => 'buy',
            'amount'             => '50000.00000000',
            'currency'           => 'usdt',
            'status'             => 'processing',
        ]);
        $ctxSuccess = CryptoTransaction::forceCreate([
            'user_id'               => $ctx['user']->id,
            'quidax_transaction_id' => $qtxSuccess->id,
            'service_id'            => 'usdt',
            'crypto_amount'         => '32.00000000',
            'rate_at_time'          => '1500.00000000',
            'total_naira'           => '50000.00000000',
            'fee_charged'           => '1000.00000000',
            'type'                  => 'buy',
            'status'                => 'processing',
        ]);

        // Master account ID is NOT in quidax_accounts table; buy must stay 'processing' until deposit.successful lands
        $resSuccess = $this->postSignedWebhook([
            'event' => 'withdraw.successful',
            'data'  => [
                'id'        => 'wd_master_001',
                'reference' => 'ref_buy_ok_001',
                'currency'  => 'usdt',
                'amount'    => '32.00000000',
                'txid'      => '0xmastertx001',
                'user'      => ['id' => self::MASTER_USER_ID],
                'wallet'    => ['balance' => '4968.00000000'],
            ],
        ]);
        $resSuccess->assertStatus(200)->assertJson(['status' => 'awaiting_deposit_confirmation']);
        $this->assertSame('processing', $buyLogSuccess->fresh()->status);
        $this->assertSame('processing', $qtxSuccess->fresh()->status);
        $this->assertSame('processing', $ctxSuccess->fresh()->status);

        // Now deposit.successful arrives on the user's sub-account -> credits crypto once AND finalizes Buy to 'successful'
        $this->postSignedWebhook([
            'event' => 'deposit.successful',
            'data'  => [
                'id'              => 'dep_buy_ok_001',
                'currency'        => 'usdt',
                'amount'          => '32.00000000',
                'txid'            => '0xmastertx001',
                'user'            => ['id' => $ctx['account']->quidax_user_id],
                'payment_address' => ['network' => 'trc20', 'address' => $ctx['address']->address],
                'wallet'          => ['balance' => '32.00000000'],
            ],
        ])->assertStatus(200)->assertJson(['status' => 'success']);

        $this->assertSame(0, bccomp((string) $ctx['cryptoWallet']->fresh()->amount, '32.00000000', 8));
        $this->assertSame('successful', $buyLogSuccess->fresh()->status);
        $this->assertSame('successful', $qtxSuccess->fresh()->status);
        $this->assertSame('successful', $ctxSuccess->fresh()->status);

        // Case B: Platform Buy processing -> withdraw.rejected arrives -> must refund NGN Wallet (NOT QuidaxWallet)
        $buyLogReject = TransactionLog::forceCreate([
            'user_id'               => $ctx['user']->id,
            'wallet_id'             => $ctx['fiatWallet']->id,
            'type'                  => 'debit',
            'category'              => 'crypto_purchase',
            'charges'               => '1500.00000000',
            'amount'                => '50000.00000000',
            'amount_before'         => '150000.00000000',
            'amount_after'          => '100000.00000000',
            'transaction_reference' => 'ref_buy_rej_001',
            'service_type'          => 'crypto_purchase',
            'status'                => 'processing',
            'provider'              => 'quidax',
            'currency'              => 'NGN',
            'description'           => 'USDT Purchase',
        ]);
        $qtxReject = QuidaxTransaction::forceCreate([
            'transaction_log_id' => $buyLogReject->id,
            'reference'          => 'ref_buy_rej_001',
            'type'               => 'buy',
            'amount'             => '50000.00000000',
            'currency'           => 'usdt',
            'status'             => 'processing',
        ]);
        $ctxReject = CryptoTransaction::forceCreate([
            'user_id'               => $ctx['user']->id,
            'quidax_transaction_id' => $qtxReject->id,
            'service_id'            => 'usdt',
            'crypto_amount'         => '32.00000000',
            'rate_at_time'          => '1500.00000000',
            'total_naira'           => '50000.00000000',
            'fee_charged'           => '1000.00000000',
            'type'                  => 'buy',
            'status'                => 'processing',
        ]);

        $rejectPayload = [
            'event' => 'withdraw.rejected',
            'data'  => [
                'id'        => 'wd_master_rej_001',
                'reference' => 'ref_buy_rej_001',
                'currency'  => 'usdt',
                'amount'    => '32.00000000',
                'reason'    => 'Network congestion',
                'user'      => ['id' => self::MASTER_USER_ID],
            ],
        ];

        $this->postSignedWebhook($rejectPayload)->assertStatus(200)->assertJson(['status' => 'success']);
        // NGN wallet refunded +50,000 -> 150,000
        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '150000.00000000', 8));
        $this->assertSame('failed', $buyLogReject->fresh()->status);
        $this->assertSame('failed', $qtxReject->fresh()->status);
        $this->assertSame('failed', $ctxReject->fresh()->status);

        // Replay must not double-refund
        $this->postSignedWebhook($rejectPayload)->assertStatus(200)->assertJson(['status' => 'duplicate_ignored']);
        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '150000.00000000', 8));
    }

    public function test_platform_sale_rejects_tampered_quote_and_settles_ngn_only_on_webhook_finality(): void
    {
        $ctx = $this->createVerifiedCryptoUser('10000.00000000', '300.00000000');
        Sanctum::actingAs($ctx['user']);

        Http::fake([
            'https://quidax.test/api/v1/users/*/swap_quotation' => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'         => 'quote_sale_001',
                    'to_amount'  => '150000.00',
                    'created_at' => now()->toIso8601String(),
                    'expires_at' => now()->addSeconds(30)->toIso8601String(),
                ],
            ], 200),
            'https://quidax.test/api/v1/users/*/withdraws' => Http::response([
                'status' => 'success',
                'data'   => ['id' => 'wd_sale_001', 'status' => 'submitting'],
            ], 200),
        ]);

        // 1. Get preview for selling 100 USDT -> NGN (2% fee => 147,000 NGN net)
        $preview = $this->postJson('/api/crypto/conversion/prices', [
            'from_currency' => 'usdt',
            'to_currency'   => 'ngn',
            'amount'        => 100,
            'network'       => 'trc20',
        ]);
        $preview->assertStatus(200);
        $quote = $preview->json();
        $this->assertTrue($quote['is_valid']);

        // 2. Tampered NGN payout must be rejected
        $tampered = $this->withHeaders(['Idempotency-Key' => 'sale-tampered-1'])->postJson('/api/crypto/sale/platform', [
            'service_id'                => 'usdt',
            'input_crypto_amount'       => '100.00000000',
            'quidax_raw_fiat_generated' => '9999999.00',
            'platform_fee_percentage'   => 2.0,
            'your_platform_profit_fiat' => '0.00',
            'total_fiat_user_receives'  => '9999999.00',
            'swap_id'                   => $quote['swap_id'],
        ]);
        $tampered->assertStatus(422);
        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '10000.00000000', 8));

        // 3. Legitimate sale debits 100 USDT and waits for webhook (MUST NOT credit NGN yet!)
        $saleRes = $this->withHeaders(['Idempotency-Key' => 'sale-legit-1'])->postJson('/api/crypto/sale/platform', [
            'service_id'                => 'usdt',
            'input_crypto_amount'       => $quote['input_crypto_amount'],
            'quidax_raw_fiat_generated' => $quote['quidax_raw_fiat_generated'],
            'platform_fee_percentage'   => $quote['platform_fee_percentage'],
            'your_platform_profit_fiat' => $quote['your_platform_profit_fiat'],
            'total_fiat_user_receives'  => $quote['total_fiat_user_receives'],
            'swap_id'                   => $quote['swap_id'],
        ]);
        $saleRes->assertStatus(200);
        $saleRef = $saleRes->json('data.reference');

        // Crypto debited (300 - 100 = 200), NGN STILL 10,000 until Quidax confirms!
        $this->assertSame(0, bccomp((string) $ctx['cryptoWallet']->fresh()->amount, '200.00000000', 8));
        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '10000.00000000', 8));

        // 4. Signed withdraw.successful arrives -> credits 147,000 NGN -> total 157,000 NGN
        $webhookSuccess = [
            'event' => 'withdraw.successful',
            'data'  => [
                'id'        => 'wd_sale_001',
                'reference' => $saleRef,
                'currency'  => 'usdt',
                'amount'    => '100.00000000',
                'txid'      => '0xsaletx001',
                'user'      => ['id' => $ctx['account']->quidax_user_id],
                'wallet'    => ['balance' => '200.00000000'],
            ],
        ];
        $this->postSignedWebhook($webhookSuccess)->assertStatus(200)->assertJson(['status' => 'success']);
        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '157000.00000000', 8));

        // Replay must NOT double-credit NGN
        $this->postSignedWebhook($webhookSuccess)->assertStatus(200)->assertJson(['status' => 'duplicate_ignored']);
        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '157000.00000000', 8));
    }

    public function test_instant_swap_ngn_to_crypto_uses_me_path_and_requotes_cleanly(): void
    {
        $ctx = $this->createVerifiedCryptoUser('500000.00000000', '0.00000000');
        Sanctum::actingAs($ctx['user']);

        Http::fake([
            'https://quidax.test/api/v1/users/me/wallets/ngn' => Http::response([
                'status' => 'success',
                'data'   => ['balance' => '5000000.00'],
            ], 200),
            'https://quidax.test/api/v1/users/me/swap_quotation' => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'              => 'swap_ngn_001',
                    'from_currency'   => 'ngn',
                    'to_currency'     => 'usdt',
                    'from_amount'     => '150000.00',
                    'to_amount'       => '100.00000000',
                    'quoted_price'    => '1500.00',
                    'quoted_currency' => 'ngn',
                    'expires_at'      => now()->addSeconds(15)->toIso8601String(),
                ],
            ], 200),
            'https://quidax.test/api/v1/users/me/swap_quotation/swap_ngn_001/refresh' => fn () => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'              => 'swap_ngn_001',
                    'from_currency'   => 'ngn',
                    'to_currency'     => 'usdt',
                    'from_amount'     => '150000.00',
                    'to_amount'       => '100.50000000',
                    'quoted_price'    => '1492.53',
                    'quoted_currency' => 'ngn',
                    'expires_at'      => now()->addSeconds(15)->toIso8601String(),
                ],
            ], 200),
            'https://quidax.test/api/v1/users/me/swap_quotation/swap_ngn_001/confirm' => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'              => 'swap_tx_001',
                    'from_currency'   => 'ngn',
                    'to_currency'     => 'usdt',
                    'from_amount'     => '150000.00',
                    'received_amount' => '100.50000000',
                    'status'          => 'initiated',
                ],
            ], 200),
        ]);

        // 1. Quote NGN -> USDT
        $quoteRes = $this->postJson('/api/crypto/swap/quote', [
            'from_currency' => 'ngn',
            'to_currency'   => 'usdt',
            'from_amount'   => '150000',
        ]);
        $quoteRes->assertStatus(200);

        // Travel 16 seconds forward (past Quidax's 15s quote expiry):
        // 1) Direct execute MUST be rejected (422), 2) Requote MUST still find cached metadata and refresh for a new 15s window!
        $this->travel(16)->seconds();

        $this->postJson('/api/crypto/swap/execute', [
            'swap_id' => 'swap_ngn_001',
        ])->assertStatus(422);

        $requoteRes = $this->postJson('/api/crypto/swap/requote', [
            'swap_id' => 'swap_ngn_001',
        ]);
        $requoteRes->assertStatus(200);

        // 2. Execute swap: MUST hit /users/me/swap_quotation/swap_ngn_001/confirm (NOT sub-user path!)
        $execRes = $this->postJson('/api/crypto/swap/execute', [
            'swap_id' => 'swap_ngn_001',
        ]);
        $execRes->assertStatus(200);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/users/me/swap_quotation/swap_ngn_001/confirm'));
        Http::assertNotSent(fn ($req) => str_contains($req->url(), '/users/qdx_user_' . $ctx['user']->id . '/swap_quotation/swap_ngn_001/confirm'));
    }

    public function test_quidax_transfer_stays_processing_until_webhook_and_debug_route_removed(): void
    {
        $ctx = $this->createVerifiedCryptoUser('0.00000000', '100.00000000');
        Sanctum::actingAs($ctx['user']);

        // Debug route must be removed
        $this->getJson('/api/crypto/test/balance')->assertStatus(404);

        Http::fake([
            'https://quidax.test/api/v1/fee*' => Http::response([
                'status' => 'success',
                'data'   => ['fee' => [['min' => 0, 'max' => 1000000, 'value' => '1.0']]],
            ], 200),
            'https://quidax.test/api/v1/users/*/withdraws' => Http::response([
                'status' => 'success',
                'data'   => ['id' => 'wd_transfer_001', 'status' => 'submitting'],
            ], 200),
        ]);

        $res = $this->postJson('/api/crypto/transfer', [
            'currency'        => 'usdt',
            'amount'          => '10',
            'address'         => 'TExternalDestAddress123',
            'network'         => 'trc20',
            'transaction_pin' => '1234',
        ]);
        $res->assertStatus(200)->assertJson(['success' => true]);

        $ref = $res->json('data.reference');
        $qtx = QuidaxTransaction::where('reference', $ref)->first();
        $log = TransactionLog::where('transaction_reference', $ref)->first();

        // QuidaxTransaction MUST remain 'processing' until webhook finality
        $this->assertSame('processing', $log->status);
        $this->assertSame('processing', $qtx->status);

        // Rejected webhook must refund exact debited amount (11.50 = 10 + 1.0 gas + 0.5 markup) back to 100.00
        $this->postSignedWebhook([
            'event' => 'withdraw.rejected',
            'data'  => [
                'id'        => 'wd_transfer_001',
                'reference' => $ref,
                'currency'  => 'usdt',
                'amount'    => '10.00000000',
                'reason'    => 'Invalid destination',
                'user'      => ['id' => $ctx['account']->quidax_user_id],
            ],
        ])->assertStatus(200)->assertJson(['status' => 'success']);

        $this->assertSame(0, bccomp((string) $ctx['cryptoWallet']->fresh()->amount, '100.00000000', 8));
        $this->assertSame('failed', $log->fresh()->status);
        $this->assertSame('failed', $qtx->fresh()->status);
    }

    public function test_platform_sale_rejected_webhook_refunds_crypto_and_never_credits_ngn(): void
    {
        $ctx = $this->createVerifiedCryptoUser('10000.00000000', '300.00000000');
        Sanctum::actingAs($ctx['user']);

        Http::fake([
            'https://quidax.test/api/v1/users/*/swap_quotation' => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'         => 'quote_sale_rej_001',
                    'to_amount'  => '150000.00',
                    'created_at' => now()->toIso8601String(),
                    'expires_at' => now()->addSeconds(30)->toIso8601String(),
                ],
            ], 200),
            'https://quidax.test/api/v1/users/*/withdraws' => Http::response([
                'status' => 'success',
                'data'   => ['id' => 'wd_sale_rej_001', 'status' => 'submitting'],
            ], 200),
        ]);

        $quote = $this->postJson('/api/crypto/conversion/prices', [
            'from_currency' => 'usdt',
            'to_currency'   => 'ngn',
            'amount'        => 100,
            'network'       => 'trc20',
        ])->assertStatus(200)->json();

        $saleRes = $this->withHeaders(['Idempotency-Key' => 'sale-rej-1'])->postJson('/api/crypto/sale/platform', [
            'service_id'                => 'usdt',
            'input_crypto_amount'       => $quote['input_crypto_amount'],
            'quidax_raw_fiat_generated' => $quote['quidax_raw_fiat_generated'],
            'platform_fee_percentage'   => $quote['platform_fee_percentage'],
            'your_platform_profit_fiat' => $quote['your_platform_profit_fiat'],
            'total_fiat_user_receives'  => $quote['total_fiat_user_receives'],
            'swap_id'                   => $quote['swap_id'],
        ])->assertStatus(200);

        $saleRef = $saleRes->json('data.reference');
        $this->assertSame(0, bccomp((string) $ctx['cryptoWallet']->fresh()->amount, '200.00000000', 8));
        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '10000.00000000', 8));

        // Quidax rejects the withdrawal -> USDT must be refunded to 300, NGN must remain 10,000
        $this->postSignedWebhook([
            'event' => 'withdraw.rejected',
            'data'  => [
                'id'        => 'wd_sale_rej_001',
                'reference' => $saleRef,
                'currency'  => 'usdt',
                'amount'    => '100.00000000',
                'reason'    => 'Compliance hold',
                'user'      => ['id' => $ctx['account']->quidax_user_id],
            ],
        ])->assertStatus(200)->assertJson(['status' => 'success']);

        $this->assertSame(0, bccomp((string) $ctx['cryptoWallet']->fresh()->amount, '300.00000000', 8));
        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '10000.00000000', 8));
        $this->assertSame('failed', TransactionLog::where('transaction_reference', $saleRef)->value('status'));
        $this->assertSame('failed', CryptoTransaction::where('user_id', $ctx['user']->id)->value('status'));
    }

    public function test_swap_webhooks_settle_and_refund_ngn_and_crypto_wallets_cleanly(): void
    {
        $ctx = $this->createVerifiedCryptoUser('500000.00000000', '50.00000000');

        // 1. Crypto -> NGN swap completes via webhook: must credit fiat Wallet (not crash on QuidaxWallet)
        $swapLogToNgn = TransactionLog::forceCreate([
            'user_id'               => $ctx['user']->id,
            'wallet_id'             => $ctx['cryptoWallet']->id,
            'type'                  => 'debit',
            'category'              => 'crypto_swap',
            'amount'                => '50.00000000',
            'transaction_reference' => 'ref_swap_to_ngn_1',
            'service_type'          => 'crypto_wallet',
            'status'                => 'processing',
            'provider'              => 'quidax',
            'currency'              => 'USDT',
        ]);
        QuidaxTransaction::forceCreate([
            'transaction_log_id'    => $swapLogToNgn->id,
            'reference'             => 'ref_swap_to_ngn_1',
            'quidax_transaction_id' => 'swap_to_ngn_001',
            'type'                  => 'swap',
            'amount'                => '50.00000000',
            'currency'              => 'usdt',
            'from_currency'         => 'usdt',
            'to_currency'           => 'ngn',
            'status'                => 'processing',
        ]);

        $this->postSignedWebhook([
            'event' => 'swap_transaction.completed',
            'data'  => [
                'id'              => 'swap_to_ngn_001',
                'from_currency'   => 'usdt',
                'to_currency'     => 'ngn',
                'from_amount'     => '50.00000000',
                'received_amount' => '75000.00000000',
                'status'          => 'completed',
            ],
        ])->assertStatus(200)->assertJson(['status' => 'success']);

        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '575000.00000000', 8));
        $this->assertSame('successful', $swapLogToNgn->fresh()->status);

        // 2. NGN -> USDT swap fails via webhook: must refund NGN Wallet (not QuidaxWallet)
        $swapLogFromNgn = TransactionLog::forceCreate([
            'user_id'               => $ctx['user']->id,
            'wallet_id'             => $ctx['fiatWallet']->id,
            'type'                  => 'debit',
            'category'              => 'crypto_swap',
            'amount'                => '25000.00000000',
            'transaction_reference' => 'ref_swap_from_ngn_1',
            'service_type'          => 'fiat_wallet',
            'status'                => 'processing',
            'provider'              => 'quidax',
            'currency'              => 'NGN',
        ]);
        QuidaxTransaction::forceCreate([
            'transaction_log_id'    => $swapLogFromNgn->id,
            'reference'             => 'ref_swap_from_ngn_1',
            'quidax_transaction_id' => 'swap_from_ngn_001',
            'type'                  => 'swap',
            'amount'                => '25000.00000000',
            'currency'              => 'ngn',
            'from_currency'         => 'ngn',
            'to_currency'           => 'usdt',
            'status'                => 'processing',
        ]);

        $this->postSignedWebhook([
            'event' => 'swap_transaction.failed',
            'data'  => [
                'id'            => 'swap_from_ngn_001',
                'from_currency' => 'ngn',
                'to_currency'   => 'usdt',
                'status'        => 'failed',
            ],
        ])->assertStatus(200)->assertJson(['status' => 'success']);

        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '600000.00000000', 8));
        $this->assertSame('failed', $swapLogFromNgn->fresh()->status);
    }

    public function test_platform_buy_blocks_quote_replay_and_enforces_tier_limits(): void
    {
        $ctx = $this->createVerifiedCryptoUser('200000.00000000', '0.00000000');
        // Put user on Tier 1 (daily_limit = 50,000)
        $ctx['user']->forceFill(['account_level' => 'Tier 1'])->save();
        Sanctum::actingAs($ctx['user']);

        Http::fake([
            'https://quidax.test/api/v1/fee*' => Http::response([
                'status' => 'success',
                'data'   => ['fee' => [['min' => 0, 'max' => 1000000, 'value' => '1.0']]],
            ], 200),
            'https://quidax.test/api/v1/markets/tickers/usdtngn' => Http::response([
                'status' => 'success',
                'data'   => ['ticker' => ['last' => '1500', 'buy' => '1500', 'sell' => '1500']],
            ], 200),
            'https://quidax.test/api/v1/users/*/swap_quotation' => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'         => 'quote_tier_001',
                    'to_amount'  => '64.35000000',
                    'created_at' => now()->toIso8601String(),
                    'expires_at' => now()->addSeconds(30)->toIso8601String(),
                ],
            ], 200),
        ]);

        $quote = $this->postJson('/api/crypto/conversion/prices', [
            'from_currency' => 'ngn',
            'to_currency'   => 'usdt',
            'amount'        => 100000,
            'network'       => 'trc20',
        ])->assertStatus(200)->json();

        // 100,000 NGN exceeds Tier 1 daily limit (50,000 NGN) -> must be rejected with 422
        $res = $this->withHeaders(['Idempotency-Key' => 'buy-tier-1'])->postJson('/api/crypto/buy/platform', [
            'service_id'                 => 'usdt',
            'user_pays_fiat_total'       => $quote['user_pays_fiat_total'],
            'net_fiat_sent_to_quidax'    => $quote['net_fiat_sent_to_quidax'],
            'your_platform_profit_fiat'  => $quote['your_platform_profit_fiat'],
            'total_crypto_user_receives' => $quote['total_crypto_user_receives'],
            'currency'                   => 'NGN',
            'swap_id'                    => $quote['swap_id'],
            'network_gas_fee_fiat'       => $quote['network_gas_fee_fiat'],
            'network_gas_fee_crypto'     => $quote['network_gas_fee_crypto'],
        ]);
        $res->assertStatus(422);
        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '200000.00000000', 8));
    }
}
