<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminTransactionRevenueTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite' && !Schema::hasTable('transaction_logs')) {
            Schema::create('admins', function (Blueprint $table) {
                $table->id();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('email')->unique();
                $table->string('password');
                $table->string('role')->default('super-admin');
                $table->boolean('is_active')->default(true);
                $table->text('permissions')->nullable();
                $table->timestamps();
            });

            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('first_name')->nullable();
                $table->string('last_name')->nullable();
                $table->string('email')->unique();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
                $table->string('phone')->nullable();
                $table->string('pin')->nullable();
                $table->string('username')->nullable();
                $table->rememberToken();
                $table->softDeletes();
                $table->timestamps();
            });

            Schema::create('wallets', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->decimal('amount', 20, 2)->default(0);
                $table->decimal('locked_amount', 20, 2)->default(0);
                $table->string('status')->default('active');
                $table->timestamps();
            });

            Schema::create('transaction_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('wallet_id')->nullable();
                $table->string('transaction_reference')->unique();
                $table->string('type')->nullable();
                $table->string('category')->nullable();
                $table->string('service_type')->nullable();
                $table->string('provider')->nullable();
                $table->string('channel')->nullable();
                $table->string('currency')->default('NGN');
                $table->decimal('amount', 20, 2)->default(0);
                $table->decimal('charges', 20, 2)->default(0);
                $table->decimal('amount_before', 20, 2)->default(0);
                $table->decimal('amount_after', 20, 2)->default(0);
                $table->string('status')->default('pending');
                $table->string('description')->nullable();
                $table->text('payload')->nullable();
                $table->string('image')->nullable();
                $table->string('idempotency_key')->nullable();
                $table->timestamps();
            });

            Schema::create('roles', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();
            });

            Schema::create('model_has_roles', function (Blueprint $table) {
                $table->unsignedBigInteger('role_id');
                $table->string('model_type');
                $table->unsignedBigInteger('model_id');
            });

            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->string('notifiable_type');
                $table->unsignedBigInteger('notifiable_id');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });

            Schema::create('account_deletion_requests', function (Blueprint $table) {
                $table->id();
                $table->string('status')->default('pending');
                $table->softDeletes();
                $table->timestamps();
            });

            Schema::create('settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->text('value')->nullable();
                $table->timestamps();
            });

            Schema::create('permissions', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('guard_name');
                $table->timestamps();
            });
        }
    }

    private function createAdmin(): Admin
    {
        return Admin::create([
            'first_name' => 'Revenue',
            'last_name' => 'Auditor',
            'email' => 'rev-audit-' . Str::lower(Str::random(6)) . '@payking.test',
            'password' => bcrypt('password'),
            'role' => 'super-admin',
            'is_active' => true,
        ]);
    }

    private function createUserAndWallet(): array
    {
        $user = User::factory()->create();
        $wallet = Wallet::create([
            'user_id' => $user->id,
            'amount' => '25000.00',
            'locked_amount' => '0.00',
            'status' => 'active',
        ]);

        return [$user, $wallet];
    }

    private function logTx(array $overrides): TransactionLog
    {
        return TransactionLog::create(array_merge([
            'transaction_reference' => 'REV-' . Str::upper(Str::random(12)),
            'type' => 'debit',
            'category' => 'external_bank_transfer',
            'provider' => 'nomba',
            'currency' => 'NGN',
            'amount' => '1000.00',
            'charges' => '0.00',
            'amount_before' => '25000.00',
            'amount_after' => '24000.00',
            'status' => 'successful',
            'description' => 'Revenue test entry',
        ], $overrides));
    }

    public function test_transaction_revenue_calculates_ledger_and_inline_charges_without_double_counting_volume_and_excludes_usd_and_failed(): void
    {
        $admin = $this->createAdmin();
        [$user, $wallet] = $this->createUserAndWallet();

        // Capture baseline before inserting test rows
        $baselineResponse = $this->actingAs($admin, 'admin')->get('/admin/transaction-revenues');
        $baselineResponse->assertStatus(200);
        $baselineStats = $baselineResponse->viewData('stats');

        // 1. Separate fee ledger rows (category = 'charges'): add to total_charges ONLY, NOT total_volume
        $ledgerFee1 = $this->logTx([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'category' => 'charges',
            'provider' => 'nomba',
            'amount' => '150.50',
            'charges' => '0.00',
            'status' => 'successful',
        ]);

        $this->logTx([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'category' => 'charges',
            'provider' => 'safehaven',
            'amount' => '49.50',
            'charges' => '0.00',
            'status' => 'completed',
        ]);

        // 2. Inline charges > 0 across categories & settled statuses: add to BOTH total_charges and total_volume
        $this->logTx([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'category' => 'external_bank_transfer',
            'provider' => 'safehaven',
            'amount' => '5000.00',
            'charges' => '50.00',
            'status' => 'successful',
        ]);

        $completedInline = $this->logTx([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'type' => 'credit',
            'category' => 'crypto_sell',
            'provider' => 'breet',
            'amount' => '10000.00',
            'charges' => '250.00',
            'status' => 'completed',
        ]);

        $this->logTx([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'category' => 'airtime',
            'provider' => 'sugo_africa',
            'amount' => '2000.00',
            'charges' => '20.00',
            'status' => 'success',
        ]);

        // 3. Excluded rows: non-NGN (USD), failed status, and zero-fee non-charges row
        $this->logTx([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'category' => 'external_bank_transfer',
            'currency' => 'USD',
            'amount' => '9000.00',
            'charges' => '900.00',
            'status' => 'successful',
        ]);

        $this->logTx([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'category' => 'external_bank_transfer',
            'currency' => 'NGN',
            'amount' => '8000.00',
            'charges' => '80.00',
            'status' => 'failed',
        ]);

        $this->logTx([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'category' => 'deposit',
            'currency' => 'NGN',
            'amount' => '4000.00',
            'charges' => '0.00',
            'status' => 'successful',
        ]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/transaction-revenues');
        $response->assertStatus(200)
            ->assertSee('Transaction Charges');

        $stats = $response->viewData('stats');

        // Expected delta:
        // Charges = 150.50 + 49.50 + 50.00 + 250.00 + 20.00 = 520.00
        // Volume  = 0 + 0 + 5000.00 + 10000.00 + 2000.00 = 17000.00
        // Settled count delta = 5, Total attempts delta = 6 (5 settled + 1 failed NGN fee-bearing row)
        $this->assertEqualsWithDelta($baselineStats['total_charges'] + 520.00, $stats['total_charges'], 0.001);
        $this->assertEqualsWithDelta($baselineStats['total_volume'] + 17000.00, $stats['total_volume'], 0.001);
        $this->assertSame($baselineStats['successful_count'] + 5, $stats['successful_count']);
        $this->assertSame($baselineStats['total_count'] + 6, $stats['total_count']);

        // 4. Verify DataTables AJAX formatting
        $dtResponse = $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->getJson('/transaction-logs/data?draw=1');

        $dtResponse->assertStatus(200);
        $rows = collect($dtResponse->json('data'));

        $ledgerRow = $rows->first(fn ($r) => str_contains($r['transaction_reference'], $ledgerFee1->transaction_reference));
        $this->assertNotNull($ledgerRow);
        $this->assertStringContainsString('Fee Ledger Entry', $ledgerRow['amount']);
        $this->assertStringContainsString('₦150.50', $ledgerRow['charges']);
        $this->assertStringContainsString('Charges (NOMBA)', $ledgerRow['category']);
        $this->assertStringContainsString('bg-success', $ledgerRow['status']);

        $completedRow = $rows->first(fn ($r) => str_contains($r['transaction_reference'], $completedInline->transaction_reference));
        $this->assertNotNull($completedRow);
        $this->assertStringContainsString('₦10,000.00', $completedRow['amount']);
        $this->assertStringContainsString('₦250.00', $completedRow['charges']);
        $this->assertStringContainsString('bg-success', $completedRow['status']);
        $this->assertStringNotContainsString('bg-warning', $completedRow['status']);
    }
}
