<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminDashboardMetricsTest extends TestCase
{
    use DatabaseTransactions;

    private function createUserWithWallet(string $amount = '5000.00', string $locked = '1000.00'): array
    {
        $user = User::factory()->create();
        $wallet = Wallet::create([
            'user_id' => $user->id,
            'amount' => $amount,
            'locked_amount' => $locked,
            'status' => 'active',
        ]);

        return [$user, $wallet];
    }

    private function logTx(array $overrides): TransactionLog
    {
        return TransactionLog::create(array_merge([
            'transaction_reference' => 'TX-' . Str::upper(Str::random(12)),
            'type' => 'credit',
            'category' => 'deposit',
            'provider' => 'nomba',
            'currency' => 'NGN',
            'amount' => '100.00',
            'amount_before' => '0.00',
            'amount_after' => '100.00',
            'status' => 'successful',
            'description' => 'Test transaction',
        ], $overrides));
    }

    public function test_treasury_inflow_and_outflow_scope_ngn_and_exclude_internal_and_passthrough(): void
    {
        $baselineInflow = TransactionLog::totalCashInflow();
        $baselineOutflow = TransactionLog::totalCashOutflow();
        $baselineReferral = TransactionLog::totalReferralCredits();

        [$user, $wallet] = $this->createUserWithWallet('10000.00', '2000.00');

        // Included NGN inflows
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'credit', 'category' => 'external_bank_deposit', 'amount' => '15000.50', 'status' => 'successful', 'currency' => 'NGN']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'credit', 'category' => 'crypto_sell', 'amount' => '4500.25', 'status' => 'completed', 'currency' => 'NGN']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'credit', 'category' => 'gift_card', 'amount' => '2000.00', 'status' => 'success', 'currency' => 'NGN']);

        // Excluded inflows: non-NGN, internal P2P, refund, referral, fee sweep, pass-through
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'credit', 'category' => 'deposit', 'amount' => '9999.00', 'status' => 'successful', 'currency' => 'USDT']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'credit', 'category' => 'wallet_transfer_in', 'amount' => '3000.00', 'status' => 'successful']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'credit', 'category' => 'refund', 'amount' => '1000.00', 'status' => 'successful']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'credit', 'category' => 'referral', 'amount' => '500.00', 'status' => 'successful']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'credit', 'category' => 'platform_fee_sweep', 'amount' => '250.00', 'status' => 'successful']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => null, 'type' => 'credit', 'category' => 'crypto_payout', 'amount' => '8000.00', 'status' => 'successful']);

        // Included NGN outflows
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'debit', 'category' => 'external_bank_transfer', 'amount' => '5000.00', 'status' => 'successful']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'debit', 'category' => 'airtime', 'provider' => 'sugo_africa', 'amount' => '1000.25', 'status' => 'success']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'debit', 'category' => 'electricity', 'provider' => 'vtpass', 'amount' => '2500.00', 'status' => 'completed']);

        // Excluded outflows: non-NGN, internal P2P, capital lock, fee sweep, pass-through (wallet_id = null)
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'debit', 'category' => 'external_bank_transfer', 'amount' => '7777.00', 'status' => 'successful', 'currency' => 'USD']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'debit', 'category' => 'wallet_transfer_out', 'amount' => '3000.00', 'status' => 'successful']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'debit', 'category' => 'capital_lock', 'amount' => '4000.00', 'status' => 'successful']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'debit', 'category' => 'platform_fee_sweep', 'amount' => '100.00', 'status' => 'successful']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => null, 'type' => 'debit', 'category' => 'external_bank_transfer', 'amount' => '9000.00', 'status' => 'successful']);

        $expectedInflow = bcadd($baselineInflow, '21500.75', 2);
        $expectedOutflow = bcadd($baselineOutflow, '8500.25', 2);
        $expectedReferral = bcadd($baselineReferral, '500.00', 2);

        $this->assertSame($expectedInflow, TransactionLog::totalCashInflow());
        $this->assertSame($expectedOutflow, TransactionLog::totalCashOutflow());
        $this->assertSame($expectedReferral, TransactionLog::totalReferralCredits());
    }

    public function test_payment_rails_today_accurately_count_failed_transfers_refunds_and_multi_provider_bills(): void
    {
        $baseSuccessTx = TransactionLog::countSuccessfulBankTransfersToday();
        $baseFailedTx = TransactionLog::countFailedBankTransfersToday();
        $baseRefunds = TransactionLog::countFailedTransferRefundsToday();
        $baseBills = TransactionLog::countSuccessfulBillTransactionsToday();

        [$user, $wallet] = $this->createUserWithWallet();

        // Successful & failed external_bank_transfer today
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'debit', 'category' => 'external_bank_transfer', 'status' => 'completed']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'debit', 'category' => 'external_bank_transfer', 'status' => 'failed']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'debit', 'category' => 'bank_transfer_reversed', 'status' => 'reversed']);

        // Refunds across settled statuses
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'credit', 'category' => 'refund', 'status' => 'success']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'credit', 'category' => 'reversal', 'status' => 'completed']);

        // Multi-provider bills (VTpass + Sugo)
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'debit', 'category' => 'airtime', 'provider' => 'vtpass', 'status' => 'successful']);
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'debit', 'category' => 'data', 'provider' => 'sugo_africa', 'status' => 'completed']);
        // Non-bill on shared provider (Sugo crypto_sell) must NOT count as bill
        $this->logTx(['user_id' => $user->id, 'wallet_id' => $wallet->id, 'type' => 'credit', 'category' => 'crypto_sell', 'provider' => 'sugo_africa', 'status' => 'successful']);

        $this->assertSame($baseSuccessTx + 1, TransactionLog::countSuccessfulBankTransfersToday());
        $this->assertSame($baseFailedTx + 2, TransactionLog::countFailedBankTransfersToday());
        $this->assertSame($baseRefunds + 2, TransactionLog::countFailedTransferRefundsToday());
        $this->assertSame($baseBills + 2, TransactionLog::countSuccessfulBillTransactionsToday());
    }

    public function test_authenticated_admin_dashboard_renders_treasury_and_product_verticals(): void
    {
        $admin = Admin::create([
            'first_name' => 'Dashboard',
            'last_name' => 'Admin',
            'email' => 'dashboard-metrics-' . Str::random(6) . '@payking.test',
            'password' => bcrypt('password'),
            'role' => 'super-admin',
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin, 'admin')->get('/admin');

        $response->assertStatus(200)
            ->assertSee('User Wallet Liability')
            ->assertSee('Net Cash Flow')
            ->assertSee('Total Cash Inflow')
            ->assertSee('Total Cash Outflow')
            ->assertSee('Product Verticals');
    }
}
