<?php

namespace Tests\Feature;

use App\Events\PushNotificationEvent;
use App\Models\Admin;
use App\Models\CryptoProvider;
use App\Models\QuidaxAccount;
use App\Models\QuidaxPaymentAddress;
use App\Models\QuidaxWallet;
use App\Models\TransactionLog;
use App\Models\User;
use App\Services\QuidaxFeeSweepService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class QuidaxFeeSweepTest extends TestCase
{
    use DatabaseTransactions;

    private const WEBHOOK_SECRET = 'quidax_sweep_test_secret_123';

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        Event::fake([PushNotificationEvent::class]);

        Config::set('cache.default', 'array');
        Config::set('services.quidax.base_url', 'https://quidax.test/api/v1/');
        Config::set('services.quidax.api_key', 'test_quidax_api_key');
        Config::set('services.quidax.secret_key', 'test_quidax_secret_key');
        Config::set('services.quidax.webhook_secret', self::WEBHOOK_SECRET);
        Config::set('services.quidax.master_user_id', 'pbcehjpw');
        Config::set('crypto.fee_sweep_thresholds.trx', '15');

        Route::middleware('web')->group(base_path('routes/admin.php'));
        app('router')->getRoutes()->refreshNameLookups();
        app('router')->getRoutes()->refreshActionLookups();

        Cache::flush();
    }

    private function postSignedQuidaxWebhook(string $event, array $data)
    {
        $raw       = json_encode(['event' => $event, 'data' => $data]);
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', "{$timestamp}.{$raw}", self::WEBHOOK_SECRET);

        return $this->call(
            'POST',
            '/api/webhook/quidax',
            [],
            [],
            [],
            [
                'CONTENT_TYPE'          => 'application/json',
                'HTTP_QUIDAX_SIGNATURE' => "t={$timestamp},s={$signature}",
            ],
            $raw
        );
    }

    private function seedMasterTrxProvider(): CryptoProvider
    {
        return CryptoProvider::updateOrCreate(
            ['service_id' => 'trx'],
            [
                'name'           => 'Tron',
                'wallet_address' => 'TMasterReonCashVaultAddress123456',
                'status'         => 'active',
            ]
        );
    }

    private function createUserWithTrxWallet(string $spendable, string $unswept, ?string $providerBal = null): array
    {
        $user = User::factory()->create([
            'account_level' => 'tier_3',
            'phone'         => '080' . random_int(10000000, 99999999),
        ]);

        $qdxUserId = 'qdx_sweep_' . uniqid();
        QuidaxAccount::create([
            'user_id'        => $user->id,
            'quidax_user_id' => $qdxUserId,
            'email'          => $user->email,
            'first_name'     => $user->first_name,
            'last_name'      => $user->last_name,
        ]);

        QuidaxPaymentAddress::create([
            'user_id'        => $user->id,
            'quidax_user_id' => $qdxUserId,
            'currency'       => 'trx',
            'network'        => 'trc20',
            'address'        => 'TUserSubAccountAddr' . strtoupper(substr(uniqid(), -8)),
        ]);

        $wallet = QuidaxWallet::create([
            'user_id'                   => $user->id,
            'currency'                  => 'trx',
            'amount'                    => $spendable,
            'locked_amount'             => '0.00000000',
            'unswept_platform_fees'     => $unswept,
            'provider_reported_balance' => $providerBal,
            'provider_synced_at'        => $providerBal !== null ? now() : null,
            'status'                    => 'active',
        ]);

        return [$user, $wallet, $qdxUserId];
    }

    public function test_bulk_sweep_respects_threshold_transfers_to_master_and_handles_webhooks_safely(): void
    {
        $this->seedMasterTrxProvider();

        // Wallet A is below threshold (0.15 < 15 TRX) -> must be skipped
        [$userBelow, $walletBelow] = $this->createUserWithTrxWallet('11.73310000', '0.15000000', '11.88310000');

        // Wallet B meets threshold (15.25 >= 15 TRX) -> must be swept
        [$userReady, $walletReady, $qdxReady] = $this->createUserWithTrxWallet('50.00000000', '15.25000000', '65.25000000');

        Http::fake([
            "https://quidax.test/api/v1/users/{$qdxReady}/withdraws*" => Http::response([
                'status' => 'success',
                'data'   => ['id' => 'wd_sweep_001', 'status' => 'processing'],
            ], 200),
        ]);

        /** @var QuidaxFeeSweepService $service */
        $service = app(QuidaxFeeSweepService::class);
        $summary = $service->sweepAllEligible(false);

        $this->assertSame(1, $summary['eligible']);
        $this->assertSame(1, $summary['swept']);
        $this->assertSame(0, $summary['failed']);
        $this->assertGreaterThanOrEqual(1, $summary['skipped']);

        // Verify Quidax internal transfer used QUIDAX_MASTER_USER_ID ('pbcehjpw') as fund_uid
        Http::assertSent(function ($request) use ($qdxReady) {
            return str_contains($request->url(), "/users/{$qdxReady}/withdraws")
                && $request['fund_uid'] === 'pbcehjpw'
                && $request['currency'] === 'trx'
                && $request['amount'] === '15.25000000';
        });

        // Wallet A untouched
        $this->assertSame('0.15000000', bcadd((string) $walletBelow->fresh()->unswept_platform_fees, '0', 8));
        $this->assertSame('11.73310000', bcadd((string) $walletBelow->fresh()->amount, '0', 8));

        // Wallet B unswept reset to 0, spendable amount untouched
        $this->assertSame('0.00000000', bcadd((string) $walletReady->fresh()->unswept_platform_fees, '0', 8));
        $this->assertSame('50.00000000', bcadd((string) $walletReady->fresh()->amount, '0', 8));

        $sweepLog = TransactionLog::where('user_id', $userReady->id)
            ->where('category', 'platform_fee_sweep')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('processing', $sweepLog->status);
        $this->assertSame('15.25000000', bcadd((string) $sweepLog->amount, '0', 8));

        // Internal platform_fee_sweep must NEVER appear in any user transaction endpoint (history, single, or recent-transfers)
        \Laravel\Sanctum\Sanctum::actingAs($userReady);
        $this->getJson('/api/transaction/get/crypto/history')
            ->assertOk()
            ->assertDontSee($sweepLog->transaction_reference);
        $this->getJson('/api/transaction/get/user/history/' . $sweepLog->id)
            ->assertStatus(404);
        $this->getJson('/api/transaction/recent-transfers')
            ->assertOk()
            ->assertDontSee($sweepLog->transaction_reference);

        // Duplicate sweep while processing must be blocked
        $dup = $service->sweepWallet($walletReady->fresh(), true, 'admin@test');
        $this->assertFalse($dup['success']);

        // If Quidax rejects the sweep webhook, unswept_platform_fees MUST be restored and spendable amount MUST NOT increase
        $rej = $this->postSignedQuidaxWebhook('withdraw.rejected', [
            'reference' => $sweepLog->transaction_reference,
            'currency'  => 'trx',
            'amount'    => '15.25000000',
            'reason'    => 'Temporary sub-account lock',
        ]);
        $rej->assertOk()->assertJsonPath('status', 'success');

        $this->assertSame('failed', $sweepLog->fresh()->status);
        $this->assertSame('15.25000000', bcadd((string) $walletReady->fresh()->unswept_platform_fees, '0', 8));
        $this->assertSame('50.00000000', bcadd((string) $walletReady->fresh()->amount, '0', 8));
        Event::assertNotDispatched(PushNotificationEvent::class);
    }

    public function test_admin_reconcile_never_refunds_unswept_platform_fees_to_user(): void
    {
        $admin = Admin::create([
            'first_name' => 'Sweep',
            'last_name'  => 'Admin',
            'email'      => 'sweep-admin-' . uniqid() . '@reoncash.test',
            'password'   => bcrypt('password'),
            'role'       => 'super_admin',
            'is_active'  => true,
        ]);

        // Exact user scenario: Local 11.7331 + Unswept Fee 0.1500 == Live Quidax 11.8831
        [$user, $wallet, $qdxUserId] = $this->createUserWithTrxWallet('11.73310000', '0.15000000', '11.88310000');

        Http::fake([
            "https://quidax.test/api/v1/users/{$qdxUserId}/wallets*" => Http::response([
                'status' => 'success',
                'data'   => [
                    ['currency' => 'trx', 'balance' => '11.88310000'],
                ],
            ], 200),
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('crypto.users.wallets.reconcile', $user->id), [
                'currency' => 'trx',
                'reason'   => 'Checking drift with unswept fees present',
            ])
            ->assertRedirect(route('crypto.users.wallets.show', $user->id))
            ->assertSessionHas('success');

        // Local spendable balance MUST stay 11.7331 (0.15 TRX fee preserved for ReonCash!)
        $wallet->refresh();
        $this->assertSame('11.73310000', bcadd((string) $wallet->amount, '0', 8));
        $this->assertSame('0.15000000', bcadd((string) $wallet->unswept_platform_fees, '0', 8));
    }

    public function test_admin_manual_sweep_and_successful_webhook_and_user_withdrawal_rejection_rollback(): void
    {
        $this->seedMasterTrxProvider();

        $admin = Admin::create([
            'first_name' => 'Manual',
            'last_name'  => 'Sweep',
            'email'      => 'manual-sweep-' . uniqid() . '@reoncash.test',
            'password'   => bcrypt('password'),
            'role'       => 'super_admin',
            'is_active'  => true,
        ]);

        // 1. Admin manual sweep (even below 15 TRX threshold) + withdraw.successful webhook
        [$user1, $wallet1, $qdxUser1] = $this->createUserWithTrxWallet('11.73310000', '2.50000000', '14.23310000');

        Http::fake([
            "https://quidax.test/api/v1/users/{$qdxUser1}/withdraws*" => Http::response([
                'status' => 'success',
                'data'   => ['id' => 'wd_manual_sweep_01', 'status' => 'processing'],
            ], 200),
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('crypto.users.wallets.sweep_fee', $user1->id), ['currency' => 'trx'])
            ->assertRedirect(route('crypto.users.wallets.show', $user1->id))
            ->assertSessionHas('success');

        $this->assertSame('0.00000000', bcadd((string) $wallet1->fresh()->unswept_platform_fees, '0', 8));
        $this->assertSame('11.73310000', bcadd((string) $wallet1->fresh()->amount, '0', 8));

        $sweepLog = TransactionLog::where('user_id', $user1->id)
            ->where('category', 'platform_fee_sweep')
            ->latest('id')
            ->firstOrFail();

        $this->postSignedQuidaxWebhook('withdraw.successful', [
            'reference' => $sweepLog->transaction_reference,
            'currency'  => 'trx',
            'amount'    => '2.50000000',
            'txid'      => 'internal_sweep_tx_' . uniqid(),
            'wallet'    => ['balance' => '11.73310000'],
        ])->assertOk()->assertJsonPath('status', 'success');

        $this->assertSame('successful', $sweepLog->fresh()->status);
        $this->assertSame('11.73310000', bcadd((string) $wallet1->fresh()->provider_reported_balance, '0', 8));
        Event::assertNotDispatched(PushNotificationEvent::class);

        // 2. Normal user crypto_withdrawal rejected via webhook rolls back BOTH spendable amount AND unswept_platform_fees
        [$user2, $wallet2] = $this->createUserWithTrxWallet('11.73310000', '0.15000000', '11.88310000');
        $ref = 'WD-REJ-FEE-' . uniqid();
        TransactionLog::create([
            'user_id'               => $user2->id,
            'wallet_id'             => null,
            'type'                  => 'debit',
            'category'              => 'crypto_withdrawal',
            'charges'               => '0.15000000',
            'amount'                => '8.26690000',
            'amount_before'         => '20.00000000',
            'amount_after'          => '11.73310000',
            'transaction_reference' => $ref,
            'service_type'          => 'crypto_wallet',
            'status'                => 'processing',
            'provider'              => 'quidax',
            'currency'              => 'TRX',
            'description'           => 'Crypto Transfer (TRX)',
        ]);

        $this->postSignedQuidaxWebhook('withdraw.rejected', [
            'reference' => $ref,
            'currency'  => 'trx',
            'amount'    => '8.00000000',
            'reason'    => 'Destination address rejected',
        ])->assertOk()->assertJsonPath('status', 'success');

        $wallet2->refresh();
        $this->assertSame('20.00000000', bcadd((string) $wallet2->amount, '0', 8));
        $this->assertSame('0.00000000', bcadd((string) $wallet2->unswept_platform_fees, '0', 8));
    }
}
