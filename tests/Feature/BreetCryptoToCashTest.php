<?php

namespace Tests\Feature;

use App\Events\CryptoBankPayoutRequested;
use App\Models\CryptoDepositIntent;
use App\Models\CryptoToCashDepositAddress;
use App\Models\Settings;
use App\Models\TransactionLog;
use App\Models\UnallocatedCryptoDeposit;
use App\Models\User;
use App\Models\UserCryptoSetting;
use App\Models\Wallet;
use App\Notifications\CryptoToCashNotification;
use App\Services\BreetService;
use App\Services\CryptoVendingService;
use App\Services\SogoAfricaService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BreetCryptoToCashTest extends TestCase
{
    private const BREET_WEBHOOK_URL = '/api/webhook/breet';
    private const SOGO_WEBHOOK_URL  = '/api/webhook/sogo';
    private const ALLOWED_IP        = '46.101.201.155';
    private const WEBHOOK_SECRET    = 'test-breet-webhook-secret-123';

    protected function setUp(): void
    {
        parent::setUp();

        // Run all tests on an isolated in-memory SQLite database (never touch live/dev DB)
        config([
            'database.default'                       => 'sqlite',
            'database.connections.sqlite.database'   => ':memory:',
            'services.breet.base_url'                => 'https://api.breet.io/v1/',
            'services.breet.app_id'                  => 'test-app-id',
            'services.breet.app_secret'              => 'test-app-secret',
            'services.breet.env'                     => 'sandbox',
            'services.breet.webhook_secret'          => self::WEBHOOK_SECRET,
            'services.breet.webhook_verify_ip'       => true,
            'services.breet.webhook_allowed_ips'     => [self::ALLOWED_IP],
            'services.breet.webhook_verify_via_api'  => false,
        ]);

        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createSchema();

        Notification::fake();
        Event::fake([CryptoBankPayoutRequested::class]);
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->default('Test');
            $table->string('last_name')->default('User');
            $table->string('email')->unique();
            $table->string('password')->default('secret');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->decimal('amount', 20, 2)->default(0);
            $table->decimal('locked_amount', 20, 2)->default(0);
            $table->string('status')->default('active');
            $table->boolean('has_exceeded_limit')->default(false);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('user_crypto_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('settlement_destination')->default('wallet');
            $table->string('bank_code')->nullable();
            $table->string('bank_name')->nullable();
            $table->string('account_number')->nullable();
            $table->string('account_name')->nullable();
            $table->timestamps();
        });

        Schema::create('crypto_to_cash_deposit_address', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('provider', 32)->default('sogo');
            $table->string('provider_wallet_id', 100)->nullable();
            $table->string('provider_asset_id', 64)->nullable();
            $table->string('asset', 20);
            $table->string('network', 30)->nullable();
            $table->string('address');
            $table->string('destination_tag')->nullable();
            $table->string('label', 100)->nullable();
            $table->uuid('idempotency_key')->unique();
            $table->boolean('is_active')->default(true);
            $table->json('raw_response')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'user_id', 'asset', 'network'], 'uq_crypto_deposit_addr_provider_user_asset_net');
        });

        Schema::create('crypto_deposit_intents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('asset', 20);
            $table->string('network', 30);
            $table->decimal('expected_amount', 24, 8);
            $table->string('status')->default('open');
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('unallocated_crypto_deposits', function (Blueprint $table) {
            $table->id();
            $table->string('event_id')->unique();
            $table->string('deposit_tx_hash');
            $table->string('asset', 20);
            $table->string('network', 30);
            $table->decimal('crypto_amount', 24, 8);
            $table->decimal('ngn_amount', 20, 2);
            $table->string('reason');
            $table->json('raw_payload')->nullable();
            $table->string('status')->default('pending_review');
            $table->unsignedBigInteger('resolved_by_user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('transaction_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('wallet_id')->nullable();
            $table->string('transaction_reference')->nullable();
            $table->string('vtpass_transaction_id')->nullable();
            $table->string('type')->nullable();
            $table->string('category')->nullable();
            $table->string('image')->nullable();
            $table->string('service_type')->nullable();
            $table->decimal('amount', 20, 2)->default(0);
            $table->decimal('charges', 20, 2)->default(0);
            $table->decimal('amount_before', 20, 2)->nullable();
            $table->decimal('amount_after', 20, 2)->nullable();
            $table->string('status')->default('pending');
            $table->string('provider')->nullable();
            $table->string('channel')->nullable();
            $table->string('currency')->default('NGN');
            $table->string('tx_hash')->nullable();
            $table->string('network')->nullable();
            $table->text('description')->nullable();
            $table->json('provider_response')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 32);
            $table->string('event_key', 191);
            $table->string('event_type', 64);
            $table->string('reference', 191)->nullable();
            $table->string('request_id', 191)->nullable();
            $table->longText('payload');
            $table->string('status', 32)->default('received');
            $table->string('result', 64)->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'event_key'], 'uq_pwe_provider_event_key');
        });

        Schema::create('sugo_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 191)->unique();
            $table->string('event_type', 64);
            $table->longText('payload');
            $table->string('status', 32)->default('received');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamps();
        });
    }

    private function createUserWithWallet(string $balance = '1000.00'): array
    {
        $user = User::forceCreate([
            'first_name' => 'Jane',
            'last_name'  => 'Doe',
            'email'      => Str::uuid() . '@example.com',
            'password'   => bcrypt('password'),
        ]);

        $wallet = Wallet::forceCreate([
            'user_id' => $user->id,
            'amount'  => $balance,
            'status'  => 'active',
        ]);

        return [$user, $wallet];
    }

    private function sendBreetWebhook(array $payload, array $headers = [], ?string $ip = self::ALLOWED_IP)
    {
        $defaultHeaders = [
            'x-webhook-secret' => self::WEBHOOK_SECRET,
        ];

        $mergedHeaders = array_merge($defaultHeaders, $headers);
        $server        = ['REMOTE_ADDR' => $ip ?? self::ALLOWED_IP];

        foreach ($mergedHeaders as $key => $value) {
            if ($value === null) {
                continue;
            }
            $server['HTTP_' . strtoupper(str_replace('-', '_', $key))] = $value;
        }
        $server['CONTENT_TYPE'] = 'application/json';
        $server['HTTP_ACCEPT']  = 'application/json';

        return $this->call('POST', self::BREET_WEBHOOK_URL, [], [], [], $server, json_encode($payload));
    }

    /* =====================================================================
     |  1. PROVIDER SELECTION, DEFAULT FALLBACK & LAZY RESOLUTION
     * ===================================================================== */

    public function test_defaults_to_sogo_africa_when_setting_is_unset_or_invalid(): void
    {
        $vending = new CryptoVendingService();
        $this->assertSame('sugo_africa', $vending->preferredCryptoProvider());

        Settings::set('crypto_to_cash_provider', 'nonexistent_provider');
        $this->assertSame('sugo_africa', $vending->preferredCryptoProvider());

        Settings::set('crypto_to_cash_provider', 'sogo');
        $this->assertSame('sugo_africa', $vending->preferredCryptoProvider());

        Settings::set('crypto_to_cash_provider', 'breet');
        $this->assertSame('breet', $vending->preferredCryptoProvider());
    }

    public function test_lazy_resolution_instantiates_only_the_selected_provider(): void
    {
        $sogoResolved  = false;
        $breetResolved = false;

        $this->app->bind(SogoAfricaService::class, function () use (&$sogoResolved) {
            $sogoResolved = true;
            return new class extends SogoAfricaService {
                public function __construct() {}
                public function getCryptoAssets(): array
                {
                    return ['statusCode' => 200, 'message' => 'Sogo assets', 'data' => [['asset' => 'usdt']]];
                }
            };
        });

        $this->app->bind(BreetService::class, function () use (&$breetResolved) {
            $breetResolved = true;
            return new class extends BreetService {
                public function __construct() {}
                public function getCryptoAssets(): array
                {
                    return ['statusCode' => 200, 'message' => 'Breet assets', 'data' => [['asset' => 'btc']]];
                }
            };
        });

        // Constructing CryptoVendingService must instantiate NEITHER provider
        $vending = new CryptoVendingService();
        $this->assertFalse($sogoResolved);
        $this->assertFalse($breetResolved);

        // Select Breet -> only Breet is instantiated
        Settings::set('crypto_to_cash_provider', 'breet');
        $res = $vending->getCryptoAssets();
        $this->assertTrue($breetResolved);
        $this->assertFalse($sogoResolved);
        $this->assertSame('Breet assets', $res['message']);

        // Switch back to Sogo -> Sogo is instantiated
        $breetResolved = false;
        Settings::set('crypto_to_cash_provider', 'sugo_africa');
        $res2 = $vending->getCryptoAssets();
        $this->assertTrue($sogoResolved);
        $this->assertFalse($breetResolved);
        $this->assertSame('Sogo assets', $res2['message']);
    }

    public function test_active_provider_endpoint_reflects_current_crypto_to_cash_provider(): void
    {
        [$user] = $this->createUserWithWallet();
        Sanctum::actingAs($user);

        // Default is sugo_africa
        $this->getJson('/api/crypto/active-provider')
            ->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data'   => [
                    'provider'               => 'sugo_africa',
                    'uses_deposit_intent'    => true,
                    'uses_permanent_address' => false,
                ],
            ]);

        // Switch to breet -> endpoint reflects breet immediately
        Settings::set('crypto_to_cash_provider', 'breet');

        $this->getJson('/api/crypto/active-provider')
            ->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data'   => [
                    'provider'               => 'breet',
                    'uses_deposit_intent'    => false,
                    'uses_permanent_address' => true,
                ],
            ]);

        // Verify /api/crypto/platform/rate returns both percentage fee and admin dollar_conversion_rate
        Settings::set('crypto_to_cash_percentage', '1.50');
        Settings::set('dollar_conversion_rate', '1625');

        $this->getJson('/api/crypto/platform/rate')
            ->assertStatus(200)
            ->assertJson([
                'status' => true,
                'data'   => [
                    'crypto_to_cash_percentage' => '1.50',
                    'dollar_rate'               => 1625,
                ],
            ]);
    }

    /* =====================================================================
     |  2. API RESPONSE COMPATIBILITY & NORMALIZATION
     * ===================================================================== */

    public function test_get_assets_normalizes_breet_response_and_hides_raw_envelope(): void
    {
        [$user] = $this->createUserWithWallet();
        Sanctum::actingAs($user);
        Settings::set('crypto_to_cash_provider', 'breet');

        Http::fake([
            'https://api.breet.io/v1/trades/assets*' => Http::response([
                'success' => true,
                'message' => 'assets retrieved successfully',
                'data'    => [
                    [
                        'id'            => '67063f653b4a1f6c7a60ec58',
                        'name'          => 'USDT (Tron)',
                        'identifier'    => 'USDT_TRX_TEST2',
                        'symbol'        => 'USDT',
                        'type'          => 'TRC20',
                        'network'       => 'Tron',
                        'confirmations' => 19,
                        'isActive'      => true,
                        'minimum'       => 5,
                        'flagFeeUSD'    => 3,
                        'rate'          => ['NGN' => 1600, 'GHS' => 15.5],
                    ],
                    [
                        'id'            => '67063f653b4a1f6c7a60ec59',
                        'name'          => 'USDT (ERC20)',
                        'identifier'    => 'USDT_ETH_TEST5_WFZR',
                        'symbol'        => 'USDT',
                        'type'          => 'ERC20',
                        'network'       => 'Ethereum',
                        'confirmations' => 12,
                        'isActive'      => true,
                        'minimum'       => 5,
                        'flagFeeUSD'    => 3,
                        'rate'          => ['NGN' => 1600, 'GHS' => 15.5],
                    ],
                    [
                        'id'            => '67063f653b4a1f6c7a60ec53',
                        'name'          => 'Bitcoin Test',
                        'identifier'    => 'BTC_TEST',
                        'symbol'        => 'BTC',
                        'type'          => 'BASE_ASSET',
                        'network'       => 'Bitcoin',
                        'confirmations' => 3,
                        'isActive'      => true,
                        'minimum'       => 5,
                        'flagFeeUSD'    => 2,
                        'rate'          => ['NGN' => 1600, 'GHS' => 15.5],
                    ],
                    [
                        'id'         => '67063f653b4a1f6c7a60ec54',
                        'name'       => 'Dogecoin Test',
                        'identifier' => 'DOGE_TEST',
                        'symbol'     => 'DOGE',
                        'isActive'   => false,
                        'minimum'    => 5,
                        'flagFeeUSD' => 2,
                    ],
                ],
                'meta'    => ['total' => 4],
                'summary' => [],
                'stats'   => [],
            ], 200),
        ]);

        $response = $this->getJson('/api/crypto/available/networks');
        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonMissingPath('data.meta')
            ->assertJsonMissingPath('data.summary');

        $data = $response->json('data');
        $this->assertCount(2, $data); // DOGE excluded because isActive=false
        $this->assertSame('usdt', $data[0]['symbol']);
        $this->assertSame('Tether', $data[0]['name']);
        $this->assertSame(['trc20', 'erc20'], $data[0]['networks']);
        $this->assertSame('trc20', $data[0]['default_network']);
        $this->assertSame(5, $data[0]['min_deposit_usd']);
        $this->assertFalse($data[0]['min_fee_enabled']);
        $this->assertNull($data[0]['min_fee_ngn']);
        $this->assertArrayHasKey('logo_url', $data[0]);
        $this->assertArrayHasKey('fee_tiers', $data[0]);
        $this->assertSame('btc', $data[1]['symbol']);
        $this->assertSame('Bitcoin', $data[1]['name']);
        $this->assertSame(['bitcoin'], $data[1]['networks']);
        $this->assertSame('bitcoin', $data[1]['default_network']);

        // Verify parseUserIdFromLabel handles both raw "user-{id}" and Breet's "Partner_<id>_user-{id}" prefix
        $breetService = app(BreetService::class);
        $this->assertSame(1, $breetService->parseUserIdFromLabel('user-1'));
        $this->assertSame(1, $breetService->parseUserIdFromLabel('Partner_B-4C1HHSM5_user-1'));
        $this->assertSame(42, $breetService->parseUserIdFromLabel('Partner_B-4C1HHSM5_user-42'));
        $this->assertNull($breetService->parseUserIdFromLabel('Partner_B-4C1HHSM5_superuser-1'));
        $this->assertNull($breetService->parseUserIdFromLabel('Partner_B-4C1HHSM5_user-1-extra'));
    }

    public function test_get_rate_uses_breet_rate_calculator_and_normalizes_response(): void
    {
        [$user] = $this->createUserWithWallet();
        Sanctum::actingAs($user);
        Settings::set('crypto_to_cash_provider', 'breet');
        Settings::set('crypto_to_cash_percentage', '2.00');

        Http::fake([
            'https://api.breet.io/v1/trades/assets*' => Http::response([
                'success' => true,
                'data'    => [
                    [
                        'id'         => '67063f653b4a1f6c7a60ec57',
                        'name'       => 'Solana Test',
                        'identifier' => 'SOL_TEST',
                        'symbol'     => 'SOL',
                        'network'    => 'Solana',
                        'minimum'    => 5,
                    ],
                ],
            ], 200),
            'https://api.breet.io/v1/trades/sell/rate-calculator/67063f653b4a1f6c7a60ec57' => Http::response([
                'success' => true,
                'message' => 'data fetched',
                'data'    => [
                    'NGNAmount'    => 1600,
                    'GHSAmount'    => 15.5,
                    'rate'         => 1600,
                    'cryptoAmount' => 0.01, // 0.01 SOL = 1 USD => 1 SOL = 100 USD = 160,000 NGN
                ],
            ], 200),
        ]);

        // 2 SOL = 200 USD = 320,000 NGN gross; 2% fee = 6,400 NGN; net = 313,600 NGN
        $this->getJson('/api/crypto/assets/sol/rate?amount=2')
            ->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.asset', 'sol')
            ->assertJsonPath('data.crypto_amount', '2')
            ->assertJsonPath('data.rate', '160000')
            ->assertJsonPath('data.usd_ngn_rate', 1600)
            ->assertJsonPath('data.estimated_ngn', 320000)
            ->assertJsonPath('data.fee_rate', 0.02)
            ->assertJsonPath('data.fee_percent', 2)
            ->assertJsonPath('data.fee_ngn', 6400)
            ->assertJsonPath('data.user_receives_ngn', 313600);
    }

    public function test_simulate_test_deposit_calls_breet_mock_trade_in_sandbox(): void
    {
        [$user] = $this->createUserWithWallet();
        Sanctum::actingAs($user);
        Settings::set('crypto_to_cash_provider', 'breet');

        CryptoToCashDepositAddress::create([
            'user_id'           => $user->id,
            'provider'          => 'breet',
            'provider_asset_id' => 'USDT_TRX_TEST2',
            'asset'             => 'usdt',
            'network'           => 'trc20',
            'address'           => 'TV8dNYYBgL3xLbQcJLMBNavY4gYNqPF8Jv',
            'label'             => "user-{$user->id}",
            'idempotency_key'   => Str::uuid()->toString(),
            'is_active'         => true,
        ]);

        Http::fake([
            'https://api.breet.io/v1/trades/sell/mock-trade' => Http::response([
                'success' => true,
                'message' => 'mock trade initiated',
                'data'    => [],
            ], 200),
        ]);

        $this->postJson('/api/crypto/test-deposit', [
            'asset'          => 'usdt',
            'network'        => 'trc20',
            'crypto_amount'  => 50,
            'test_reference' => 'mockref0001',
        ])->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.wallet_address', 'TV8dNYYBgL3xLbQcJLMBNavY4gYNqPF8Jv')
            ->assertJsonPath('data.amount_in_usd', 50);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.breet.io/v1/trades/sell/mock-trade'
                && $request['walletAddress'] === 'TV8dNYYBgL3xLbQcJLMBNavY4gYNqPF8Jv'
                && $request['asset'] === 'USDT_TRX_TEST2'
                && $request['cryptoReceived'] == 50
                && $request['amountInUSD'] == 50
                && $request['reference'] === 'mockref0001';
        });
    }

    /* =====================================================================
     |  3. BREET DEPOSIT ADDRESSES: USER ISOLATION, REUSE, OWNERSHIP, CONCURRENCY
     * ===================================================================== */

    public function test_breet_generates_unique_per_user_addresses_reuses_them_and_preserves_sogo_addresses(): void
    {
        [$user1] = $this->createUserWithWallet();
        [$user2] = $this->createUserWithWallet();

        // Pre-existing Sogo address for user1 must remain untouched when switching to Breet
        $sogoAddress = CryptoToCashDepositAddress::create([
            'user_id'         => $user1->id,
            'provider'        => 'sogo',
            'asset'           => 'usdt',
            'network'         => 'trc20',
            'address'         => 'TSogoExistingAddress1111111111111',
            'idempotency_key' => Str::uuid()->toString(),
            'is_active'       => true,
        ]);

        Settings::set('crypto_to_cash_provider', 'breet');

        Http::fake([
            'https://api.breet.io/v1/trades/assets*' => Http::response([
                'success' => true,
                'data'    => [
                    ['id' => '67063f653b4a1f6c7a60ec58', 'identifier' => 'USDT_TRX_TEST2', 'symbol' => 'USDT', 'type' => 'TRC20', 'network' => 'Tron'],
                ],
            ], 200),
            'https://api.breet.io/v1/trades/sell/assets/67063f653b4a1f6c7a60ec58/generate-address' => Http::sequence()
                ->push(['success' => true, 'data' => ['id' => 'bw_1', 'address' => 'TBreetUser1Address1111111111111']], 201)
                ->push(['success' => true, 'data' => ['id' => 'bw_2', 'address' => 'TBreetUser2Address2222222222222']], 201),
        ]);

        // User 1 generates Breet address
        Sanctum::actingAs($user1);
        $res1 = $this->postJson('/api/crypto/generate/address', ['asset' => 'usdt', 'network' => 'trc20']);
        $res1->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.asset', 'usdt')
            ->assertJsonPath('data.network', 'trc20')
            ->assertJsonPath('data.address', 'TBreetUser1Address1111111111111')
            ->assertJsonPath('data.is_active', true);

        // User 1 calls again -> must reuse persisted address without hitting Breet API again
        $res1Repeat = $this->postJson('/api/crypto/generate/address', ['asset' => 'usdt', 'network' => 'trc20']);
        $res1Repeat->assertStatus(200)
            ->assertJsonPath('data.address', 'TBreetUser1Address1111111111111');

        $this->postJson('/api/crypto/sell/deposit', ['asset' => 'usdt', 'network' => 'trc20', 'amount' => '20'])
            ->assertOk()
            ->assertJsonPath('data.address_details.address', 'TBreetUser1Address1111111111111')
            ->assertJsonPath('data.network', 'trc20')
            ->assertJsonPath('data.expires_at', null);

        // User 2 gets their own separate Breet address
        Sanctum::actingAs($user2);
        $res2 = $this->postJson('/api/crypto/generate/address', ['asset' => 'usdt', 'network' => 'trc20']);
        $res2->assertStatus(200)
            ->assertJsonPath('data.address', 'TBreetUser2Address2222222222222');

        // 2 calls to generate-address (user1 + user2), 0 on repeat
        Http::assertSentCount(4); // 2 GET /trades/assets + 2 POST generate-address

        // Switching back to Sogo still returns User 1's existing Sogo address!
        Settings::set('crypto_to_cash_provider', 'sugo_africa');
        Sanctum::actingAs($user1);
        $resSogo = $this->postJson('/api/crypto/generate/address', ['asset' => 'usdt', 'network' => 'trc20']);
        $resSogo->assertStatus(200)
            ->assertJsonPath('data.address', $sogoAddress->address);
    }

    public function test_breet_rejects_cross_user_address_exposure(): void
    {
        [$user1] = $this->createUserWithWallet();
        [$user2] = $this->createUserWithWallet();
        Settings::set('crypto_to_cash_provider', 'breet');

        CryptoToCashDepositAddress::create([
            'user_id'         => $user1->id,
            'provider'        => 'breet',
            'asset'           => 'usdt',
            'network'         => 'trc20',
            'address'         => 'TBreetSharedCollisionAddr11111111',
            'label'           => "user-{$user1->id}",
            'idempotency_key' => Str::uuid()->toString(),
            'is_active'       => true,
        ]);

        // Simulate Breet erroneously returning user1's address for user2
        Http::fake([
            'https://api.breet.io/v1/trades/assets*' => Http::response([
                'success' => true,
                'data'    => [
                    ['id' => '67063f653b4a1f6c7a60ec58', 'identifier' => 'USDT_TRX_TEST2', 'symbol' => 'USDT', 'type' => 'TRC20', 'network' => 'Tron'],
                ],
            ], 200),
            'https://api.breet.io/v1/trades/sell/assets/67063f653b4a1f6c7a60ec58/generate-address' => Http::response([
                'success' => true,
                'data'    => ['id' => 'bw_dup', 'address' => 'TBreetSharedCollisionAddr11111111'],
            ], 201),
        ]);

        Sanctum::actingAs($user2);
        $this->postJson('/api/crypto/generate/address', ['asset' => 'usdt', 'network' => 'trc20'])
            ->assertStatus(409)
            ->assertJsonPath('status', false);

        // User2 must NOT have a DB record pointing to user1's address
        $this->assertFalse(
            CryptoToCashDepositAddress::where('provider', 'breet')->where('user_id', $user2->id)->exists()
        );
    }

    public function test_deposit_intent_is_rejected_when_breet_is_active_without_generating_address(): void
    {
        [$user] = $this->createUserWithWallet();
        Settings::set('crypto_to_cash_provider', 'breet');
        Http::fake();

        Sanctum::actingAs($user);
        $this->postJson('/api/crypto/deposit-intent', ['asset' => 'usdt', 'network' => 'trc20', 'amount' => 50])
            ->assertStatus(422)
            ->assertJsonPath('status', false);

        Http::assertNothingSent();
        $this->assertSame(0, CryptoDepositIntent::count());
        $this->assertSame(0, CryptoToCashDepositAddress::where('provider', 'breet')->count());
    }

    public function test_concurrent_address_generation_lock_prevents_duplicate_records(): void
    {
        [$user] = $this->createUserWithWallet();
        $service = app(BreetService::class);

        Http::fake([
            'https://api.breet.io/v1/trades/assets*' => Http::response([
                'success' => true,
                'data'    => [
                    ['id' => '67063f653b4a1f6c7a60ec53', 'identifier' => 'BTC_TEST', 'symbol' => 'BTC', 'network' => 'Bitcoin'],
                ],
            ], 200),
            'https://api.breet.io/v1/trades/sell/assets/67063f653b4a1f6c7a60ec53/generate-address' => Http::response([
                'success' => true,
                'data'    => ['id' => 'bw_btc_1', 'address' => 'tb1qconcurrenttestaddress111111'],
            ], 201),
        ]);

        // First call creates the record; second call inside same process hits reuse check & unique constraint
        $addr1 = $service->generateDepositAddress('btc', 'bitcoin', $user->id);
        $addr2 = $service->generateDepositAddress('btc', 'bitcoin', $user->id);

        $this->assertSame($addr1->id, $addr2->id);
        $this->assertSame(1, CryptoToCashDepositAddress::where('provider', 'breet')->where('user_id', $user->id)->count());
        Http::assertSentCount(2); // 1 GET /trades/assets + 1 POST generate-address; 0 on second call
    }

    /* =====================================================================
     |  4. BREET WEBHOOK AUTHENTICATION (IP + SECRET)
     * ===================================================================== */

    public function test_breet_webhook_rejects_untrusted_ip_and_invalid_or_missing_secret(): void
    {
        $payload = [
            'id'    => 'trade_auth_1',
            'event' => 'trade.pending',
        ];

        // Wrong IP -> 401
        $this->sendBreetWebhook($payload, [], '192.168.1.99')->assertStatus(401);

        // Missing secret header -> 401
        $this->sendBreetWebhook($payload, ['x-webhook-secret' => null])->assertStatus(401);

        // Wrong secret header -> 401
        $this->sendBreetWebhook($payload, ['x-webhook-secret' => 'wrong-secret'])->assertStatus(401);

        // Unconfigured secret fails closed -> 401
        config(['services.breet.webhook_secret' => '']);
        $this->sendBreetWebhook($payload)->assertStatus(401);

        $this->assertSame(0, DB::table('payment_webhook_events')->count());
    }

    /* =====================================================================
     |  5. BREET WEBHOOK LIFECYCLE, CONVERSION, REPLAY & DUPLICATE PREVENTION
     * ===================================================================== */

    public function test_breet_trade_completed_usd_credits_wallet_once_with_fee_and_blocks_replays(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('1000.00');
        Settings::set('crypto_to_cash_percentage', '1.00'); // 1% platform fee

        CryptoToCashDepositAddress::create([
            'user_id'         => $user->id,
            'provider'        => 'breet',
            'asset'           => 'usdt',
            'network'         => 'trc20',
            'address'         => 'TBreetCreditUser111111111111111',
            'label'           => "user-{$user->id}",
            'idempotency_key' => Str::uuid()->toString(),
            'is_active'       => true,
        ]);

        $payload = [
            'id'                     => '692f91aa729255932afe9078',
            'event'                  => 'trade.completed',
            'eventId'                => 'evt-uuid-001',
            'eventTime'              => '2026-12-07T12:00:00.000Z',
            'asset'                  => 'USDT_TRX_TEST2',
            'cryptoAmount'           => 100,
            'amountInUSD'            => 100,
            'amountCredited'         => 99, // net USD after Breet's fee
            'currency'               => 'USD',
            'rate'                   => 1600,
            'destinationAddress'     => 'TBreetCreditUser111111111111111',
            'destinationDescription' => "user-{$user->id}",
            'txHash'                 => 'txhash_breet_001',
            'status'                 => 'completed',
            'subStatus'              => 'completed',
            'confirmations'          => 12,
        ];

        // 99 USD * 1600 = 158,400.00 NGN gross; 1% fee = 1,584.00 NGN; net = 156,816.00 NGN
        $this->sendBreetWebhook($payload)->assertStatus(200)->assertJsonPath('status', 'success');

        $wallet->refresh();
        $this->assertSame('157816.00', bcadd((string) $wallet->amount, '0', 2));

        $tx = TransactionLog::where('provider', 'breet')->where('transaction_reference', '692f91aa729255932afe9078')->firstOrFail();
        $this->assertSame('successful', $tx->status);
        $this->assertSame('156816.00', bcadd((string) $tx->amount, '0', 2));
        $this->assertSame('1584.00', bcadd((string) $tx->charges, '0', 2));
        $this->assertSame('1000.00', bcadd((string) $tx->amount_before, '0', 2));
        $this->assertSame('157816.00', bcadd((string) $tx->amount_after, '0', 2));
        Notification::assertSentTo($user, CryptoToCashNotification::class);

        // Exact replay (same eventId) -> duplicate_ignored, no double credit
        $this->sendBreetWebhook($payload)->assertStatus(200)->assertJsonPath('status', 'duplicate_ignored');

        // Replay with a DIFFERENT eventId for the same trade id -> still duplicate_ignored, no double credit
        $mutatedEventId = array_merge($payload, ['eventId' => 'evt-uuid-002-mutated']);
        $this->sendBreetWebhook($mutatedEventId)->assertStatus(200)->assertJsonPath('status', 'duplicate_ignored');

        // Late out-of-order trade.pending -> stale_ignored, does not alter terminal status or balance
        $latePending = array_merge($payload, ['event' => 'trade.pending', 'eventId' => 'evt-uuid-003-late', 'status' => 'pending']);
        $this->sendBreetWebhook($latePending)->assertStatus(200)->assertJsonPath('status', 'stale_ignored');

        $wallet->refresh();
        $this->assertSame('157816.00', bcadd((string) $wallet->amount, '0', 2));
        $this->assertSame(1, TransactionLog::where('provider', 'breet')->count());
    }

    public function test_breet_ngn_currency_and_auto_settlement_do_not_double_convert(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('0.00');
        Settings::set('crypto_to_cash_percentage', '0.00');

        CryptoToCashDepositAddress::create([
            'user_id'         => $user->id,
            'provider'        => 'breet',
            'asset'           => 'btc',
            'network'         => 'bitcoin',
            'address'         => 'tb1qngnsettlementtest1111111111',
            'label'           => "user-{$user->id}",
            'idempotency_key' => Str::uuid()->toString(),
            'is_active'       => true,
        ]);

        // Currency is already NGN -> must credit 150000.00, NOT 150000 * 1600!
        $ngnPayload = [
            'id'                     => 'trade_ngn_001',
            'event'                  => 'trade.completed',
            'eventId'                => 'evt-ngn-001',
            'asset'                  => 'BTC_TEST',
            'cryptoAmount'           => 0.002,
            'amountInUSD'            => 100,
            'amountCredited'         => 150000,
            'currency'               => 'NGN',
            'rate'                   => 1600,
            'destinationAddress'     => 'tb1qngnsettlementtest1111111111',
            'destinationDescription' => "user-{$user->id}",
            'txHash'                 => 'txhash_ngn_001',
            'status'                 => 'completed',
        ];

        $this->sendBreetWebhook($ngnPayload)->assertStatus(200)->assertJsonPath('status', 'success');
        $this->assertSame('150000.00', bcadd((string) $wallet->fresh()->amount, '0', 2));
    }

    public function test_pending_flagged_and_deleted_events_never_credit_wallet(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('500.00');

        CryptoToCashDepositAddress::create([
            'user_id'         => $user->id,
            'provider'        => 'breet',
            'asset'           => 'sol',
            'network'         => 'solana',
            'address'         => 'SolTestAddr11111111111111111111111',
            'label'           => "user-{$user->id}",
            'idempotency_key' => Str::uuid()->toString(),
            'is_active'       => true,
        ]);

        $base = [
            'id'                     => 'trade_fail_001',
            'asset'                  => 'SOL_TEST',
            'cryptoAmount'           => 0.05,
            'amountInUSD'            => 3,
            'rate'                   => 1600,
            'destinationAddress'     => 'SolTestAddr11111111111111111111111',
            'destinationDescription' => "user-{$user->id}",
            'txHash'                 => 'txhash_fail_001',
        ];

        $this->sendBreetWebhook(array_merge($base, ['event' => 'trade.pending', 'eventId' => 'evt-f-1', 'status' => 'pending']))
            ->assertStatus(200)->assertJsonPath('status', 'pending_acknowledged');

        $this->sendBreetWebhook(array_merge($base, ['event' => 'trade.flagged', 'eventId' => 'evt-f-2', 'status' => 'flagged', 'subStatus' => 'flagged', 'balanceRemaining' => 2]))
            ->assertStatus(200)->assertJsonPath('status', 'flagged_acknowledged');

        $this->sendBreetWebhook(array_merge($base, ['event' => 'trade.deleted', 'eventId' => 'evt-f-3', 'status' => 'deleted', 'reason' => 'failed_on_chain']))
            ->assertStatus(200)->assertJsonPath('status', 'deleted_acknowledged');

        $this->assertSame('500.00', bcadd((string) $wallet->fresh()->amount, '0', 2));
        $this->assertSame(0, TransactionLog::where('provider', 'breet')->where('type', 'credit')->where('status', 'successful')->count());
        $this->assertSame('failed', TransactionLog::where('provider', 'breet')->where('transaction_reference', 'trade_fail_001')->value('status'));
    }

    public function test_breet_external_bank_auto_settlement_end_to_end_and_no_double_payout(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('100.00');
        Settings::set('crypto_to_cash_provider', 'breet');

        UserCryptoSetting::create([
            'user_id'                => $user->id,
            'settlement_destination' => 'external_bank',
            'bank_code'              => '058',
            'bank_name'              => 'GTBank',
            'account_number'         => '0123456789',
            'account_name'           => 'Jane Doe',
        ]);

        Http::fake([
            'https://api.breet.io/v1/trades/assets*' => Http::response([
                'success' => true,
                'data'    => [
                    ['id' => '67063f653b4a1f6c7a60ec58', 'identifier' => 'USDT_TRX_TEST2', 'symbol' => 'USDT', 'type' => 'TRC20', 'network' => 'Tron'],
                ],
            ], 200),
            'https://api.breet.io/v1/payments/banks*' => Http::response([
                'success' => true,
                'data'    => [
                    ['id' => '15', 'name' => 'Guaranty Trust Bank', 'slug' => 'guaranty-trust-bank', 'currency' => 'NGN', 'type' => 'nuban'],
                ],
            ], 200),
            'https://api.breet.io/v1/trades/sell/assets/67063f653b4a1f6c7a60ec58/generate-address' => Http::response([
                'success' => true,
                'data'    => ['id' => 'bw_auto_1', 'address' => 'TBreetBankPayoutAddr11111111111'],
            ], 201),
        ]);

        // 1. Generating address passes bankId='15', accountNumber, autoSettlement=true to Breet
        Sanctum::actingAs($user);
        $this->postJson('/api/crypto/generate/address', ['asset' => 'usdt', 'network' => 'trc20'])
            ->assertStatus(200)
            ->assertJsonPath('data.address', 'TBreetBankPayoutAddr11111111111');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.breet.io/v1/trades/sell/assets/67063f653b4a1f6c7a60ec58/generate-address'
                && $request['bankId'] === '15'
                && $request['accountNumber'] === '0123456789'
                && $request['autoSettlement'] === true;
        });

        // 2. trade.completed with amountSettled records pending breet_auto_settlement without crediting wallet or dispatching ReonCash bank payout
        $tradePayload = [
            'id'                     => 'trade_bank_001',
            'event'                  => 'trade.completed',
            'eventId'                => 'evt-bank-001',
            'asset'                  => 'USDT_TRX_TEST2',
            'cryptoAmount'           => 50,
            'amountInUSD'            => 50,
            'amountCredited'         => 50,
            'amountSettled'          => 78000,
            'markupPercent'          => 2.5,
            'markupAmount'           => 2000,
            'currency'               => 'NGN',
            'rate'                   => 1600,
            'destinationAddress'     => 'TBreetBankPayoutAddr11111111111',
            'destinationDescription' => "user-{$user->id}",
            'txHash'                 => 'txhash_bank_001',
            'status'                 => 'completed',
        ];

        $this->sendBreetWebhook($tradePayload)->assertStatus(200)->assertJsonPath('status', 'success');

        $this->assertSame('100.00', bcadd((string) $wallet->fresh()->amount, '0', 2));
        Event::assertNotDispatched(CryptoBankPayoutRequested::class);

        $tx = TransactionLog::where('provider', 'breet')->where('transaction_reference', 'trade_bank_001')->firstOrFail();
        $this->assertSame('breet_auto_settlement', $tx->channel);
        $this->assertSame('pending', $tx->status);
        $this->assertSame('78000.00', bcadd((string) $tx->amount, '0', 2));
        $this->assertNotEmpty($tx->image);
        $this->assertStringContainsString('nigerianbanks.xyz', (string) $tx->image);

        // 3. withdrawal.completed marks the linked auto-settlement log successful and notifies user
        $this->sendBreetWebhook([
            'id'       => 'wd_bank_001',
            'event'    => 'withdrawal.completed',
            'eventId'  => 'evt-wd-bank-001',
            'trade'    => 'trade_bank_001',
            'amount'   => 78000,
            'currency' => 'ngn',
            'status'   => 'completed',
        ])->assertStatus(200)->assertJsonPath('status', 'success');

        $this->assertSame('successful', $tx->fresh()->status);
        $this->assertSame('100.00', bcadd((string) $wallet->fresh()->amount, '0', 2));
        Notification::assertSentTo($user, CryptoToCashNotification::class);
    }

    public function test_updating_user_crypto_settings_syncs_existing_breet_wallets(): void
    {
        [$user] = $this->createUserWithWallet();
        Sanctum::actingAs($user);

        $breetWallet = CryptoToCashDepositAddress::create([
            'user_id'            => $user->id,
            'provider'           => 'breet',
            'provider_wallet_id' => '6932dc98c2ceccdea367388a',
            'provider_asset_id'  => 'USDT_TRX_TEST2',
            'asset'              => 'usdt',
            'network'            => 'trc20',
            'address'            => 'TBreetSyncWallet111111111111111',
            'label'              => "user-{$user->id}",
            'idempotency_key'    => Str::uuid()->toString(),
            'is_active'          => true,
            'raw_response'       => ['auto_settlement_enabled' => false],
        ]);

        Http::fake([
            'https://api.breet.io/v1/payments/banks*' => Http::response([
                'success' => true,
                'data'    => [
                    ['id' => '39', 'name' => 'United Bank For Africa', 'slug' => 'united-bank-for-africa', 'currency' => 'NGN', 'type' => 'nuban'],
                ],
            ], 200),
            'https://api.breet.io/v1/trades/wallets/6932dc98c2ceccdea367388a/bank' => Http::response([
                'success' => true,
                'message' => 'bank added to wallet successfully',
                'data'    => [],
            ], 200),
            'https://api.breet.io/v1/trades/wallets/6932dc98c2ceccdea367388a/auto-settlement' => Http::response([
                'success' => true,
                'message' => 'auto settlement disabled successfully',
                'data'    => ['walletId' => '6932dc98c2ceccdea367388a', 'autoSettlement' => false],
            ], 200),
        ]);

        // 1. Switch to external_bank -> calls PUT /trades/wallets/{id}/bank with autoSettlement=true
        $this->putJson('/api/crypto/update/account', [
            'settlement_destination' => 'external_bank',
            'bank_code'              => '033',
            'bank_name'              => 'UBA',
            'account_number'         => '2158421234',
            'account_name'           => 'Jane Doe',
        ])->assertStatus(200)->assertJsonPath('status', true);

        $this->assertTrue($breetWallet->fresh()->raw_response['auto_settlement_enabled']);
        $this->assertSame('39', $breetWallet->fresh()->raw_response['breet_bank_id']);

        Http::assertSent(function ($request) {
            return $request->method() === 'PUT'
                && $request->url() === 'https://api.breet.io/v1/trades/wallets/6932dc98c2ceccdea367388a/bank'
                && $request['id'] === '39'
                && $request['accountNumber'] === '2158421234'
                && $request['autoSettlement'] === true;
        });

        // 2. Switch back to in_app -> calls PUT /trades/wallets/{id}/auto-settlement with autoSettlement=false
        $this->putJson('/api/crypto/update/account', [
            'settlement_destination' => 'in_app',
        ])->assertStatus(200)->assertJsonPath('status', true);

        $this->assertFalse($breetWallet->fresh()->raw_response['auto_settlement_enabled']);

        Http::assertSent(function ($request) {
            return $request->method() === 'PUT'
                && $request->url() === 'https://api.breet.io/v1/trades/wallets/6932dc98c2ceccdea367388a/auto-settlement'
                && $request['autoSettlement'] === false;
        });
    }

    public function test_label_ownership_mismatch_is_parked_and_unknown_address_is_queued_unallocated(): void
    {
        [$owner, $ownerWallet] = $this->createUserWithWallet('200.00');
        [$other, $otherWallet] = $this->createUserWithWallet('200.00');

        CryptoToCashDepositAddress::create([
            'user_id'         => $owner->id,
            'provider'        => 'breet',
            'asset'           => 'usdt',
            'network'         => 'trc20',
            'address'         => 'TBreetOwnerAddr1111111111111111',
            'label'           => "user-{$owner->id}",
            'idempotency_key' => Str::uuid()->toString(),
            'is_active'       => true,
        ]);

        // Mismatched label -> parked for manual review, neither wallet credited
        $mismatch = [
            'id'                     => 'trade_mismatch_001',
            'event'                  => 'trade.completed',
            'eventId'                => 'evt-mismatch-001',
            'asset'                  => 'USDT_TRX_TEST2',
            'cryptoAmount'           => 10,
            'amountInUSD'            => 10,
            'amountCredited'         => 10,
            'currency'               => 'USD',
            'rate'                   => 1600,
            'destinationAddress'     => 'TBreetOwnerAddr1111111111111111',
            'destinationDescription' => "user-{$other->id}",
            'txHash'                 => 'txhash_mismatch_001',
            'status'                 => 'completed',
        ];

        $this->sendBreetWebhook($mismatch)->assertStatus(200)->assertJsonPath('status', 'manual_review_required');
        $this->assertSame('200.00', bcadd((string) $ownerWallet->fresh()->amount, '0', 2));
        $this->assertSame('200.00', bcadd((string) $otherWallet->fresh()->amount, '0', 2));

        // Unknown address -> queued in UnallocatedCryptoDeposit
        $unknown = array_merge($mismatch, [
            'id'                     => 'trade_unknown_001',
            'eventId'                => 'evt-unknown-001',
            'destinationAddress'     => 'TBreetUnknownAddr99999999999999',
            'destinationDescription' => null,
        ]);

        $this->sendBreetWebhook($unknown)->assertStatus(200)->assertJsonPath('status', 'unallocated_queued');
        $this->assertTrue(UnallocatedCryptoDeposit::where('event_id', 'trade_unknown_001')->exists());
    }

    /* =====================================================================
     |  6. PROVIDER-INDEPENDENT WEBHOOK PROCESSING
     * ===================================================================== */

    public function test_webhooks_process_via_originating_provider_regardless_of_active_setting(): void
    {
        [$userBreet, $walletBreet] = $this->createUserWithWallet('0.00');
        [$userSogo, $walletSogo]   = $this->createUserWithWallet('0.00');
        Settings::set('crypto_to_cash_percentage', '0.00');

        // Active provider is SOGO, yet incoming BREET webhook must still credit userBreet
        Settings::set('crypto_to_cash_provider', 'sugo_africa');

        CryptoToCashDepositAddress::create([
            'user_id'         => $userBreet->id,
            'provider'        => 'breet',
            'asset'           => 'usdt',
            'network'         => 'trc20',
            'address'         => 'TBreetActiveSwitchAddr111111111',
            'label'           => "user-{$userBreet->id}",
            'idempotency_key' => Str::uuid()->toString(),
            'is_active'       => true,
        ]);

        $this->sendBreetWebhook([
            'id'                     => 'trade_cross_provider_breet',
            'event'                  => 'trade.completed',
            'eventId'                => 'evt-cross-breet-1',
            'asset'                  => 'USDT_TRX_TEST2',
            'cryptoAmount'           => 10,
            'amountInUSD'            => 10,
            'amountCredited'         => 10,
            'currency'               => 'USD',
            'rate'                   => 1500,
            'destinationAddress'     => 'TBreetActiveSwitchAddr111111111',
            'destinationDescription' => "user-{$userBreet->id}",
            'txHash'                 => 'txhash_cross_breet',
            'status'                 => 'completed',
        ])->assertStatus(200)->assertJsonPath('status', 'success');

        $this->assertSame('15000.00', bcadd((string) $walletBreet->fresh()->amount, '0', 2));

        // Now switch active provider to BREET, yet incoming SOGO webhook must still credit userSogo
        Settings::set('crypto_to_cash_provider', 'breet');

        CryptoDepositIntent::create([
            'user_id'         => $userSogo->id,
            'asset'           => 'usdt',
            'network'         => 'trc20',
            'expected_amount' => '25.00000000',
            'status'          => 'open',
            'expires_at'      => now()->addMinutes(10),
        ]);

        $this->postJson(self::SOGO_WEBHOOK_URL, [
            'event' => 'crypto.deposit',
            'data'  => [
                'id'         => 'sogo_evt_cross_1',
                'reference'  => 'sogo_tx_cross_1',
                'net_amount' => ['raw' => 40000],
                'metadata'   => [
                    'deposit_tx_hash' => 'sogo_tx_cross_1',
                    'crypto_type'     => 'usdt',
                    'network'         => 'trc20',
                    'crypto_amount'   => '25',
                ],
            ],
        ])->assertStatus(200);

        $this->assertSame('40000.00', bcadd((string) $walletSogo->fresh()->amount, '0', 2));
    }

    public function test_address_created_and_settlement_failed_and_api_verification_webhooks(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('0.00');
        Settings::set('crypto_to_cash_percentage', '0.00');

        // 1. trade.address.created syncs user address from label
        $this->sendBreetWebhook([
            'event'   => 'trade.address.created',
            'eventId' => 'evt-addr-sync-1',
            'id'      => 'bw_sync_1',
            'address' => 'TBreetSyncedAddress1111111111111',
            'asset'   => 'USDT_TRX_TEST2',
            'label'   => "user-{$user->id}",
        ])->assertStatus(200)->assertJsonPath('status', 'address_synced');

        $this->assertTrue(
            CryptoToCashDepositAddress::where('provider', 'breet')
                ->where('user_id', $user->id)
                ->where('address', 'TBreetSyncedAddress1111111111111')
                ->exists()
        );

        // 2. trade.settlement.failed parks for manual review and never credits wallet
        $this->sendBreetWebhook([
            'event'    => 'trade.settlement.failed',
            'eventId'  => 'evt-settle-fail-1',
            'id'       => 'trade_settle_fail_1',
            'amount'   => 156000,
            'currency' => 'NGN',
            'reason'   => 'settlement_not_started',
        ])->assertStatus(200)->assertJsonPath('status', 'manual_review_required');

        $this->assertSame('0.00', bcadd((string) $wallet->fresh()->amount, '0', 2));

        // 3. Defence-in-depth API verification rejects tampered status
        config(['services.breet.webhook_verify_via_api' => true]);

        Http::fake([
            'https://api.breet.io/v1/trades/transactions/trade_api_verify_1' => Http::response([
                'success' => true,
                'data'    => [
                    'id'             => 'trade_api_verify_1',
                    'status'         => 'pending', // mismatch with webhook's completed claim
                    'address'        => 'TBreetSyncedAddress1111111111111',
                    'txHash'         => 'txhash_api_verify_1',
                    'walletCredited' => false,
                ],
            ], 200),
        ]);

        $this->sendBreetWebhook([
            'id'                     => 'trade_api_verify_1',
            'event'                  => 'trade.completed',
            'eventId'                => 'evt-api-verify-1',
            'asset'                  => 'USDT_TRX_TEST2',
            'cryptoAmount'           => 20,
            'amountInUSD'            => 20,
            'amountCredited'         => 20,
            'currency'               => 'USD',
            'rate'                   => 1600,
            'destinationAddress'     => 'TBreetSyncedAddress1111111111111',
            'destinationDescription' => "user-{$user->id}",
            'txHash'                 => 'txhash_api_verify_1',
            'status'                 => 'completed',
        ])->assertStatus(200)->assertJsonPath('status', 'manual_review_required');

        $this->assertSame('0.00', bcadd((string) $wallet->fresh()->amount, '0', 2));
    }

    public function test_breet_trade_flagged_tracks_notifies_user_and_upgrades_cleanly_on_completion(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('500.00');
        Settings::set('crypto_to_cash_percentage', '0.00');
        \Illuminate\Support\Facades\Event::fake([\App\Events\PushNotificationEvent::class]);

        CryptoToCashDepositAddress::create([
            'user_id'         => $user->id,
            'provider'        => 'breet',
            'asset'           => 'trx',
            'network'         => 'trc20',
            'address'         => 'TXFlaggedTestAddr111111111111111',
            'label'           => "user-{$user->id}",
            'idempotency_key' => Str::uuid()->toString(),
            'is_active'       => true,
        ]);

        // 1. Below-minimum trade.flagged persists TransactionLog(status=flagged) & notifies user (Mail/DB + Push)
        $this->sendBreetWebhook([
            'id'                 => 'trade_flagged_trx_001',
            'event'              => 'trade.flagged',
            'eventId'            => 'evt-flagged-trx-1',
            'asset'              => 'TRX',
            'cryptoAmount'       => 3,
            'amountInUSD'        => 0.84,
            'balanceRemaining'   => 4.16,
            'topup'              => ['cryptoAmount' => '15.42', 'usdAmount' => 4.29],
            'destinationAddress' => 'TXFlaggedTestAddr111111111111111',
            'txHash'             => 'txhash_flagged_trx_1',
            'status'             => 'flagged',
            'subStatus'          => 'flagged',
        ])->assertStatus(200)->assertJsonPath('status', 'flagged_acknowledged');

        // Wallet NOT credited yet
        $this->assertSame('500.00', bcadd((string) $wallet->fresh()->amount, '0', 2));

        // TransactionLog persisted as 'flagged' for admin visibility
        $flaggedTx = TransactionLog::where('provider', 'breet')
            ->where('transaction_reference', 'trade_flagged_trx_001')
            ->firstOrFail();
        $this->assertSame('flagged', $flaggedTx->status);
        $this->assertSame('crypto_deposit', $flaggedTx->service_type);
        $this->assertSame('4.16', $flaggedTx->payload['balance_remaining_usd']);
        $this->assertSame('15.42', $flaggedTx->payload['topup_crypto_amount']);

        // User notified via BreetDepositFlaggedNotification AND PushNotificationEvent
        Notification::assertSentTo($user, \App\Notifications\BreetDepositFlaggedNotification::class);
        \Illuminate\Support\Facades\Event::assertDispatched(\App\Events\PushNotificationEvent::class, function ($event) use ($user) {
            return $event->user->id === $user->id
                && str_contains($event->title, 'Deposit Held');
        });

        // 2. Subsequent trade.completed upgrades the SAME flagged row (no duplicate!) and credits wallet once
        $this->sendBreetWebhook([
            'id'                 => 'trade_flagged_trx_001',
            'event'              => 'trade.completed',
            'eventId'            => 'evt-flagged-trx-completed-1',
            'asset'              => 'TRX',
            'cryptoAmount'       => 18.42,
            'amountInUSD'        => 5.13,
            'amountCredited'     => 7680,
            'currency'           => 'NGN',
            'rate'               => 1497,
            'destinationAddress' => 'TXFlaggedTestAddr111111111111111',
            'txHash'             => 'txhash_flagged_trx_1',
            'status'             => 'completed',
        ])->assertStatus(200)->assertJsonPath('status', 'success');

        $this->assertSame('8180.00', bcadd((string) $wallet->fresh()->amount, '0', 2));
        $this->assertSame(1, TransactionLog::where('provider', 'breet')->where('transaction_reference', 'trade_flagged_trx_001')->count());
        $this->assertSame('successful', $flaggedTx->fresh()->status);
    }
}
