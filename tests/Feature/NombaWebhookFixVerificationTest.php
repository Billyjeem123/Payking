<?php

namespace Tests\Feature;

use App\Events\PushNotificationEvent;
use App\Http\Controllers\v1\Webhook\NombaWebhookController;
use App\Models\NombaTransaction;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\VirtualAccount;
use App\Models\Wallet;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class NombaWebhookFixVerificationTest extends TestCase
{
    private const WEBHOOK_URL = '/api/webhook/nomba';
    private const SECRET      = 'nomba-test-secret-key';
    private const TS          = '2026-12-07T12:00:00Z';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default'                     => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'services.nomba.webhook_secret'        => self::SECRET,
        ]);

        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $this->createSchema();

        Notification::fake();
        Event::fake([PushNotificationEvent::class]);
    }

    private function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->default('Jane');
            $table->string('last_name')->default('Doe');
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

        Schema::create('virtual_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('account_number');
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('transaction_fees', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->string('type');
            $table->decimal('min', 20, 2)->default(0);
            $table->decimal('max', 20, 2)->default(0);
            $table->decimal('fee', 20, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('platform_fees', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('user_id');
            $table->decimal('fee_amount', 20, 2)->default(0);
            $table->decimal('fee_percentage', 8, 2)->default(0);
            $table->string('provider')->nullable();
            $table->string('transaction_type')->nullable();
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
            $table->decimal('charges', 20, 2)->default(0);
            $table->decimal('amount_before', 20, 2)->nullable();
            $table->decimal('amount_after', 20, 2)->nullable();
            $table->string('status')->default('pending');
            $table->string('provider')->nullable();
            $table->string('channel')->nullable();
            $table->string('currency')->default('NGN');
            $table->string('purpose')->nullable();
            $table->string('payable_type')->nullable();
            $table->unsignedBigInteger('payable_id')->nullable();
            $table->string('image')->nullable();
            $table->text('description')->nullable();
            $table->json('provider_response')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('nomba_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('transaction_id')->nullable();
            $table->string('event_type')->nullable();
            $table->string('request_id')->nullable();
            $table->string('reference')->nullable();
            $table->string('order_id')->nullable();
            $table->string('merchant_tx_ref')->nullable();
            $table->decimal('amount', 20, 2)->default(0);
            $table->decimal('fee', 20, 2)->default(0);
            $table->string('currency')->default('NGN');
            $table->string('payment_method')->nullable();
            $table->string('channel')->nullable();
            $table->string('transaction_type')->nullable();
            $table->string('status')->default('pending');
            $table->string('card_type')->nullable();
            $table->string('card_last4')->nullable();
            $table->string('card_issuer')->nullable();
            $table->text('tokenized_card_data')->nullable();
            $table->string('wallet_id')->nullable();
            $table->string('merchant_user_id')->nullable();
            $table->decimal('wallet_balance', 20, 2)->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_id')->nullable();
            $table->text('customer_data')->nullable();
            $table->text('metadata')->nullable();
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
    }

    private function createUserWithWallet(string $balance = '1000.00', string $locked = '0.00'): array
    {
        $user = User::forceCreate([
            'first_name' => 'Jane',
            'last_name'  => 'Doe',
            'email'      => Str::uuid() . '@example.com',
            'password'   => bcrypt('secret'),
        ]);

        $wallet = Wallet::forceCreate([
            'user_id'       => $user->id,
            'amount'        => $balance,
            'locked_amount' => $locked,
            'status'        => 'active',
        ]);

        return [$user, $wallet];
    }

    private function sign(array $payload, string $ts = self::TS): string
    {
        $t  = $payload['data']['transaction'] ?? [];
        $rc = $t['responseCode'] ?? '';
        if ($rc === 'null') {
            $rc = '';
        }

        $msg = implode(':', [
            $payload['event_type'] ?? '',
            $payload['requestId'] ?? '',
            $payload['data']['merchant']['userId'] ?? '',
            $payload['data']['merchant']['walletId'] ?? '',
            $t['transactionId'] ?? '',
            $t['type'] ?? '',
            $t['time'] ?? '',
            $rc,
            $ts,
        ]);

        return base64_encode(hash_hmac('sha256', $msg, self::SECRET, true));
    }

    private function sendSigned(array $payload, bool $signed = true)
    {
        $headers = [];
        if ($signed) {
            $headers['nomba-signature'] = $this->sign($payload);
            $headers['nomba-timestamp'] = self::TS;
        }

        return $this->postJson(self::WEBHOOK_URL, $payload, $headers);
    }

    private function basePayload(string $event, array $tx = [], array $order = []): array
    {
        return [
            'event_type' => $event,
            'requestId'  => (string) Str::uuid(),
            'data'       => [
                'merchant' => [
                    'walletId'      => 'wallet-1',
                    'walletBalance' => 50000,
                    'userId'        => 'merchant-1',
                ],
                'order' => $order,
                'transaction' => array_merge([
                    'transactionId'     => 'API-TX-' . Str::uuid(),
                    'type'              => 'transfer',
                    'time'              => '2026-12-07T11:59:00Z',
                    'responseCode'      => '',
                    'originatingFrom'   => 'api',
                    'transactionAmount' => 500,
                    'fee'               => 0,
                ], $tx),
                'customer' => [
                    'bankCode'      => '058',
                    'senderName'    => 'JOHN DOE',
                    'recipientName' => 'JANE DOE',
                    'accountNumber' => '0123456789',
                ],
            ],
        ];
    }

    public function test_unsigned_forged_webhook_is_rejected_with_401(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('1000.00');
        VirtualAccount::forceCreate(['user_id' => $user->id, 'account_number' => '9001122334']);

        $forged = $this->basePayload('payment_success', [
            'type'               => 'vact_transfer',
            'aliasAccountNumber' => '9001122334',
            'transactionAmount'  => 999999,
        ]);

        $this->sendSigned($forged, false)->assertStatus(401);
        $this->assertSame('1000.00', bcadd((string) $wallet->fresh()->amount, '0', 2));
        $this->assertSame(0, DB::table('payment_webhook_events')->count());
    }

    public function test_replaying_processed_virtual_account_event_does_not_double_credit(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('1000.00');
        VirtualAccount::forceCreate(['user_id' => $user->id, 'account_number' => '9001122335']);

        $payload = $this->basePayload('payment_success', [
            'transactionId'      => 'API-VA-001',
            'type'               => 'vact_transfer',
            'aliasAccountNumber' => '9001122335',
            'transactionAmount'  => 500,
        ]);

        $this->sendSigned($payload)->assertStatus(200);
        $this->assertSame('1500.00', bcadd((string) $wallet->fresh()->amount, '0', 2));

        // Admin calls replayEvent() on the already processed inbox row -> MUST NOT double credit!
        $inboxId = (int) DB::table('payment_webhook_events')->value('id');
        $replay  = app(NombaWebhookController::class)->replayEvent($inboxId);

        $this->assertSame('duplicate_ignored', $replay['status']);
        $this->assertSame('1500.00', bcadd((string) $wallet->fresh()->amount, '0', 2));
    }

    public function test_payment_success_preserves_original_reference_and_blocks_duplicate_with_new_tx_id(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('1000.00');

        $txn = TransactionLog::forceCreate([
            'user_id'               => $user->id,
            'wallet_id'             => $wallet->id,
            'type'                  => 'credit',
            'category'              => 'deposit',
            'service_type'          => 'wallet_funding',
            'amount'                => '500.00',
            'status'                => 'pending',
            'provider'              => 'nomba',
            'transaction_reference' => 'REON-ORDER-123',
            'currency'              => 'NGN',
        ]);

        $first = $this->basePayload('payment_success', [
            'transactionId'     => 'API-PAY-001',
            'type'              => 'bank_transfer',
            'merchantTxRef'     => 'REON-ORDER-123',
            'transactionAmount' => 500,
        ], ['orderReference' => 'REON-ORDER-123', 'customerEmail' => $user->email]);

        $this->sendSigned($first)->assertStatus(200);
        $this->assertSame('1500.00', bcadd((string) $wallet->fresh()->amount, '0', 2));
        $this->assertSame('REON-ORDER-123', $txn->fresh()->transaction_reference);

        // Retry with a different transactionId but same orderReference/merchantTxRef -> must NOT fall through to VA credit!
        $second = $this->basePayload('payment_success', [
            'transactionId'     => 'API-PAY-002-RETRY',
            'type'              => 'bank_transfer',
            'merchantTxRef'     => 'REON-ORDER-123',
            'transactionAmount' => 500,
        ], ['orderReference' => 'REON-ORDER-123', 'customerEmail' => $user->email]);

        $this->sendSigned($second)->assertStatus(200)->assertSee('manual_review_required');
        $this->assertSame('1500.00', bcadd((string) $wallet->fresh()->amount, '0', 2));

        // Exact retry with same transactionId -> duplicate_ignored
        $this->sendSigned($first)->assertStatus(200)->assertSee('duplicate_ignored');
        $this->assertSame('1500.00', bcadd((string) $wallet->fresh()->amount, '0', 2));
    }

    public function test_payout_refund_with_distinct_refund_transaction_id_still_refunds_user(): void
    {
        [$user, $wallet] = $this->createUserWithWallet('1000.00', '550.00');

        $txn = TransactionLog::forceCreate([
            'user_id'               => $user->id,
            'wallet_id'             => $wallet->id,
            'type'                  => 'debit',
            'category'              => 'external_bank_transfer',
            'service_type'          => 'external_bank_transfer',
            'amount'                => '500.00',
            'status'                => 'processing',
            'provider'              => 'nomba',
            'transaction_reference' => 'REON-TRF-777',
            'currency'              => 'NGN',
            'payload'               => ['total' => '550.00', 'fee' => '50.00'],
        ]);

        NombaTransaction::forceCreate([
            'user_id'         => $user->id,
            'reference'       => 'REON-TRF-777',
            'merchant_tx_ref' => 'REON-TRF-777',
            'transaction_id'  => 'API-TRANSFER-ORIG-777',
            'order_id'        => 'API-TRANSFER-ORIG-777',
            'amount'          => 500,
            'status'          => 'processing',
        ]);

        // Nomba sends payout_refund with a NEW refund transactionId referencing original merchantTxRef
        $refund = $this->basePayload('payout_refund', [
            'transactionId'     => 'API-REFUND-NEW-999',
            'merchantTxRef'     => 'REON-TRF-777',
            'transactionAmount' => 500,
        ]);

        $this->sendSigned($refund)->assertStatus(200)->assertSee('success');
        $this->assertSame('refunded', $txn->fresh()->status);
        $this->assertSame('0.00', bcadd((string) $wallet->fresh()->locked_amount, '0', 2));
        $this->assertSame('1000.00', bcadd((string) $wallet->fresh()->amount, '0', 2));
    }

    public function test_payout_success_after_lock_released_does_not_steal_another_transfers_lock(): void
    {
        // User has 2000.00 balance with 550.00 locked for a DIFFERENT active transfer
        [$user, $wallet] = $this->createUserWithWallet('2000.00', '550.00');

        $rejectedTxn = TransactionLog::forceCreate([
            'user_id'               => $user->id,
            'wallet_id'             => $wallet->id,
            'type'                  => 'debit',
            'category'              => 'external_bank_transfer',
            'service_type'          => 'external_bank_transfer',
            'amount'                => '500.00',
            'status'                => 'failed',
            'provider'              => 'nomba',
            'transaction_reference' => 'REON-TRF-REJECTED',
            'currency'              => 'NGN',
            'payload'               => ['total' => '550.00', 'fee' => '50.00', 'lock_released' => true],
        ]);

        $lateSuccess = $this->basePayload('payout_success', [
            'transactionId'     => 'API-TRANSFER-LATE-1',
            'merchantTxRef'     => 'REON-TRF-REJECTED',
            'transactionAmount' => 500,
        ]);

        $this->sendSigned($lateSuccess)->assertStatus(200)->assertSee('manual_review_required');

        // Must NOT touch the other transfer's locked_amount or debit wallet!
        $this->assertSame('2000.00', bcadd((string) $wallet->fresh()->amount, '0', 2));
        $this->assertSame('550.00', bcadd((string) $wallet->fresh()->locked_amount, '0', 2));
        $this->assertSame('failed', $rejectedTxn->fresh()->status);
    }
}
