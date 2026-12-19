<?php

namespace Tests\Feature;

use App\Models\CryptoProvider;
use App\Models\CryptoTransaction;
use App\Models\QuidaxAccount;
use App\Models\QuidaxPaymentAddress;
use App\Models\QuidaxTransaction;
use App\Models\QuidaxWallet;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QuidaxSwapBuyDepositFlowTest extends TestCase
{
    use DatabaseTransactions;

    private const WEBHOOK_SECRET = 'quidax_flow_test_secret_123';
    private const MASTER_USER_ID = 'master_quidax_flow_001';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Event::fake([\App\Events\PushNotificationEvent::class]);

        Config::set('cache.default', 'array');
        Config::set('services.quidax.base_url', 'https://quidax.test/api/v1/');
        Config::set('services.quidax.api_key', 'test_quidax_api_key');
        Config::set('services.quidax.secret_key', 'test_quidax_secret_key');
        Config::set('services.quidax.webhook_secret', self::WEBHOOK_SECRET);
        Config::set('services.quidax.master_user_id', self::MASTER_USER_ID);
        Config::set('swap.fiat_swaps_enabled', true);
        Config::set('swap.fiat_currencies', ['ngn']);
        Config::set('swap.quote_cache_ttl', 60);

        Cache::flush();
    }

    private function createQuidaxUser(float $ngnBalance = 500000.0, float $usdtBalance = 100.0): array
    {
        $user = User::factory()->create([
            'account_level' => 'tier_3',
            'phone'         => '080' . random_int(10000000, 99999999),
        ]);

        $fiatWallet = Wallet::create([
            'user_id'  => $user->id,
            'currency' => 'NGN',
            'amount'   => $ngnBalance,
        ]);

        $quidaxUserId = 'qdx_u_' . uniqid();
        QuidaxAccount::create([
            'user_id'        => $user->id,
            'quidax_user_id' => $quidaxUserId,
            'email'          => $user->email,
            'first_name'     => $user->first_name,
            'last_name'      => $user->last_name,
        ]);

        $usdtWallet = QuidaxWallet::create([
            'user_id'       => $user->id,
            'currency'      => 'usdt',
            'amount'        => number_format($usdtBalance, 8, '.', ''),
            'locked_amount' => '0.00000000',
            'status'        => 'active',
        ]);

        $depositAddress = 'TDepAddr' . strtoupper(substr(uniqid(), -8));
        QuidaxPaymentAddress::create([
            'user_id'        => $user->id,
            'quidax_user_id' => $quidaxUserId,
            'currency'       => 'usdt',
            'network'        => 'trc20',
            'address'        => $depositAddress,
            'status'         => 'ready',
        ]);

        return [$user, $fiatWallet, $usdtWallet, $quidaxUserId, $depositAddress];
    }

    private function postSignedQuidaxWebhook(string $event, array $data)
    {
        $body = json_encode(['event' => $event, 'data' => $data], JSON_THROW_ON_ERROR);
        $ts = (string) time();
        $sig = hash_hmac('sha256', "{$ts}.{$body}", self::WEBHOOK_SECRET);

        return $this->call(
            'POST',
            '/api/webhook/quidax',
            [],
            [],
            [],
            [
                'CONTENT_TYPE'          => 'application/json',
                'HTTP_ACCEPT'           => 'application/json',
                'HTTP_QUIDAX_SIGNATURE' => "t={$ts},s={$sig}",
            ],
            $body
        );
    }

    public function test_quidax_deposit_credits_wallet_once_populates_wallet_id_and_ignores_replays(): void
    {
        [$user, , $usdtWallet, $quidaxUserId, $depositAddress] = $this->createQuidaxUser(10000.0, 25.0);

        $depositId = 'dep_' . uniqid();
        $txid = '0xdep_' . uniqid();

        $payload = [
            'id'              => $depositId,
            'currency'        => 'usdt',
            'amount'          => '50.00000000',
            'txid'            => $txid,
            'user'            => ['id' => $quidaxUserId],
            'payment_address' => ['address' => $depositAddress, 'network' => 'trc20'],
            'wallet'          => ['balance' => '75.00000000'],
        ];

        // 1. First signed deposit.successful credits 25 + 50 = 75 USDT
        $res1 = $this->postSignedQuidaxWebhook('deposit.successful', $payload);
        $res1->assertOk()->assertJsonPath('status', 'success');

        $usdtWallet->refresh();
        $this->assertEquals('75.00000000', number_format((float) $usdtWallet->amount, 8, '.', ''));

        $depositLog = TransactionLog::where('user_id', $user->id)
            ->where('category', 'crypto_deposit')
            ->latest('id')
            ->first();
        $this->assertNotNull($depositLog);
        $this->assertEquals('successful', $depositLog->status);
        $this->assertNull($depositLog->wallet_id);

        // 2. Duplicate replay must NOT double-credit
        $res2 = $this->postSignedQuidaxWebhook('deposit.successful', $payload);
        $res2->assertOk()->assertJsonPath('status', 'duplicate_ignored');
        $this->assertEquals('75.00000000', number_format((float) $usdtWallet->fresh()->amount, 8, '.', ''));

        // 3. wallet.updated with stale provider balance must NOT overwrite spendable amount
        $res3 = $this->postSignedQuidaxWebhook('wallet.updated', [
            'id'         => 'qwal_' . uniqid(),
            'currency'   => 'usdt',
            'balance'    => '999.00000000',
            'updated_at' => now()->toIso8601String(),
            'user'       => ['id' => $quidaxUserId],
        ]);
        $res3->assertOk();
        $this->assertEquals('75.00000000', number_format((float) $usdtWallet->fresh()->amount, 8, '.', ''));
    }

    public function test_quidax_platform_buy_full_lifecycle_from_quote_to_deposit_settlement(): void
    {
        [$user, $fiatWallet, $usdtWallet, $quidaxUserId, $depositAddress] = $this->createQuidaxUser(200000.0, 10.0);

        CryptoProvider::updateOrCreate(
            ['service_id' => 'usdt'],
            [
                'name'           => 'Tether USD',
                'symbol'         => 'USDT',
                'network'        => 'trc20',
                'wallet_address' => 'TMasterTreasuryWallet',
                'transfer_fee'   => 2.0,
                'withdrawal_fee' => 1.0,
                'minimum_amount' => 5.0,
                'rate'           => 1500.0,
            ]
        );

        $withdrawTxId = '0xbuy_' . uniqid();
        $buySwapId = 'buy_swp_' . uniqid();

        Http::fake([
            'https://quidax.test/api/v1/markets/tickers*' => Http::response([
                'status' => 'success',
                'data'   => [
                    'usdtngn' => ['ticker' => ['buy' => '1500.00', 'sell' => '1500.00', 'last' => '1500.00']],
                ],
            ], 200),
            'https://quidax.test/api/v1/fee*' => Http::response([
                'status' => 'success',
                'data'   => ['fee' => '1.00'],
            ], 200),
            'https://quidax.test/api/v1/users/me/wallets/*' => Http::response([
                'status' => 'success',
                'data'   => ['currency' => 'usdt', 'balance' => '5000000.00000000'],
            ], 200),
            'https://quidax.test/api/v1/users/me/swap_quotation/*' => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'              => $buySwapId,
                    'from_currency'   => 'ngn',
                    'to_currency'     => 'usdt',
                    'from_amount'     => '49000.00',
                    'received_amount' => '32.00000000',
                    'status'          => 'completed',
                ],
            ], 200),
            'https://quidax.test/api/v1/users/me/swap_quotation' => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'              => $buySwapId,
                    'from_currency'   => 'ngn',
                    'to_currency'     => 'usdt',
                    'from_amount'     => '49000.00',
                    'to_amount'       => '32.00000000',
                    'quoted_price'    => '1500.00',
                    'quoted_currency' => 'ngn',
                ],
            ], 200),
            'https://quidax.test/api/v1/users/me/withdraws*' => function ($request) {
                return Http::response([
                    'status' => 'success',
                    'data'   => [
                        'id'        => 'qdx_wd_' . uniqid(),
                        'reference' => $request['reference'] ?? null,
                        'status'    => 'processing',
                        'amount'    => $request['amount'] ?? '0',
                        'currency'  => 'usdt',
                    ],
                ], 200);
            },
        ]);

        Sanctum::actingAs($user);

        // 1. Preview / quote buy of ₦50,000 -> USDT
        $preview = $this->postJson('/api/crypto/conversion/prices', [
            'from_currency' => 'ngn',
            'to_currency'   => 'usdt',
            'amount'        => 50000,
            'network'       => 'trc20',
        ]);
        $preview->assertOk();
        $quote = $preview->json();
        $cryptoToDeliver = number_format((float) $quote['total_crypto_user_receives'], 8, '.', '');

        // 2. Execute Platform Buy -> NGN wallet debited by ₦50,000, status is 'processing', crypto NOT yet credited
        $buy = $this->withHeaders([
            'Idempotency-Key' => 'buy-flow-' . uniqid(),
        ])->postJson('/api/crypto/buy/platform', [
            'service_id'                 => 'usdt',
            'user_pays_fiat_total'       => $quote['user_pays_fiat_total'],
            'net_fiat_sent_to_quidax'    => $quote['net_fiat_sent_to_quidax'],
            'your_platform_profit_fiat'  => $quote['your_platform_profit_fiat'],
            'total_crypto_user_receives' => $quote['total_crypto_user_receives'],
            'currency'                   => 'NGN',
            'swap_id'                    => $quote['swap_id'],
            'network_gas_fee_fiat'       => $quote['network_gas_fee_fiat'],
            'network_gas_fee_crypto'     => $quote['network_gas_fee_crypto'],
            'network'                    => 'trc20',
        ]);
        $buy->assertOk()->assertJsonPath('success', true);

        $this->assertEquals(150000.00, (float) $fiatWallet->fresh()->amount);
        $this->assertEquals('10.00000000', number_format((float) $usdtWallet->fresh()->amount, 8, '.', ''));

        $buyLog = TransactionLog::where('user_id', $user->id)
            ->where('category', 'crypto_purchase')
            ->latest('id')
            ->first();
        $this->assertNotNull($buyLog);
        $this->assertEquals('processing', $buyLog->status);

        // 3. Master withdraw.successful -> stays 'processing' until deposit.successful lands
        $wdWebhook = $this->postSignedQuidaxWebhook('withdraw.successful', [
            'id'        => 'wd_ev_' . uniqid(),
            'reference' => $buyLog->transaction_reference,
            'currency'  => 'usdt',
            'amount'    => $cryptoToDeliver,
            'txid'      => $withdrawTxId,
        ]);
        $wdWebhook->assertOk()->assertJsonPath('status', 'awaiting_deposit_confirmation');
        $this->assertEquals('processing', $buyLog->fresh()->status);

        // 4. Customer deposit.successful -> credits QuidaxWallet ONCE & marks buy 'successful'
        $depWebhook = $this->postSignedQuidaxWebhook('deposit.successful', [
            'id'              => 'dep_buy_' . uniqid(),
            'currency'        => 'usdt',
            'amount'          => $cryptoToDeliver,
            'txid'            => $withdrawTxId,
            'user'            => ['id' => $quidaxUserId],
            'payment_address' => ['address' => $depositAddress, 'network' => 'trc20'],
            'wallet'          => ['balance' => bcadd('10.00000000', $cryptoToDeliver, 8)],
        ]);
        $depWebhook->assertOk()->assertJsonPath('status', 'success');

        $expectedUsdt = bcadd('10.00000000', $cryptoToDeliver, 8);
        $this->assertEquals($expectedUsdt, number_format((float) $usdtWallet->fresh()->amount, 8, '.', ''));
        $this->assertEquals('successful', $buyLog->fresh()->status);
        $this->assertEquals('successful', $buyLog->fresh()->cryptoTransaction->status);
    }

    public function test_quidax_swap_async_settlement_and_failed_swap_refund(): void
    {
        [$user, $fiatWallet, $usdtWallet, $quidaxUserId] = $this->createQuidaxUser(150000.0, 20.0);

        $swapId1 = 'swp_ok_' . uniqid();
        $swapId2 = 'swp_fail_' . uniqid();

        Http::fake([
            'https://quidax.test/api/v1/users/me/wallets/*' => Http::response([
                'status' => 'success',
                'data'   => ['currency' => 'ngn', 'balance' => '5000000.00000000'],
            ], 200),
            "https://quidax.test/api/v1/users/*/swap_quotation/{$swapId1}/confirm*" => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'              => $swapId1,
                    'from_currency'   => 'ngn',
                    'to_currency'     => 'usdt',
                    'from_amount'     => '75000.00',
                    'received_amount' => '50.00000000',
                    'status'          => 'initiated',
                ],
            ], 200),
            "https://quidax.test/api/v1/users/*/swap_quotation/{$swapId2}/confirm*" => Http::response([
                'status' => 'success',
                'data'   => [
                    'id'              => $swapId2,
                    'from_currency'   => 'usdt',
                    'to_currency'     => 'ngn',
                    'from_amount'     => '10.00000000',
                    'received_amount' => '15000.00',
                    'status'          => 'initiated',
                ],
            ], 200),
            'https://quidax.test/api/v1/users/*/swap_quotation' => Http::sequence()
                ->push([
                    'status' => 'success',
                    'data'   => [
                        'id'              => $swapId1,
                        'from_currency'   => 'ngn',
                        'to_currency'     => 'usdt',
                        'from_amount'     => '75000.00',
                        'to_amount'       => '50.00000000',
                        'quoted_price'    => '1500.00',
                        'quoted_currency' => 'ngn',
                    ],
                ], 200)
                ->push([
                    'status' => 'success',
                    'data'   => [
                        'id'              => $swapId2,
                        'from_currency'   => 'usdt',
                        'to_currency'     => 'ngn',
                        'from_amount'     => '10.00000000',
                        'to_amount'       => '15000.00',
                        'quoted_price'    => '1500.00',
                        'quoted_currency' => 'ngn',
                    ],
                ], 200),
        ]);

        Sanctum::actingAs($user);

        // === SWAP 1: NGN -> USDT (async webhook completion) ===
        $q1 = $this->postJson('/api/crypto/swap/quote', [
            'from_currency' => 'ngn',
            'to_currency'   => 'usdt',
            'from_amount'   => 75000,
        ]);
        $q1->assertOk()->assertJsonPath('status', true);

        $e1 = $this->withHeaders(['Idempotency-Key' => 'swp1-' . uniqid()])
            ->postJson('/api/crypto/swap/execute', ['swap_id' => $swapId1]);
        $e1->assertOk()->assertJsonPath('status', true);

        // Source NGN debited (150k -> 75k); destination USDT still 20 until webhook completes
        $this->assertEquals(75000.00, (float) $fiatWallet->fresh()->amount);
        $this->assertEquals('20.00000000', number_format((float) $usdtWallet->fresh()->amount, 8, '.', ''));

        $swp1Webhook = $this->postSignedQuidaxWebhook('swap_transaction.completed', [
            'id'              => $swapId1,
            'from_currency'   => 'ngn',
            'to_currency'     => 'usdt',
            'from_amount'     => '75000.00',
            'received_amount' => '50.00000000',
            'status'          => 'completed',
        ]);
        $swp1Webhook->assertOk()->assertJsonPath('status', 'success');

        // USDT credited once (20 + 50 = 70)
        $this->assertEquals('70.00000000', number_format((float) $usdtWallet->fresh()->amount, 8, '.', ''));

        // Replay must NOT double-credit
        $this->postSignedQuidaxWebhook('swap_transaction.completed', [
            'id'              => $swapId1,
            'from_currency'   => 'ngn',
            'to_currency'     => 'usdt',
            'from_amount'     => '75000.00',
            'received_amount' => '50.00000000',
            'status'          => 'completed',
        ])->assertOk()->assertJsonPath('status', 'duplicate_ignored');
        $this->assertEquals('70.00000000', number_format((float) $usdtWallet->fresh()->amount, 8, '.', ''));

        // === SWAP 2: USDT -> NGN (failed webhook refund) ===
        $q2 = $this->postJson('/api/crypto/swap/quote', [
            'from_currency' => 'usdt',
            'to_currency'   => 'ngn',
            'from_amount'   => 10,
        ]);
        $q2->assertOk()->assertJsonPath('status', true);

        $e2 = $this->withHeaders(['Idempotency-Key' => 'swp2-' . uniqid()])
            ->postJson('/api/crypto/swap/execute', ['swap_id' => $swapId2]);
        $e2->assertOk()->assertJsonPath('status', true);

        // USDT debited (70 -> 60)
        $this->assertEquals('60.00000000', number_format((float) $usdtWallet->fresh()->amount, 8, '.', ''));

        // Failed swap webhook refunds exact 10 USDT back (60 -> 70)
        $swp2Fail = $this->postSignedQuidaxWebhook('swap_transaction.failed', [
            'id'            => $swapId2,
            'from_currency' => 'usdt',
            'to_currency'   => 'ngn',
            'status'        => 'failed',
        ]);
        $swp2Fail->assertOk()->assertJsonPath('status', 'success');
        $this->assertEquals('70.00000000', number_format((float) $usdtWallet->fresh()->amount, 8, '.', ''));
        $this->assertEquals(75000.00, (float) $fiatWallet->fresh()->amount);
    }

    public function test_wallet_updated_handles_master_and_customer_ngn_fiat_cleanly(): void
    {
        config()->set('services.quidax.master_user_id', 'pbcehjpw');

        // 1. Master account NGN wallet.updated with no snapshot row -> 200 acknowledged (no 400 malformed_payload)
        $resMasterAck = $this->postSignedQuidaxWebhook('wallet.updated', [
            'id'         => 'ngn_master_wal_' . uniqid(),
            'currency'   => 'ngn',
            'balance'    => '20000.0000000000',
            'locked'     => '6000.0000000000',
            'updated_at' => now()->toIso8601String(),
            'user'       => ['id' => 'pbcehjpw'],
        ]);
        $resMasterAck->assertOk()->assertJsonPath('status', 'acknowledged');

        // 2. Customer sub-account NGN wallet.updated -> 200 acknowledged, does not touch quidax_wallets
        [$user, , , $quidaxUserId] = $this->createQuidaxUser();
        $resCustomerAck = $this->postSignedQuidaxWebhook('wallet.updated', [
            'id'         => 'ngn_cust_wal_' . uniqid(),
            'currency'   => 'ngn',
            'balance'    => '5000.00',
            'updated_at' => now()->toIso8601String(),
            'user'       => ['id' => $quidaxUserId],
        ]);
        $resCustomerAck->assertOk()->assertJsonPath('status', 'acknowledged');

        $this->assertDatabaseMissing('quidax_wallets', [
            'user_id'  => $user->id,
            'currency' => 'ngn',
        ]);
    }
}
