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
use PDO;
use Tests\TestCase;

class QuidaxMySqlProductionReadinessTest extends TestCase
{
    private const TEST_DB        = 'reoncash_quidax_test_isolated';
    private const WEBHOOK_SECRET = 'mysql_quidax_webhook_secret_999';
    private const MASTER_USER_ID = 'master_quidax_uid_mysql_001';

    private bool $mysqlCreated = false;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        // Create an isolated MySQL database (never touches main database)
        try {
            $pdo = new PDO('mysql:host=127.0.0.1;port=3306', 'root', '');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->exec('DROP DATABASE IF EXISTS `' . self::TEST_DB . '`');
            $pdo->exec('CREATE DATABASE `' . self::TEST_DB . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $this->mysqlCreated = true;
        } catch (\Throwable $e) {
            $this->markTestSkipped('Isolated MySQL server unavailable: ' . $e->getMessage());
        }

        config([
            'database.default'                           => 'mysql_isolated_test',
            'database.connections.mysql_isolated_test'   => [
                'driver'    => 'mysql',
                'host'      => '127.0.0.1',
                'port'      => '3306',
                'database'  => self::TEST_DB,
                'username'  => 'root',
                'password'  => '',
                'charset'   => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix'    => '',
                'strict'    => true,
                'engine'    => 'InnoDB',
            ],
            'cache.default'                              => 'array',
            'services.quidax.base_url'                   => 'https://quidax.test/api/v1/',
            'services.quidax.api_key'                    => 'test_quidax_api_key',
            'services.quidax.secret_key'                 => 'test_quidax_secret_key',
            'services.quidax.webhook_secret'             => self::WEBHOOK_SECRET,
            'services.quidax.master_user_id'             => self::MASTER_USER_ID,
            'swap.fiat_swaps_enabled'                    => true,
            'swap.fiat_currencies'                       => ['ngn'],
            'swap.quote_cache_ttl'                       => 60,
        ]);

        Cache::flush();
        DB::purge('mysql_isolated_test');
        DB::reconnect('mysql_isolated_test');

        $this->buildInnoDbSchema();
    }

    protected function tearDown(): void
    {
        if ($this->mysqlCreated) {
            DB::disconnect('mysql_isolated_test');
            try {
                $pdo = new PDO('mysql:host=127.0.0.1;port=3306', 'root', '');
                $pdo->exec('DROP DATABASE IF EXISTS `' . self::TEST_DB . '`');
            } catch (\Throwable) {
                // Ignore cleanup failures
            }
        }

        parent::tearDown();
    }

    private function buildInnoDbSchema(): void
    {
        $schema = Schema::connection('mysql_isolated_test');

        $schema->create('tiers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->decimal('daily_limit', 20, 2)->nullable();
            $table->decimal('wallet_balance', 20, 2)->nullable();
            $table->timestamps();
        });

        $schema->create('users', function (Blueprint $table) {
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

        $schema->create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_new_device')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('restriction_lifted_at')->nullable();
            $table->timestamps();
        });

        $schema->create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        $schema->create('wallets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('currency', 16)->default('NGN');
            $table->decimal('amount', 24, 8)->default(0);
            $table->decimal('locked_amount', 24, 8)->default(0);
            $table->string('status', 32)->default('active');
            $table->boolean('has_exceeded_limit')->default(false);
            $table->timestamps();
        });

        $schema->create('quidax_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('quidax_user_id')->unique();
            $table->string('email')->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps();
        });

        $schema->create('quidax_wallets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('currency', 32);
            $table->decimal('amount', 36, 18)->default(0);
            $table->decimal('locked_amount', 36, 18)->default(0);
            $table->decimal('provider_reported_balance', 36, 18)->nullable();
            $table->timestamp('provider_synced_at')->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamps();
            $table->unique(['user_id', 'currency']);
        });

        $schema->create('quidax_payment_addresses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('quidax_account_id')->nullable();
            $table->string('quidax_user_id')->nullable();
            $table->string('quidax_address_id')->nullable();
            $table->string('currency', 32);
            $table->string('network', 32)->nullable();
            $table->string('address');
            $table->string('img')->nullable();
            $table->string('destination_tag')->nullable();
            $table->string('status', 32)->default('ready');
            $table->longText('provider_response')->nullable();
            $table->timestamps();
        });

        $schema->create('crypto_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('Tether');
            $table->string('service_id', 32)->unique();
            $table->string('wallet_address')->nullable();
            $table->decimal('transfer_fee', 10, 4)->default(2.0);
            $table->decimal('withdrawal_fee', 10, 4)->default(0.5);
            $table->decimal('minimum_amount', 20, 8)->default(1.0);
            $table->string('status', 32)->default('active');
            $table->timestamps();
        });

        $schema->create('transaction_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('wallet_id')->nullable();
            $table->string('type', 32)->nullable();
            $table->string('category', 64)->nullable();
            $table->string('image')->nullable();
            $table->decimal('charges', 24, 8)->default(0);
            $table->decimal('amount', 24, 8)->default(0);
            $table->decimal('amount_before', 24, 8)->nullable();
            $table->decimal('amount_after', 24, 8)->nullable();
            $table->string('transaction_reference')->nullable()->index();
            $table->string('service_type', 64)->nullable();
            $table->string('status', 32)->default('pending');
            $table->string('provider', 32)->nullable();
            $table->string('channel', 64)->nullable();
            $table->string('currency', 16)->nullable();
            $table->string('network', 32)->nullable();
            $table->string('tx_hash')->nullable();
            $table->text('description')->nullable();
            $table->string('idempotency_key')->nullable();
            $table->longText('payload')->nullable();
            $table->longText('provider_response')->nullable();
            $table->timestamps();
        });

        $schema->create('quidax_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_log_id')->nullable();
            $table->string('reference')->nullable()->index();
            $table->string('quidax_transaction_id')->nullable()->index();
            $table->string('quidax_withdrawal_id')->nullable();
            $table->string('type', 32)->nullable();
            $table->decimal('amount', 36, 18)->default(0);
            $table->string('currency', 32)->nullable();
            $table->string('from_currency', 32)->nullable();
            $table->string('to_currency', 32)->nullable();
            $table->string('network', 32)->nullable();
            $table->string('destination_address')->nullable();
            $table->string('status', 32)->default('pending');
            $table->text('narration')->nullable();
            $table->longText('payload')->nullable();
            $table->longText('provider_response')->nullable();
            $table->longText('pricing_metadata')->nullable();
            $table->timestamps();
        });

        $schema->create('crypto_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('quidax_transaction_id')->nullable();
            $table->string('service_id', 32);
            $table->decimal('crypto_amount', 24, 8)->default(0);
            $table->decimal('rate_at_time', 24, 8)->default(0);
            $table->decimal('total_naira', 24, 8)->default(0);
            $table->decimal('fee_charged', 24, 8)->default(0);
            $table->string('type', 32);
            $table->string('status', 32)->default('pending');
            $table->longText('pricing_metadata')->nullable();
            $table->timestamps();
        });

        $schema->create('quidax_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_key')->unique();
            $table->string('event_type', 64);
            $table->longText('payload')->nullable();
            $table->string('status', 32)->default('received');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        $schema->create('idempotency_records', function (Blueprint $table) {
            $table->id();
            $table->string('scope_hash', 128);
            $table->string('key_hash', 128);
            $table->string('request_hash', 128);
            $table->string('status', 32)->default('processing');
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
            'wallet_address' => 'TMasterTreasuryWallet999',
            'transfer_fee'   => 2.0,
            'withdrawal_fee' => 0.5,
            'minimum_amount' => 1.0,
            'status'         => 'active',
        ]);
    }

    private function createUser(string $ngn = '500000.00000000', string $usdt = '300.00000000'): array
    {
        $user = User::forceCreate([
            'first_name'    => 'Alex',
            'last_name'     => 'Tester',
            'email'         => Str::uuid() . '@example.com',
            'password'      => Hash::make('password'),
            'pin'           => Hash::make('1234'),
            'account_level' => 'Tier 3',
            'is_active'     => true,
        ]);

        $fiatWallet = Wallet::forceCreate([
            'user_id'  => $user->id,
            'currency' => 'NGN',
            'amount'   => $ngn,
            'status'   => 'active',
        ]);

        $account = QuidaxAccount::forceCreate([
            'user_id'        => $user->id,
            'quidax_user_id' => 'qdx_mysql_' . $user->id,
            'email'          => $user->email,
            'status'         => 'active',
        ]);

        $address = QuidaxPaymentAddress::forceCreate([
            'user_id'           => $user->id,
            'quidax_account_id' => $account->id,
            'quidax_user_id'    => $account->quidax_user_id,
            'quidax_address_id' => 'addr_mysql_' . $user->id,
            'currency'          => 'usdt',
            'network'           => 'trc20',
            'address'           => 'TMySqlUserAddr' . $user->id,
            'status'            => 'ready',
        ]);

        $cryptoWallet = QuidaxWallet::forceCreate([
            'user_id'       => $user->id,
            'currency'      => 'usdt',
            'amount'        => $usdt,
            'locked_amount' => '0.00000000',
            'status'        => 'active',
        ]);

        return compact('user', 'fiatWallet', 'account', 'address', 'cryptoWallet');
    }

    private function postSignedWebhook(array $payload, string $sigKey = 's')
    {
        $rawBody   = json_encode($payload);
        $timestamp = time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$rawBody}", self::WEBHOOK_SECRET);

        return $this->call(
            'POST',
            '/api/webhook/quidax',
            [],
            [],
            [],
            [
                'CONTENT_TYPE'          => 'application/json',
                'HTTP_ACCEPT'           => 'application/json',
                'HTTP_QUIDAX_SIGNATURE' => "t={$timestamp}, {$sigKey}={$signature}",
            ],
            $rawBody
        );
    }

    public function test_mysql_buy_timeout_does_not_auto_refund_and_out_of_order_webhooks_settle_once(): void
    {
        $ctx = $this->createUser('200000.00000000', '0.00000000');
        Sanctum::actingAs($ctx['user']);

        Http::fake([
            'https://quidax.test/api/v1/fee*' => Http::response([
                'status' => 'success',
                'data'   => ['fee' => [['min' => 0, 'max' => 1000000, 'value' => '1.0']]],
            ], 200),
            'https://quidax.test/api/v1/markets/tickers/usdtngn' => Http::response([
                'status' => 'success',
                'data'   => ['ticker' => ['last' => '1500']],
            ], 200),
            'https://quidax.test/api/v1/users/me/swap_quotation' => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'         => 'quote_mysql_timeout_1',
                    'to_amount'  => '64.35000000',
                    'created_at' => now()->toIso8601String(),
                    'expires_at' => now()->addSeconds(30)->toIso8601String(),
                ],
            ], 200),
            'https://quidax.test/api/v1/users/me/wallets/usdt' => Http::response([
                'status' => 'success',
                'data'   => ['balance' => '5000.00000000'],
            ], 200),
            // Simulate ambiguous 504 Gateway Timeout from Quidax
            'https://quidax.test/api/v1/users/me/withdraws' => Http::response(['message' => 'Gateway Timeout'], 504),
        ]);

        // Preview MUST hit /users/me/swap_quotation for NGN -> USDT
        $quote = $this->postJson('/api/crypto/conversion/prices', [
            'from_currency' => 'ngn',
            'to_currency'   => 'usdt',
            'amount'        => 100000,
            'network'       => 'trc20',
        ])->assertStatus(200)->json();

        Http::assertSent(fn ($req) => str_contains($req->url(), '/users/me/swap_quotation'));

        // Execute buy -> 504 timeout MUST NOT auto-refund NGN!
        $buyRes = $this->withHeaders(['Idempotency-Key' => 'mysql-buy-timeout-1'])->postJson('/api/crypto/buy/platform', [
            'service_id'                 => 'usdt',
            'user_pays_fiat_total'       => $quote['user_pays_fiat_total'],
            'net_fiat_sent_to_quidax'    => $quote['net_fiat_sent_to_quidax'],
            'your_platform_profit_fiat'  => $quote['your_platform_profit_fiat'],
            'total_crypto_user_receives' => $quote['total_crypto_user_receives'],
            'currency'                   => 'NGN',
            'swap_id'                    => $quote['swap_id'],
            'network_gas_fee_fiat'       => $quote['network_gas_fee_fiat'],
            'network_gas_fee_crypto'     => $quote['network_gas_fee_crypto'],
        ])->assertStatus(200);

        $ref = $buyRes->json('data.reference');

        // NGN stayed debited (100,000 remaining), Buy is 'processing'
        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '100000.00000000', 8));
        $this->assertSame('processing', TransactionLog::where('transaction_reference', $ref)->value('status'));

        // Replaying the same quote with a DIFFERENT Idempotency-Key must be blocked (422)
        $this->withHeaders(['Idempotency-Key' => 'mysql-buy-replay-2'])->postJson('/api/crypto/buy/platform', [
            'service_id'                 => 'usdt',
            'user_pays_fiat_total'       => $quote['user_pays_fiat_total'],
            'net_fiat_sent_to_quidax'    => $quote['net_fiat_sent_to_quidax'],
            'your_platform_profit_fiat'  => $quote['your_platform_profit_fiat'],
            'total_crypto_user_receives' => $quote['total_crypto_user_receives'],
            'currency'                   => 'NGN',
            'swap_id'                    => $quote['swap_id'],
            'network_gas_fee_fiat'       => $quote['network_gas_fee_fiat'],
            'network_gas_fee_crypto'     => $quote['network_gas_fee_crypto'],
        ])->assertStatus(422);

        // Out-of-order: deposit.successful arrives BEFORE withdraw.successful (using v1= signature header!)
        $this->postSignedWebhook([
            'event' => 'deposit.successful',
            'data'  => [
                'id'              => 'dep_ooo_001',
                'currency'        => 'usdt',
                'amount'          => '64.35000000',
                'txid'            => '0xooohash',
                'user'            => ['id' => $ctx['account']->quidax_user_id],
                'payment_address' => ['network' => 'trc20', 'address' => $ctx['address']->address],
                'wallet'          => ['balance' => '64.35000000'],
            ],
        ], 'v1')->assertStatus(200)->assertJson(['status' => 'success']);

        // User has 64.35 USDT and Buy is now 'successful'
        $this->assertSame(0, bccomp((string) $ctx['cryptoWallet']->fresh()->amount, '64.35000000', 8));
        $this->assertSame('successful', TransactionLog::where('transaction_reference', $ref)->value('status'));

        // Late withdraw.successful arrives AFTER deposit already settled -> duplicate_ignored, no double credit!
        $this->postSignedWebhook([
            'event' => 'withdraw.successful',
            'data'  => [
                'id'        => 'wd_ooo_001',
                'reference' => $ref,
                'currency'  => 'usdt',
                'amount'    => '64.35000000',
                'txid'      => '0xooohash',
                'user'      => ['id' => self::MASTER_USER_ID],
            ],
        ], 'v1')->assertStatus(200)->assertJson(['status' => 'duplicate_ignored']);

        $this->assertSame(0, bccomp((string) $ctx['cryptoWallet']->fresh()->amount, '64.35000000', 8));
    }

    public function test_mysql_sell_treasury_deposit_and_contradictory_webhook_safety(): void
    {
        $ctx = $this->createUser('10000.00000000', '300.00000000');
        Sanctum::actingAs($ctx['user']);

        Http::fake([
            'https://quidax.test/api/v1/users/*/swap_quotation' => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'         => 'quote_mysql_sell_1',
                    'to_amount'  => '150000.00',
                    'created_at' => now()->toIso8601String(),
                    'expires_at' => now()->addSeconds(30)->toIso8601String(),
                ],
            ], 200),
            // Simulate 503 ambiguous timeout on sell transfer -> MUST stay processing, NOT auto-refund!
            'https://quidax.test/api/v1/users/*/withdraws' => Http::response(['message' => 'Service Unavailable'], 503),
        ]);

        $quote = $this->postJson('/api/crypto/conversion/prices', [
            'from_currency' => 'usdt',
            'to_currency'   => 'ngn',
            'amount'        => 100,
            'network'       => 'trc20',
        ])->assertStatus(200)->json();

        $saleRes = $this->withHeaders(['Idempotency-Key' => 'mysql-sell-503'])->postJson('/api/crypto/sale/platform', [
            'service_id'                => 'usdt',
            'input_crypto_amount'       => $quote['input_crypto_amount'],
            'quidax_raw_fiat_generated' => $quote['quidax_raw_fiat_generated'],
            'platform_fee_percentage'   => $quote['platform_fee_percentage'],
            'your_platform_profit_fiat' => $quote['your_platform_profit_fiat'],
            'total_fiat_user_receives'  => $quote['total_fiat_user_receives'],
            'swap_id'                   => $quote['swap_id'],
        ])->assertStatus(200);

        $saleRef = $saleRes->json('data.reference');
        // Crypto debited (200 left), NGN untouched (10,000), status processing
        $this->assertSame(0, bccomp((string) $ctx['cryptoWallet']->fresh()->amount, '200.00000000', 8));
        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '10000.00000000', 8));

        // 1. Master treasury deposit.successful arrives -> acknowledged cleanly (200, NOT 503 RetryWebhookLater!)
        $this->postSignedWebhook([
            'event' => 'deposit.successful',
            'data'  => [
                'id'              => 'dep_treasury_001',
                'currency'        => 'usdt',
                'amount'          => '100.00000000',
                'txid'            => '0xtreasurytx',
                'user'            => ['id' => self::MASTER_USER_ID],
                'payment_address' => ['network' => 'trc20', 'address' => 'TMasterTreasuryWallet999'],
            ],
        ])->assertStatus(200)->assertJson(['status' => 'treasury_deposit_acknowledged']);

        // 2. User sub-account withdraw.successful settles NGN (+147,000 -> 157,000)
        $this->postSignedWebhook([
            'event' => 'withdraw.successful',
            'data'  => [
                'id'        => 'wd_mysql_sell_1',
                'reference' => $saleRef,
                'currency'  => 'usdt',
                'amount'    => '100.00000000',
                'txid'      => '0xtreasurytx',
                'user'      => ['id' => $ctx['account']->quidax_user_id],
            ],
        ])->assertStatus(200)->assertJson(['status' => 'success']);

        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '157000.00000000', 8));

        // 3. Contradictory withdraw.rejected AFTER success -> MUST park for manual review, NEVER refund!
        $this->postSignedWebhook([
            'event' => 'withdraw.rejected',
            'data'  => [
                'id'        => 'wd_mysql_sell_1',
                'reference' => $saleRef,
                'currency'  => 'usdt',
                'amount'    => '100.00000000',
                'reason'    => 'Late contradiction',
                'user'      => ['id' => $ctx['account']->quidax_user_id],
            ],
        ])->assertStatus(200)->assertJson(['status' => 'manual_review_required']);

        // Balances completely untouched
        $this->assertSame(0, bccomp((string) $ctx['cryptoWallet']->fresh()->amount, '200.00000000', 8));
        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '157000.00000000', 8));
        $this->assertSame('pending_reconciliation', DB::table('quidax_webhook_events')->where('event_key', "withdraw.rejected:{$saleRef}")->value('status'));
    }

    public function test_mysql_deposit_rejected_and_live_balance_uses_authenticated_user(): void
    {
        $ctx = $this->createUser('0.00000000', '50.00000000');
        Sanctum::actingAs($ctx['user']);

        // Uppercase DEPOSIT.REJECTED must be handled without moving balance
        $this->postSignedWebhook([
            'event' => 'DEPOSIT.REJECTED',
            'data'  => [
                'id'              => 'dep_rej_mysql_1',
                'currency'        => 'usdt',
                'amount'          => '25.00000000',
                'txid'            => '0xrejhash',
                'reason'          => 'AML Screening',
                'user'            => ['id' => $ctx['account']->quidax_user_id],
                'payment_address' => ['network' => 'trc20', 'address' => $ctx['address']->address],
            ],
        ])->assertStatus(200)->assertJson(['status' => 'success']);

        $this->assertSame(0, bccomp((string) $ctx['cryptoWallet']->fresh()->amount, '50.00000000', 8));

        // POST /api/crypto/live/balance must query the authenticated user's quidax_user_id (never hardcoded test ID)
        Http::fake([
            'https://quidax.test/api/v1/users/' . $ctx['account']->quidax_user_id . '/wallets' => Http::response([
                'status' => 'success',
                'data'   => [['currency' => 'usdt', 'balance' => '50.0']],
            ], 200),
        ]);

        $this->postJson('/api/crypto/live/balance')->assertStatus(200);

        Http::assertSent(fn ($req) => str_contains($req->url(), '/users/' . $ctx['account']->quidax_user_id . '/wallets'));
        Http::assertNotSent(fn ($req) => str_contains($req->url(), '694deab2-192c-45f6-87f8-98617c5f0b35'));
    }

    public function test_mysql_buy_deterministic_4xx_rejection_refunds_immediately_and_swap_504_stays_processing(): void
    {
        $ctx = $this->createUser('300000.00000000', '0.00000000');
        Sanctum::actingAs($ctx['user']);

        Http::fake([
            'https://quidax.test/api/v1/fee*' => Http::response([
                'status' => 'success',
                'data'   => ['fee' => [['min' => 0, 'max' => 1000000, 'value' => '1.0']]],
            ], 200),
            'https://quidax.test/api/v1/markets/tickers/usdtngn' => Http::response([
                'status' => 'success',
                'data'   => ['ticker' => ['last' => '1500']],
            ], 200),
            'https://quidax.test/api/v1/users/me/swap_quotation' => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'              => 'quote_4xx_001',
                    'from_currency'   => 'ngn',
                    'to_currency'     => 'usdt',
                    'from_amount'     => '50000.00',
                    'to_amount'       => '33.00000000',
                    'quoted_price'    => '1500.00',
                    'quoted_currency' => 'ngn',
                    'created_at'      => now()->toIso8601String(),
                    'expires_at'      => now()->addSeconds(30)->toIso8601String(),
                ],
            ], 200),
            'https://quidax.test/api/v1/users/me/wallets/*' => Http::response([
                'status' => 'success',
                'data'   => ['balance' => '5000000.00'],
            ], 200),
            // Deterministic 422 rejection on Buy withdrawal
            'https://quidax.test/api/v1/users/me/withdraws' => Http::response([
                'status'  => 'error',
                'message' => 'Validation failed: Minimum withdrawal not met',
            ], 422),
            // Ambiguous 504 timeout on Swap confirm
            'https://quidax.test/api/v1/users/me/swap_quotation/quote_4xx_001/confirm' => Http::response([
                'message' => 'Gateway Timeout',
            ], 504),
        ]);

        // 1. Buy 422 -> MUST immediately refund NGN back to 300,000
        $quote = $this->postJson('/api/crypto/conversion/prices', [
            'from_currency' => 'ngn',
            'to_currency'   => 'usdt',
            'amount'        => 50000,
            'network'       => 'trc20',
        ])->assertStatus(200)->json();

        $this->withHeaders(['Idempotency-Key' => 'mysql-buy-422'])->postJson('/api/crypto/buy/platform', [
            'service_id'                 => 'usdt',
            'user_pays_fiat_total'       => $quote['user_pays_fiat_total'],
            'net_fiat_sent_to_quidax'    => $quote['net_fiat_sent_to_quidax'],
            'your_platform_profit_fiat'  => $quote['your_platform_profit_fiat'],
            'total_crypto_user_receives' => $quote['total_crypto_user_receives'],
            'currency'                   => 'NGN',
            'swap_id'                    => $quote['swap_id'],
            'network_gas_fee_fiat'       => $quote['network_gas_fee_fiat'],
            'network_gas_fee_crypto'     => $quote['network_gas_fee_crypto'],
        ])->assertStatus(400);

        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '300000.00000000', 8));

        // 2. Instant Swap 504 -> MUST keep NGN debited (250,000) & processing, then swap_transaction.failed refunds to 300,000
        $this->postJson('/api/crypto/swap/quote', [
            'from_currency' => 'ngn',
            'to_currency'   => 'usdt',
            'from_amount'   => '50000',
        ])->assertStatus(200);

        $this->postJson('/api/crypto/swap/execute', [
            'swap_id' => 'quote_4xx_001',
        ])->assertStatus(200)->assertJsonPath('data.status', 'processing');

        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '250000.00000000', 8));

        $this->postSignedWebhook([
            'event' => 'swap_transaction.failed',
            'data'  => [
                'id'            => 'quote_4xx_001',
                'from_currency' => 'ngn',
                'to_currency'   => 'usdt',
                'status'        => 'failed',
            ],
        ])->assertStatus(200)->assertJson(['status' => 'success']);

        $this->assertSame(0, bccomp((string) $ctx['fiatWallet']->fresh()->amount, '300000.00000000', 8));
    }
}
