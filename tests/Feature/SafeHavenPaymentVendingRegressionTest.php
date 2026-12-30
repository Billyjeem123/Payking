<?php

namespace Tests\Feature;

use App\Models\Settings;
use App\Models\TransactionFee;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\VirtualAccount;
use App\Models\Wallet;
use App\Services\PaymentVendingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class SafeHavenPaymentVendingRegressionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() === 'sqlite') {
            if (!Schema::hasTable('users')) {
                Schema::create('users', function (Blueprint $table) {
                    $table->id();
                    $table->string('first_name')->nullable();
                    $table->string('last_name')->nullable();
                    $table->string('email')->unique();
                    $table->timestamp('email_verified_at')->nullable();
                    $table->string('password')->nullable();
                    $table->string('phone')->nullable();
                    $table->string('pin')->nullable();
                    $table->string('status')->default('active');
                    $table->string('kyc_status')->default('verified');
                    $table->string('account_level')->default('tier_1');
                    $table->boolean('is_active')->default(true);
                    $table->boolean('is_account_restricted')->default(false);
                    $table->boolean('is_ban')->default(false);
                    $table->string('device_token')->nullable();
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

            if (!Schema::hasTable('virtual_accounts')) {
                Schema::create('virtual_accounts', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('user_id');
                    $table->string('account_number');
                    $table->string('account_name')->nullable();
                    $table->string('bank_name')->nullable();
                    $table->string('provider')->default('safehaven');
                    $table->text('meta')->nullable();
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

            if (!Schema::hasTable('tiers')) {
                Schema::create('tiers', function (Blueprint $table) {
                    $table->id();
                    $table->string('name');
                    $table->decimal('daily_limit', 20, 2)->default(500000);
                    $table->decimal('wallet_balance', 20, 2)->default(5000000);
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('transaction_fees')) {
                Schema::create('transaction_fees', function (Blueprint $table) {
                    $table->id();
                    $table->string('provider');
                    $table->string('type');
                    $table->decimal('min', 20, 2)->default(0);
                    $table->decimal('max', 20, 2)->default(10000000);
                    $table->decimal('fee', 20, 2)->default(0);
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('platform_fees')) {
                Schema::create('platform_fees', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('transaction_id')->nullable();
                    $table->unsignedBigInteger('user_id')->nullable();
                    $table->decimal('fee_amount', 20, 2)->default(0);
                    $table->decimal('fee_percentage', 10, 2)->default(0);
                    $table->string('provider')->nullable();
                    $table->string('transaction_type')->nullable();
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
                    $table->string('fee_sweep_status')->nullable();
                    $table->string('subsidy_status')->nullable();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('safe_haven_transactions')) {
                Schema::create('safe_haven_transactions', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('transaction_log_id')->nullable();
                    $table->string('reference')->nullable();
                    $table->string('merchant_tx_ref')->nullable();
                    $table->string('order_id')->nullable();
                    $table->decimal('amount', 20, 2)->default(0);
                    $table->string('status')->nullable();
                    $table->string('session_id')->nullable();
                    $table->string('safe_haven_transaction_id')->nullable();
                    $table->string('payment_reference')->nullable();
                    $table->string('name_enquiry_reference')->nullable();
                    $table->string('transfer_type')->nullable();
                    $table->string('provider')->nullable();
                    $table->string('provider_channel')->nullable();
                    $table->string('credit_account_name')->nullable();
                    $table->string('credit_account_number')->nullable();
                    $table->string('debit_account_name')->nullable();
                    $table->string('debit_account_number')->nullable();
                    $table->string('narration')->nullable();
                    $table->string('response_code')->nullable();
                    $table->text('response_message')->nullable();
                    $table->boolean('is_reversed')->default(false);
                    $table->string('reversal_reference')->nullable();
                    $table->timestamp('approved_at')->nullable();
                    $table->text('metadata')->nullable();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('idempotency_records')) {
                Schema::create('idempotency_records', function (Blueprint $table) {
                    $table->id();
                    $table->string('scope_hash');
                    $table->string('key_hash');
                    $table->string('request_hash');
                    $table->string('status')->default('processing');
                    $table->integer('response_status')->nullable();
                    $table->text('response_headers')->nullable();
                    $table->longText('response_body')->nullable();
                    $table->timestamp('expires_at')->nullable();
                    $table->timestamps();
                });
            }
        }

        config([
            'services.safehaven_api.base_url' => 'https://api.safehavenmfb.test',
            'services.safehaven_api.client_id' => 'sh-test-client-id',
            'services.safehaven_api.default_account' => '9900112233',
            'services.safehaven_api.webhook_secret' => 'sh-webhook-secret-token',
        ]);

        Cache::put('safe_haven_access_token', [
            'access_token' => 'fake-safehaven-bearer-token',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
            'expires_at' => now()->addHour(),
        ], 3600);
    }

    private function createVerifiedUser(string $balance = '10000.00', string $locked = '0.00'): User
    {
        DB::table('tiers')->updateOrInsert(
            ['name' => 'tier_1'],
            ['daily_limit' => 500000, 'wallet_balance' => 5000000, 'created_at' => now(), 'updated_at' => now()]
        );

        $user = User::create([
            'first_name' => 'Kemi',
            'last_name' => 'Adebayo',
            'email' => 'kemi.' . Str::lower(Str::random(6)) . '@payking.test',
            'password' => bcrypt('password'),
            'phone' => '08055556666',
            'pin' => password_hash('1234', PASSWORD_BCRYPT),
            'kyc_status' => 'verified',
            'account_level' => 'tier_1',
            'is_active' => true,
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        Wallet::create([
            'user_id' => $user->id,
            'amount' => $balance,
            'locked_amount' => $locked,
            'status' => 'active',
        ]);

        VirtualAccount::create([
            'user_id' => $user->id,
            'account_number' => '8012345678',
            'account_name' => 'Kemi Adebayo',
            'bank_name' => 'SafeHaven MFB',
            'provider' => 'safehaven',
        ]);

        return $user;
    }

    public function test_preferred_payment_provider_falls_back_to_safehaven_not_removed_redbiller(): void
    {
        Settings::where('key', 'preferred_provider')->delete();

        $vending = app(PaymentVendingService::class);
        $this->assertSame('safehaven', $vending->preferredPaymentProvider());
    }

    public function test_resolve_account_works_via_payment_vending_and_direct_safehaven_route_and_rejects_internal_400(): void
    {
        Settings::updateOrCreate(['key' => 'preferred_provider'], ['value' => 'safehaven']);
        $user = $this->createVerifiedUser();

        Http::fake([
            'https://api.safehavenmfb.test/transfers/name-enquiry' => Http::sequence()
                ->push([
                    'statusCode' => 200,
                    'responseCode' => '00',
                    'data' => [
                        'accountNumber' => '0123456789',
                        'accountName' => 'JOHN DOE',
                        'sessionId' => 'SES-1001',
                    ],
                ], 200)
                ->push([
                    'statusCode' => 200,
                    'responseCode' => '00',
                    'data' => [
                        'accountNumber' => '0123456789',
                        'accountName' => 'JOHN DOE',
                        'sessionId' => 'SES-1002',
                    ],
                ], 200)
                ->push([
                    'statusCode' => 400,
                    'message' => 'Invalid account number',
                ], 200),
        ]);

        // 1. Unified PaymentVending route (/api/payment/resolve-account) — previously threw TypeError!
        $vendingResp = $this->actingAs($user, 'sanctum')
            ->postJson('/api/payment/resolve-account', [
                'account_number' => '0123456789',
                'bank_code' => '000013',
            ]);

        $vendingResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.account_name', 'JOHN DOE');

        // 2. Direct SafeHaven route (/api/payment/safehaven/resolve-account)
        $directResp = $this->actingAs($user, 'sanctum')
            ->postJson('/api/payment/safehaven/resolve-account', [
                'account_number' => '0123456789',
                'bank_code' => '000013',
            ]);

        $directResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.account_name', 'JOHN DOE');

        // 3. SafeHaven HTTP 200 with internal statusCode: 400 must NOT return success: true with null name
        $invalidResp = $this->actingAs($user, 'sanctum')
            ->postJson('/api/payment/resolve-account', [
                'account_number' => '0000000000',
                'bank_code' => '000013',
            ]);

        $invalidResp->assertJsonPath('success', false);
    }

    public function test_transfer_via_payment_vending_succeeds_on_safehaven_with_default_master_sweep(): void
    {
        Settings::updateOrCreate(['key' => 'preferred_provider'], ['value' => 'safehaven']);
        // Intentionally leave 'should_sweep' unset in settings table to test PayKing's default master-sweep behavior
        Settings::where('key', 'should_sweep')->delete();

        TransactionFee::create([
            'provider' => 'safehaven',
            'type' => 'transfer',
            'min' => 1,
            'max' => 500000,
            'fee' => 25,
        ]);

        $user = $this->createVerifiedUser('5000.00', '0.00');

        Http::fake([
            'https://api.safehavenmfb.test/transfers/name-enquiry' => Http::response([
                'statusCode' => 200,
                'responseCode' => '00',
                'data' => [
                    'accountNumber' => '0123456789',
                    'accountName' => 'JANE SMITH',
                    'sessionId' => 'SES-2001',
                ],
            ], 200),
            'https://api.safehavenmfb.test/transfers/banks' => Http::response([
                'statusCode' => 200,
                'data' => [
                    ['name' => 'GTBank', 'bankCode' => '000013', 'logoImage' => ''],
                ],
            ], 200),
            'https://api.safehavenmfb.test/transfers' => Http::response([
                'statusCode' => 200,
                'responseCode' => '00',
                'data' => [
                    '_id' => 'sh-tx-001',
                    'status' => 'Completed',
                    'responseCode' => '00',
                    'responseMessage' => 'Approved or completed successfully',
                    'sessionId' => 'SES-2001',
                    'paymentReference' => 'REF-001',
                ],
            ], 200),
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->withHeaders(['Idempotency-Key' => 'idem-sh-vending-' . Str::uuid()])
            ->postJson('/api/payment/transfer', [
                'amount' => 1000,
                'account_number' => '0123456789',
                'account_name' => 'JANE SMITH',
                'bank_code' => '000013',
                'narration' => 'Lunch money',
                'transaction_pin' => '1234',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Transfer completed successfully');

        $wallet = Wallet::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('3975.00', number_format((float) $wallet->amount, 2, '.', ''));

        $tx = TransactionLog::where('user_id', $user->id)
            ->where('category', 'external_bank_transfer')
            ->firstOrFail();
        $this->assertSame('success', $tx->status);
    }

    public function test_safehaven_http_400_rejection_refunds_wallet_and_marks_failed_while_failed_status_on_200_never_marks_success(): void
    {
        Settings::updateOrCreate(['key' => 'preferred_provider'], ['value' => 'safehaven']);
        Settings::updateOrCreate(['key' => 'should_sweep'], ['value' => '1']);

        $user = $this->createVerifiedUser('4000.00', '0.00');

        Http::fake([
            'https://api.safehavenmfb.test/transfers/name-enquiry' => Http::response([
                'statusCode' => 200,
                'responseCode' => '00',
                'data' => [
                    'accountNumber' => '0123456789',
                    'accountName' => 'JANE SMITH',
                    'sessionId' => 'SES-3001',
                ],
            ], 200),
            'https://api.safehavenmfb.test/transfers/banks' => Http::response([
                'statusCode' => 200,
                'data' => [],
            ], 200),
            'https://api.safehavenmfb.test/transfers' => Http::response([
                'statusCode' => 400,
                'message' => 'Invalid nameEnquiryReference',
            ], 400),
        ]);

        $response = $this->actingAs($user, 'sanctum')
            ->withHeaders(['Idempotency-Key' => 'idem-sh-400-' . Str::uuid()])
            ->postJson('/api/payment/transfer', [
                'amount' => 1500,
                'account_number' => '0123456789',
                'account_name' => 'JANE SMITH',
                'bank_code' => '000013',
                'narration' => 'Rejected transfer',
                'transaction_pin' => '1234',
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);

        // Wallet must be fully refunded to 4000.00, NOT stuck debited in processing
        $wallet = Wallet::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('4000.00', number_format((float) $wallet->amount, 2, '.', ''));

        $tx = TransactionLog::where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertSame('failed', $tx->status);
    }

    public function test_safehaven_webhook_route_resolves_controller_method_without_500(): void
    {
        // Unsigned webhook should reach SafeHavenWebhookController::handleWebhook and return 401 (not 500 BadMethodCallException)
        $response = $this->postJson('/api/webhook/safehaven', [
            'type' => 'transfer',
        ]);

        $response->assertStatus(401);
    }

    public function test_list_of_banks_via_payment_vending_and_locked_balance_and_provider_state_classification(): void
    {
        Settings::updateOrCreate(['key' => 'preferred_provider'], ['value' => 'safehaven']);
        Settings::updateOrCreate(['key' => 'should_sweep'], ['value' => '1']);

        // User with 5000 total, 4500 locked -> only 500 available
        $lockedUser = $this->createVerifiedUser('5000.00', '4500.00');

        Http::fake([
            'https://api.safehavenmfb.test/transfers/banks' => Http::response([
                'statusCode' => 200,
                'data' => [
                    ['name' => 'Access Bank', 'bankCode' => '000014', 'logoImage' => ''],
                ],
            ], 200),
            'https://api.safehavenmfb.test/transfers/name-enquiry' => Http::response([
                'statusCode' => 200,
                'responseCode' => '00',
                'data' => [
                    'accountNumber' => '0123456789',
                    'accountName' => 'ADEWALE COLE',
                    'sessionId' => 'SES-4001',
                ],
            ], 200),
            'https://api.safehavenmfb.test/transfers' => Http::sequence()
                // 1st transfer call: HTTP 200 with internal Failed status (e.g. responseCode 51) -> must refund, never mark success
                ->push([
                    'statusCode' => 200,
                    'responseCode' => '51',
                    'data' => [
                        'status' => 'Failed',
                        'responseCode' => '51',
                        'responseMessage' => 'Insufficient funds',
                    ],
                ], 200)
                // 2nd transfer call: HTTP 500 ambiguous failure -> must stay processing, NO blind auto-refund
                ->push([
                    'statusCode' => 500,
                    'message' => 'Upstream gateway timeout',
                ], 500),
        ]);

        // 1. List of banks works via PaymentVendingService
        $banksResp = $this->actingAs($lockedUser, 'sanctum')
            ->getJson('/api/payment/list-of-bank');

        $banksResp->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.name', 'Access Bank');

        // 2. Spending into locked_amount is blocked with 422
        $lockedTransfer = $this->actingAs($lockedUser, 'sanctum')
            ->withHeaders(['Idempotency-Key' => 'idem-sh-locked-' . Str::uuid()])
            ->postJson('/api/payment/transfer', [
                'amount' => 1000,
                'account_number' => '0123456789',
                'account_name' => 'ADEWALE COLE',
                'bank_code' => '000014',
                'transaction_pin' => '1234',
            ]);

        $lockedTransfer->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertSame('5000.00', number_format((float) Wallet::where('user_id', $lockedUser->id)->value('amount'), 2, '.', ''));

        // 3. HTTP 200 with data.status = 'Failed' (responseCode 51) refunds wallet and marks 'failed'
        $userA = $this->createVerifiedUser('3000.00', '0.00');
        $failedOn200 = $this->actingAs($userA, 'sanctum')
            ->withHeaders(['Idempotency-Key' => 'idem-sh-200-fail-' . Str::uuid()])
            ->postJson('/api/payment/safehaven/transfer', [
                'amount' => 1200,
                'account_number' => '0123456789',
                'account_name' => 'ADEWALE COLE',
                'bank_code' => '000014',
                'transaction_pin' => '1234',
            ]);

        $failedOn200->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertSame('3000.00', number_format((float) Wallet::where('user_id', $userA->id)->value('amount'), 2, '.', ''));
        $this->assertSame('failed', TransactionLog::where('user_id', $userA->id)->latest('id')->value('status'));

        // 4. HTTP 500 ambiguous response marks 'processing' and does NOT blindly refund
        $userB = $this->createVerifiedUser('3000.00', '0.00');
        $ambiguous500 = $this->actingAs($userB, 'sanctum')
            ->withHeaders(['Idempotency-Key' => 'idem-sh-500-' . Str::uuid()])
            ->postJson('/api/payment/transfer', [
                'amount' => 1000,
                'account_number' => '0123456789',
                'account_name' => 'ADEWALE COLE',
                'bank_code' => '000014',
                'transaction_pin' => '1234',
            ]);

        $ambiguous500->assertStatus(200)
            ->assertJsonPath('success', true);
        $this->assertSame('2000.00', number_format((float) Wallet::where('user_id', $userB->id)->value('amount'), 2, '.', ''));
        $this->assertSame('processing', TransactionLog::where('user_id', $userB->id)->latest('id')->value('status'));
    }
}
