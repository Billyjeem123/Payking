<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminActivityLog;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\AdminWalletFundedNotification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminWalletFundingTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            if (!Schema::hasTable('admins')) {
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
            }

            if (!Schema::hasTable('users')) {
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
                    $table->string('account_level')->default('tier_1');
                    $table->string('role')->default('user');
                    $table->string('account_type')->default('email');
                    $table->boolean('is_active')->default(true);
                    $table->boolean('is_ban')->default(false);
                    $table->boolean('is_account_restricted')->default(false);
                    $table->rememberToken();
                    $table->softDeletes();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('wallets')) {
                Schema::create('wallets', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('user_id');
                    $table->decimal('amount', 20, 2)->default(0);
                    $table->decimal('locked_amount', 20, 2)->default(0);
                    $table->string('status')->default('active');
                    $table->boolean('has_exceeded_limit')->default(false);
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('transaction_logs')) {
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
                    $table->text('provider_response')->nullable();
                    $table->string('image')->nullable();
                    $table->string('idempotency_key')->nullable();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('user_activity_logs')) {
                Schema::create('user_activity_logs', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('user_id')->nullable();
                    $table->string('activity');
                    $table->text('description')->nullable();
                    $table->string('page_url')->nullable();
                    $table->text('properties')->nullable();
                    $table->string('ip_address')->nullable();
                    $table->text('user_agent')->nullable();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('admin_activity_logs')) {
                Schema::create('admin_activity_logs', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('user_id')->nullable();
                    $table->string('activity');
                    $table->text('description')->nullable();
                    $table->string('page_url')->nullable();
                    $table->text('properties')->nullable();
                    $table->string('ip_address')->nullable();
                    $table->text('user_agent')->nullable();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('roles')) {
                Schema::create('roles', function (Blueprint $table) {
                    $table->id();
                    $table->string('name');
                    $table->string('guard_name');
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('model_has_roles')) {
                Schema::create('model_has_roles', function (Blueprint $table) {
                    $table->unsignedBigInteger('role_id');
                    $table->string('model_type');
                    $table->unsignedBigInteger('model_id');
                });
            }

            if (!Schema::hasTable('permissions')) {
                Schema::create('permissions', function (Blueprint $table) {
                    $table->id();
                    $table->string('name');
                    $table->string('guard_name');
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('model_has_permissions')) {
                Schema::create('model_has_permissions', function (Blueprint $table) {
                    $table->unsignedBigInteger('permission_id');
                    $table->string('model_type');
                    $table->unsignedBigInteger('model_id');
                });
            }

            if (!Schema::hasTable('role_has_permissions')) {
                Schema::create('role_has_permissions', function (Blueprint $table) {
                    $table->unsignedBigInteger('permission_id');
                    $table->unsignedBigInteger('role_id');
                });
            }

            if (!Schema::hasTable('notifications')) {
                Schema::create('notifications', function (Blueprint $table) {
                    $table->uuid('id')->primary();
                    $table->string('type');
                    $table->string('notifiable_type');
                    $table->unsignedBigInteger('notifiable_id');
                    $table->text('data');
                    $table->timestamp('read_at')->nullable();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('account_deletion_requests')) {
                Schema::create('account_deletion_requests', function (Blueprint $table) {
                    $table->id();
                    $table->string('status')->default('pending');
                    $table->softDeletes();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('settings')) {
                Schema::create('settings', function (Blueprint $table) {
                    $table->id();
                    $table->string('key')->unique();
                    $table->text('value')->nullable();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('kyc')) {
                Schema::create('kyc', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('user_id');
                    $table->string('tier')->nullable();
                    $table->string('status')->nullable();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('virtual_accounts')) {
                Schema::create('virtual_accounts', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('user_id');
                    $table->string('account_name')->nullable();
                    $table->string('bank_name')->nullable();
                    $table->string('account_number')->nullable();
                    $table->string('provider')->default('safehaven');
                    $table->timestamps();
                });
            }
        }
    }

    public function test_admin_can_view_wallet_funding_page(): void
    {
        $admin = Admin::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'wallet-admin@payking.test',
            'password' => bcrypt('secret123'),
            'role' => 'super-admin',
            'is_active' => true,
        ]);

        $user = User::create([
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'email' => 'ada@payking.test',
            'phone' => '08012345678',
            'password' => bcrypt('secret123'),
        ]);

        Wallet::create([
            'user_id' => $user->id,
            'amount' => '12500.00',
            'locked_amount' => '500.00',
            'status' => 'active',
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->get('/admin/wallet-funding');

        $response->assertStatus(200)
            ->assertSee('Wallet Funding')
            ->assertSee('ada@payking.test');
    }

    public function test_admin_can_credit_and_debit_wallet_with_exact_math_and_optional_notification(): void
    {
        Notification::fake();

        $admin = Admin::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'fund-admin@payking.test',
            'password' => bcrypt('secret123'),
            'role' => 'super-admin',
            'is_active' => true,
        ]);

        $user = User::create([
            'first_name' => 'Chidi',
            'last_name' => 'Okeke',
            'email' => 'chidi@payking.test',
            'phone' => '08098765432',
            'password' => bcrypt('secret123'),
        ]);

        $wallet = Wallet::create([
            'user_id' => $user->id,
            'amount' => '1000.00',
            'locked_amount' => '200.00',
            'status' => 'active',
        ]);

        // 1. Credit wallet with empty description & send_notification checked
        $creditResponse = $this->actingAs($admin, 'admin')
            ->from('/admin/wallet-funding')
            ->post(route('admin.wallet.fund'), [
                'user_id' => $user->id,
                'amount' => '2500.50',
                'transaction_type' => 'credit',
                'funding_type' => 'top_up',
                'description' => null,
                'send_notification' => '1',
            ]);

        $creditResponse->assertRedirect('/admin/wallet-funding')
            ->assertSessionHas('success', 'Wallet successfully credited.');

        $wallet->refresh();
        $this->assertSame('3500.50', number_format((float) $wallet->amount, 2, '.', ''));

        $creditLog = TransactionLog::where('user_id', $user->id)
            ->where('type', 'credit')
            ->latest('id')
            ->first();

        $this->assertNotNull($creditLog);
        $this->assertSame('top_up', $creditLog->category);
        $this->assertSame('1000.00', number_format((float) $creditLog->amount_before, 2, '.', ''));
        $this->assertSame('3500.50', number_format((float) $creditLog->amount_after, 2, '.', ''));
        $this->assertSame($admin->id, $creditLog->provider_response['admin_id'] ?? null);

        Notification::assertSentTo($user, AdminWalletFundedNotification::class);
        $this->assertTrue(AdminActivityLog::where('user_id', $admin->id)->exists());

        // 2. Debit exceeding available balance (3500.50 - 200.00 locked = 3300.50 available) is rejected
        $overDebitResponse = $this->actingAs($admin, 'admin')
            ->from('/admin/wallet-funding')
            ->post(route('admin.wallet.fund'), [
                'user_id' => $user->id,
                'amount' => '3400.00',
                'transaction_type' => 'debit',
                'funding_type' => 'admin_reversal',
                'description' => 'Attempted over-debit',
            ]);

        $overDebitResponse->assertRedirect('/admin/wallet-funding')
            ->assertSessionHas('error', 'Insufficient available wallet balance.');

        $wallet->refresh();
        $this->assertSame('3500.50', number_format((float) $wallet->amount, 2, '.', ''));

        // 3. Valid debit with send_notification unchecked does not send email notification
        Notification::fake();

        $debitResponse = $this->actingAs($admin, 'admin')
            ->from('/admin/wallet-funding')
            ->post(route('admin.wallet.fund'), [
                'user_id' => $user->id,
                'amount' => '500.50',
                'transaction_type' => 'debit',
                'funding_type' => 'admin_reversal',
                'description' => 'Reversal of duplicate deposit',
            ]);

        $debitResponse->assertRedirect('/admin/wallet-funding')
            ->assertSessionHas('success', 'Wallet successfully debited.');

        $wallet->refresh();
        $this->assertSame('3000.00', number_format((float) $wallet->amount, 2, '.', ''));
        Notification::assertNothingSent();
    }

    public function test_admin_can_view_user_full_information_page_without_removed_card_or_usdt_relations(): void
    {
        $admin = Admin::create([
            'first_name' => 'Super',
            'last_name' => 'Admin',
            'email' => 'info-admin@payking.test',
            'password' => bcrypt('secret123'),
            'role' => 'super-admin',
            'is_active' => true,
        ]);

        $user = User::create([
            'first_name' => 'Ngozi',
            'last_name' => 'Eze',
            'email' => 'ngozi@payking.test',
            'phone' => '08011223344',
            'password' => bcrypt('secret123'),
            'account_level' => 'tier_1',
        ]);

        Wallet::create([
            'user_id' => $user->id,
            'amount' => '8500.00',
            'locked_amount' => '0.00',
            'status' => 'active',
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->get("/admin/user-management/{$user->id}");

        $response->assertStatus(200)
            ->assertSee('Ngozi Eze')
            ->assertSee('Virtual Accounts');
    }
}
