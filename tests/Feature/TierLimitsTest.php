<?php

namespace Tests\Feature;

use App\Models\Tier;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class TierLimitsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default'                     => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);

        DB::purge('sqlite');
        DB::reconnect('sqlite');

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
            $table->string('account_level')->default('Tier 1');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_account_restricted')->default(false);
            $table->boolean('is_ban')->default(false);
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

        Schema::create('user_devices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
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

        Schema::create('transaction_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('wallet_id')->nullable();
            $table->string('transaction_reference')->nullable();
            $table->string('type')->nullable();
            $table->string('category')->nullable();
            $table->string('service_type')->nullable();
            $table->decimal('amount', 20, 2)->default(0);
            $table->string('status')->default('pending');
            $table->string('provider')->nullable();
            $table->timestamps();
        });

        Tier::create(['name' => 'Tier 1', 'daily_limit' => '50000.00', 'wallet_balance' => '300000.00']);
        Tier::create(['name' => 'Tier 3', 'daily_limit' => '5000000.00', 'wallet_balance' => null]);
    }

    private function makeUser(string $tierName = 'Tier 1', string $balance = '100000.00', string $walletStatus = 'active', bool $exceeded = false): array
    {
        $user = User::forceCreate([
            'first_name'    => 'Jane',
            'last_name'     => 'Doe',
            'email'         => Str::uuid() . '@example.com',
            'password'      => bcrypt('secret'),
            'account_level' => $tierName,
            'is_active'     => true,
        ]);

        $wallet = Wallet::forceCreate([
            'user_id'            => $user->id,
            'amount'             => $balance,
            'status'             => $walletStatus,
            'has_exceeded_limit' => $exceeded,
        ]);

        return [$user, $wallet];
    }

    public function test_blocks_when_wallet_balance_exceeds_tier_limit_and_prompts_upgrade(): void
    {
        [$user, $wallet] = $this->makeUser('Tier 1', '350000.00'); // Tier 1 cap is 300,000

        $result = TransactionLog::checkLimits($user, '10000.00', $wallet);

        $this->assertFalse($result[0]);
        $this->assertStringContainsString('upgrade your account tier', $result[1]);
        $this->assertSame('WALLET_LIMIT_EXCEEDED', $result[2]['error_code']);
        $this->assertSame('upgrade_tier', $result[2]['action']);
        $this->assertSame(50000.0, $result[2]['excess_amount']);
    }

    public function test_unlimited_wallet_balance_tier_is_allowed(): void
    {
        [$user, $wallet] = $this->makeUser('Tier 3', '10000000.00'); // wallet_balance = null

        $result = TransactionLog::checkLimits($user, '100000.00', $wallet);

        $this->assertTrue($result[0]);
        $this->assertNull($result[1]);
    }

    public function test_blocks_when_daily_limit_exceeded_and_prompts_upgrade_with_remaining_quota(): void
    {
        [$user, $wallet] = $this->makeUser('Tier 1', '100000.00'); // daily limit = 50,000

        // User already transacted 40,000 today (successful debit)
        TransactionLog::forceCreate([
            'user_id'    => $user->id,
            'wallet_id'  => $wallet->id,
            'type'       => 'debit',
            'category'   => 'external_bank_transfer',
            'amount'     => '40000.00',
            'status'     => 'successful',
            'created_at' => now(),
        ]);

        // Failed debit, credit deposit, and fee charge must NOT count toward daily limit
        TransactionLog::forceCreate([
            'user_id'    => $user->id,
            'wallet_id'  => $wallet->id,
            'type'       => 'debit',
            'category'   => 'external_bank_transfer',
            'amount'     => '25000.00',
            'status'     => 'failed',
            'created_at' => now(),
        ]);
        TransactionLog::forceCreate([
            'user_id'    => $user->id,
            'wallet_id'  => $wallet->id,
            'type'       => 'debit',
            'category'   => 'charges',
            'amount'     => '50.00',
            'status'     => 'successful',
            'created_at' => now(),
        ]);
        TransactionLog::forceCreate([
            'user_id'    => $user->id,
            'wallet_id'  => $wallet->id,
            'type'       => 'credit',
            'category'   => 'external_bank_deposit',
            'amount'     => '100000.00',
            'status'     => 'successful',
            'created_at' => now(),
        ]);

        // 10,000 fits exactly within the remaining 10,000 quota
        $ok = TransactionLog::checkLimits($user, '10000.00', $wallet);
        $this->assertTrue($ok[0]);

        // 15,000 exceeds remaining 10,000 quota -> blocked with upgrade prompt
        $blocked = TransactionLog::checkLimits($user, '15000.00', $wallet);
        $this->assertFalse($blocked[0]);
        $this->assertStringContainsString('upgrade your account tier', $blocked[1]);
        $this->assertStringContainsString('10,000.00', $blocked[1]);
        $this->assertSame('DAILY_LIMIT_EXCEEDED', $blocked[2]['error_code']);
        $this->assertSame('upgrade_tier', $blocked[2]['action']);
        $this->assertSame(10000.0, $blocked[2]['remaining_quota']);
    }

    public function test_locked_wallet_due_to_limit_breach_prompts_upgrade(): void
    {
        [$user, $wallet] = $this->makeUser('Tier 1', '200000.00', 'locked', true);

        $result = TransactionLog::checkLimits($user, '5000.00', $wallet);

        $this->assertFalse($result[0]);
        $this->assertStringContainsString('upgrade your account tier', $result[1]);
        $this->assertSame('WALLET_LIMIT_EXCEEDED', $result[2]['error_code']);
        $this->assertSame('upgrade_tier', $result[2]['action']);
    }
}
