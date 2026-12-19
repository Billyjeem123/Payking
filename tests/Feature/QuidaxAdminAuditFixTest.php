<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\CryptoTransaction;
use App\Models\QuidaxAccount;
use App\Models\QuidaxTransaction;
use App\Models\QuidaxWallet;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class QuidaxAdminAuditFixTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->group(base_path('routes/admin.php'));
        app('router')->getRoutes()->refreshNameLookups();
        app('router')->getRoutes()->refreshActionLookups();
    }

    private function createAdmin(): Admin
    {
        return Admin::create([
            'first_name' => 'Audit',
            'last_name'  => 'Admin',
            'email'      => 'audit-admin-' . uniqid() . '@reoncash.test',
            'password'   => Hash::make('secret123'),
            'role'       => 'super_admin',
            'is_active'  => true,
        ]);
    }

    private function createUser(): User
    {
        return User::factory()->create();
    }

    public function test_unauthenticated_requests_to_quidax_admin_ajax_endpoints_are_blocked(): void
    {
        $endpoints = [
            route('crypto-exchange.data'),
            route('crypto-transaction.data'),
            route('crypto-swap.data'),
            route('all.transactions.data'),
        ];

        foreach ($endpoints as $url) {
            $jsonResponse = $this->withHeaders([
                'X-Requested-With' => 'XMLHttpRequest',
                'Accept'           => 'application/json',
            ])->get($url);

            $jsonResponse->assertStatus(401);

            $this->flushHeaders();
            $browserResponse = $this->get($url);
            $browserResponse->assertRedirect(route('admin.login'));
        }
    }

    public function test_buy_sell_datatable_resolves_has_one_through_and_formats_crypto_sale_as_naira_and_processing_badge(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createUser();

        // Create a dummy earlier TransactionLog so transaction_logs.id !== quidax_transactions.id
        TransactionLog::create([
            'user_id'               => $user->id,
            'transaction_reference' => 'DUMMY-' . uniqid(),
            'amount'                => 1000,
            'status'                => 'successful',
            'category'              => 'wallet_funding',
            'type'                  => 'credit',
            'provider'              => 'nomba',
        ]);

        $ref = 'SALE-AUDIT-' . uniqid();
        $log = TransactionLog::create([
            'user_id'               => $user->id,
            'transaction_reference' => $ref,
            'amount'                => 100.0000, // Crypto quantity for crypto_sale
            'charges'               => 2250.00,
            'status'                => 'processing',
            'category'              => 'crypto_sale',
            'type'                  => 'debit',
            'provider'              => 'quidax',
            'currency'              => 'USDT',
        ]);

        $quidaxTx = QuidaxTransaction::create([
            'transaction_log_id' => $log->id,
            'reference'          => $ref,
            'type'               => 'sell',
            'amount'             => 100.0000,
            'currency'           => 'usdt',
            'network'            => 'trc20',
            'status'             => 'processing',
        ]);

        CryptoTransaction::create([
            'user_id'               => $user->id,
            'quidax_transaction_id' => $quidaxTx->id,
            'service_id'            => 'usdt',
            'crypto_amount'         => 100.0000,
            'rate_at_time'          => 1500.00,
            'total_naira'           => 150000.00,
            'fee_charged'           => 2250.00,
            'type'                  => 'sell',
            'status'                => 'processing',
            'pricing_metadata'      => json_encode(['network_gas_fee_fiat' => 500]),
        ]);

        // Verify relation resolves correctly through QuidaxTransaction
        $resolved = $log->fresh()->cryptoTransaction;
        $this->assertNotNull($resolved);
        $this->assertEquals($quidaxTx->id, $resolved->quidax_transaction_id);

        $response = $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get(route('crypto-exchange.data', ['search' => ['value' => $ref]]));

        $response->assertOk();
        $rows = $response->json('data');
        $row = collect($rows)->firstWhere('transaction_reference', $ref);

        $this->assertNotNull($row);
        $this->assertStringContainsString('₦150,000.00', $row['amount']);
        $this->assertStringContainsString('Liquidated: 100 USDT', $row['amount']);
        $this->assertStringNotContainsString('₦100.00', $row['amount']);
        $this->assertStringContainsString('₦2,250.00', $row['platform_profit']);
        $this->assertStringContainsString('bg-info', $row['status']);
        $this->assertStringNotContainsString('bg-danger', $row['status']);
    }

    public function test_inflow_outflow_tracks_processing_withdrawals_true_net_sent_and_excludes_buys_swaps(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createUser();

        $ref = 'WDR-AUDIT-' . uniqid();
        $log = TransactionLog::create([
            'user_id'               => $user->id,
            'transaction_reference' => $ref,
            'amount'                => 52.5000, // Gross debited
            'charges'               => 1.5000,  // Platform markup
            'status'                => 'processing',
            'category'              => 'crypto_withdrawal',
            'type'                  => 'debit',
            'provider'              => 'quidax',
            'currency'              => 'USDT',
            'payload'               => [
                'net_sent'            => '50.00000000',
                'quidax_network_fee'  => '1.00000000',
                'platform_markup_fee' => '1.50000000',
                'gross_debited'       => '52.50000000',
            ],
        ]);

        QuidaxTransaction::create([
            'transaction_log_id'  => $log->id,
            'reference'           => $ref,
            'type'                => 'withdrawal',
            'amount'              => 52.5000,
            'currency'            => 'usdt',
            'network'             => 'trc20',
            'destination_address' => 'TExternalAddress123',
            'status'              => 'processing',
        ]);

        // Dashboard must include processing withdrawal in pendingWithdrawalsCount
        $dashboard = $this->actingAs($admin, 'admin')
            ->get(route('crypto.payout.transaction'));
        $dashboard->assertOk();
        $this->assertGreaterThanOrEqual(1, $dashboard->viewData('pendingWithdrawalsCount'));

        // DataTable must display Net Sent = 50.0000 USDT (not gross 52.5000) and bg-info for processing
        $response = $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get(route('crypto-transaction.data', ['search' => ['value' => $ref]]));

        $response->assertOk();
        $row = collect($response->json('data'))->firstWhere('transaction_reference', $ref);

        $this->assertNotNull($row);
        $this->assertStringContainsString('- 52.5 USDT', $row['amount']);
        $this->assertStringContainsString('Net Sent: 50 USDT', $row['amount']);
        $this->assertStringContainsString('bg-info', $row['status']);
        $this->assertStringNotContainsString('bg-danger', $row['status']);
    }

    public function test_swap_dashboard_includes_ngn_filter_and_datatable_reads_webhook_received_amount(): void
    {
        $admin = $this->createAdmin();
        $user = $this->createUser();

        $dashboard = $this->actingAs($admin, 'admin')
            ->get(route('crypto.swap.dasboard'));
        $dashboard->assertOk();

        $serviceIds = collect($dashboard->viewData('availableServices'))
            ->pluck('serviceID')
            ->map(fn ($id) => strtolower($id))
            ->all();
        $this->assertContains('ngn', $serviceIds);

        $ref = 'SWP-AUDIT-' . uniqid();
        $log = TransactionLog::create([
            'user_id'               => $user->id,
            'transaction_reference' => $ref,
            'amount'                => 150000.00,
            'charges'               => 0,
            'status'                => 'successful',
            'category'              => 'crypto_swap',
            'type'                  => 'debit',
            'provider'              => 'quidax',
            'currency'              => 'NGN',
        ]);

        // Webhook-settled shape where received_amount is top-level in payload
        QuidaxTransaction::create([
            'transaction_log_id' => $log->id,
            'reference'          => $ref,
            'type'               => 'swap',
            'amount'             => 150000.00,
            'from_currency'      => 'ngn',
            'to_currency'        => 'usdt',
            'currency'           => 'ngn',
            'network'            => 'internal',
            'status'             => 'successful',
            'payload'            => [
                'id'              => 'qdx-swap-999',
                'status'          => 'completed',
                'received_amount' => '98.5000',
            ],
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->get(route('crypto-swap.data', ['search' => ['value' => $ref]]));

        $response->assertOk();
        $row = collect($response->json('data'))->firstWhere('transaction_reference', $ref);

        $this->assertNotNull($row);
        $this->assertStringContainsString('150,000 NGN', $row['amount']);
        $this->assertStringContainsString('98.5 USDT', $row['amount']);
        $this->assertStringNotContainsString('Unknown Asset', $row['amount']);
    }

    public function test_admin_users_wallets_view_live_sync_and_audited_reconcile_with_in_flight_guard(): void
    {
        Config::set('services.quidax.base_url', 'https://quidax.test/api/v1/');
        Config::set('services.quidax.api_key', 'test_key');
        Config::set('services.quidax.secret_key', 'test_secret');

        $admin = $this->createAdmin();
        $user = $this->createUser();
        Wallet::create(['user_id' => $user->id, 'currency' => 'NGN', 'amount' => 25000.00]);

        $qdxUserId = 'qdx_sync_' . uniqid();
        QuidaxAccount::create([
            'user_id'        => $user->id,
            'quidax_user_id' => $qdxUserId,
            'email'          => $user->email,
            'first_name'     => $user->first_name,
            'last_name'      => $user->last_name,
        ]);

        $wallet = QuidaxWallet::create([
            'user_id'       => $user->id,
            'currency'      => 'trx',
            'amount'        => '10.00000000',
            'locked_amount' => '0.00000000',
            'status'        => 'active',
        ]);

        // 1. Unauthenticated blocked
        $this->get(route('crypto.users.wallets'))->assertRedirect(route('admin.login'));
        $this->get(route('crypto.users.wallets.data'))->assertRedirect(route('admin.login'));

        // 2. Authenticated admin can view list, query DataTables JSON & view user details
        $this->actingAs($admin, 'admin')
            ->get(route('crypto.users.wallets'))
            ->assertOk()
            ->assertSee('users-wallets-datatable');

        $this->actingAs($admin, 'admin')
            ->getJson(route('crypto.users.wallets.data', [
                'draw'   => 1,
                'start'  => 0,
                'length' => 25,
                'search' => ['value' => $user->email, 'regex' => false],
                'filter' => 'quidax_only',
            ]))
            ->assertOk()
            ->assertSee($user->email)
            ->assertSee($qdxUserId);

        $this->actingAs($admin, 'admin')
            ->get(route('crypto.users.wallets.show', $user->id))
            ->assertOk()
            ->assertSee($qdxUserId);

        // 3. Safe Live Sync updates provider_reported_balance ONLY (leaves local amount = 10)
        Http::fake([
            "https://quidax.test/api/v1/users/{$qdxUserId}/wallets*" => Http::response([
                'status' => 'success',
                'data'   => [
                    ['currency' => 'trx', 'balance' => '25.50000000'],
                ],
            ], 200),
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('crypto.users.wallets.sync', $user->id))
            ->assertRedirect(route('crypto.users.wallets.show', $user->id));

        $wallet->refresh();
        $this->assertEquals('10.00000000', number_format((float) $wallet->amount, 8, '.', ''));
        $this->assertEquals('25.50000000', number_format((float) $wallet->provider_reported_balance, 8, '.', ''));

        // 4. Reconcile MUST block when an open processing Quidax tx exists for TRX
        $openTx = TransactionLog::create([
            'user_id'               => $user->id,
            'transaction_reference' => 'OPEN-TRX-' . uniqid(),
            'amount'                => 5,
            'status'                => 'processing',
            'category'              => 'crypto_withdrawal',
            'type'                  => 'debit',
            'provider'              => 'quidax',
            'currency'              => 'TRX',
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('crypto.users.wallets.reconcile', $user->id), [
                'currency' => 'trx',
                'reason'   => 'Trying to sync while tx in flight',
            ])
            ->assertSessionHas('error');

        $this->assertEquals('10.00000000', number_format((float) $wallet->fresh()->amount, 8, '.', ''));

        // 5. Once open tx finishes, Reconcile succeeds and logs an audit TransactionLog
        $openTx->update(['status' => 'successful']);

        $this->actingAs($admin, 'admin')
            ->post(route('crypto.users.wallets.reconcile', $user->id), [
                'currency' => 'trx',
                'reason'   => 'Verified missed TRX deposit on Quidax dashboard',
            ])
            ->assertRedirect(route('crypto.users.wallets.show', $user->id))
            ->assertSessionHas('success');

        $this->assertEquals('25.50000000', number_format((float) $wallet->fresh()->amount, 8, '.', ''));

        $auditLog = TransactionLog::where('user_id', $user->id)
            ->where('category', 'admin_balance_reconciliation')
            ->latest('id')
            ->first();
        $this->assertNotNull($auditLog);
        $this->assertNull($auditLog->wallet_id);
        $this->assertEquals('credit', $auditLog->type);
        $this->assertEquals('15.50000000', number_format((float) $auditLog->amount, 8, '.', ''));
    }

    public function test_admin_transaction_raw_details_returns_unwrapped_json_and_blocks_guests(): void
    {
        $admin = $this->createAdmin();
        $user  = $this->createUser();

        // 1. Double-encoded provider_response + payload + vtpass_webhook_data
        $tx1 = TransactionLog::create([
            'user_id'               => $user->id,
            'transaction_reference' => 'RAW-DETAIL-1-' . uniqid(),
            'amount'                => 5000,
            'status'                => 'successful',
            'category'              => 'airtime',
            'service_type'          => 'airtime',
            'type'                  => 'debit',
            'provider'              => 'vtpass',
            'currency'              => 'NGN',
            'provider_response'     => json_encode(['code' => '000', 'response_description' => 'TRANSACTION SUCCESSFUL']),
            'payload'               => ['phone' => '08012345678', 'serviceID' => 'mtn'],
            'vtpass_webhook_data'   => ['type' => 'transaction-update', 'status' => 'delivered'],
        ]);

        // 2. Null provider_response with data in payload (e.g. Nomba/KoraPay/in-app transfer)
        $tx2 = TransactionLog::create([
            'user_id'               => $user->id,
            'transaction_reference' => 'RAW-DETAIL-2-' . uniqid(),
            'amount'                => 12000,
            'status'                => 'successful',
            'category'              => 'external_bank_transfer',
            'service_type'          => 'external_bank_transfer',
            'type'                  => 'debit',
            'provider'              => 'nomba',
            'currency'              => 'NGN',
            'provider_response'     => null,
            'payload'               => ['accountNumber' => '0123456789', 'bankCode' => '058', 'narration' => 'Rent'],
        ]);

        // Guest blocked
        $this->get(route('admin.transactions.raw-details', $tx1->id))
            ->assertRedirect(route('admin.login'));

        // Authenticated admin gets fully unwrapped JSON for tx1
        $this->actingAs($admin, 'admin')
            ->getJson(route('admin.transactions.raw-details', $tx1->id))
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('resolved_provider_response.code', '000')
            ->assertJsonPath('payload.serviceID', 'mtn')
            ->assertJsonPath('vtpass_webhook_data.status', 'delivered');

        // Authenticated admin gets payload fallback in resolved_provider_response for tx2 (never N/A)
        $this->actingAs($admin, 'admin')
            ->getJson(route('admin.transactions.raw-details', $tx2->id))
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('resolved_provider_response.accountNumber', '0123456789')
            ->assertJsonPath('payload.bankCode', '058');
    }
}
