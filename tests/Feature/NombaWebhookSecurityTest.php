<?php

namespace Tests\Feature;

use App\Events\PushNotificationEvent;
use App\Http\Controllers\v1\Webhook\NombaWebhookController;
use App\Models\NombaTransaction;
use App\Models\TransactionFee;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\VirtualAccount;
use App\Models\Wallet;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Security + scenario tests for NombaWebhookController.
 *
 * REQUIREMENTS
 *  - Run against MySQL (same engine as production). SQLite ignores lockForUpdate() and has different
 *    decimal/unique behaviour, so a green SQLite run proves little for a payments flow.
 *  - Migrations must be applied, including payment_webhook_events AND the unique index on
 *    transaction_logs (provider, transaction_reference). test_schema_* tests fail loudly if either is missing.
 *
 * ADAPT BEFORE FIRST RUN (I cannot see your schema/factories):
 *  1. WEBHOOK_URL            -> your real route.
 *  2. userWithWallet()       -> your User factory / Wallet columns.
 *  3. localTxn()             -> any NOT NULL columns your transaction_logs table needs.
 *  4. virtualAccountFor()    -> any NOT NULL columns your virtual_accounts table needs.
 *
 * Nothing here was executed by me: treat the first run as part of the review, and fix fixtures before
 * trusting a failure (or a pass).
 */
class NombaWebhookSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_URL = '/api/v1/webhooks/nomba';   // ADAPT
    private const SECRET = 'test-signature-key';
    private const TS = '2026-11-07T10:00:00Z';
    private const MAX_ATTEMPTS = 8;                          // mirrors NombaWebhookController::MAX_ATTEMPTS

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.nomba.webhook_secret' => self::SECRET]);
        Notification::fake();
        Event::fake([PushNotificationEvent::class]);
    }

    /* =====================================================================
     |  FIXTURES (ADAPT)
     * ===================================================================== */

    private function userWithWallet(string $balance = '1000.00'): array
    {
        $user = User::factory()->create();
        $wallet = Wallet::forceCreate([
            'user_id' => $user->id,
            'amount' => $balance,
            'currency' => 'NGN',
            'status' => 'active',
        ]);

        return [$user, $wallet];
    }

    private function localTxn(User $user, Wallet $wallet, array $overrides = []): TransactionLog
    {
        return TransactionLog::forceCreate(array_merge([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'type' => 'credit',
            'amount' => '100.00',
            'status' => 'pending',
            'provider' => 'nomba',
            'transaction_reference' => 'REF-' . Str::upper(Str::random(12)),
            'currency' => 'NGN',
            'category' => 'deposit',
            'service_type' => 'wallet_funding',
            'description' => 'test',
        ], $overrides));
    }

    /** A payout: the wallet was ALREADY debited when it was initiated, so callers pass the post-debit balance. */
    private function payoutTxn(User $user, Wallet $wallet, string $amount = '100.00'): TransactionLog
    {
        return $this->localTxn($user, $wallet, [
            'type' => 'debit',
            'amount' => $amount,
            'category' => 'transfer',
            'service_type' => 'external_bank_transfer',
        ]);
    }

    private function virtualAccountFor(User $user, string $accountNumber = '9679130245'): VirtualAccount
    {
        return VirtualAccount::forceCreate([
            'user_id' => $user->id,
            'account_number' => $accountNumber,
        ]);
    }

    /* =====================================================================
     |  HELPERS
     * ===================================================================== */

    /** Independent implementation of Nomba's documented signing rule (NOT a copy of the controller). */
    private function sign(array $p, string $ts = self::TS, string $secret = self::SECRET): string
    {
        $t = $p['data']['transaction'] ?? [];
        $rc = $t['responseCode'] ?? '';
        if ($rc === 'null') {
            $rc = '';
        }

        $msg = implode(':', [
            $p['event_type'] ?? '',
            $p['requestId'] ?? '',
            $p['data']['merchant']['userId'] ?? '',
            $p['data']['merchant']['walletId'] ?? '',
            $t['transactionId'] ?? '',
            $t['type'] ?? '',
            $t['time'] ?? '',
            $rc,
            $ts,
        ]);

        return base64_encode(hash_hmac('sha256', $msg, $secret, true));
    }

    private function payload(string $event, array $tx = [], array $merge = []): array
    {
        $base = [
            'event_type' => $event,
            'requestId' => (string)Str::uuid(),
            'data' => [
                'merchant' => ['walletId' => 'nomba-wallet-1', 'walletBalance' => 5000, 'userId' => 'nomba-user-1'],
                'terminal' => [],
                'transaction' => [
                    'transactionId' => 'API-TEST-' . Str::uuid(),
                    'type' => 'transfer',
                    'time' => '2026-11-07T09:59:00Z',
                    'responseCode' => '',
                    'originatingFrom' => 'api',
                    'transactionAmount' => 100,
                    'fee' => 0,
                    'narration' => 'test',
                ],
                'customer' => [
                    'bankCode' => '058', 'senderName' => 'JOHN GRASS', 'recipientName' => 'JANE DOE',
                    'bankName' => 'GTBank', 'accountNumber' => '0123456789',
                ],
            ],
        ];

        $base['data']['transaction'] = array_replace($base['data']['transaction'], $tx);

        return array_replace_recursive($base, $merge);
    }

    /** Event for an existing local transaction (merchantTxRef = our reference). */
    private function evt(string $event, TransactionLog $txn, array $tx = []): array
    {
        return $this->payload($event, array_merge([
            'merchantTxRef' => $txn->transaction_reference,
            'transactionAmount' => (float)$txn->amount,
        ], $tx));
    }

    /** Virtual-account deposit (no local transaction exists yet). */
    private function vaEvent(string $account, float $amount, array $tx = []): array
    {
        return $this->payload('payment_success', array_merge([
            'type' => 'vact_transfer',
            'aliasAccountNumber' => $account,
            'aliasAccountName' => 'ACME/Customer',
            'aliasAccountReference' => 'va-ref-1',
            'transactionAmount' => $amount,
        ], $tx));
    }

    private function send(array $payload, array $opts = [])
    {
        $ts = $opts['ts'] ?? self::TS;
        $headers = [
            'nomba-signature' => $opts['sig'] ?? $this->sign($payload, $ts),
            'nomba-timestamp' => $ts,
        ];
        foreach ($opts['drop'] ?? [] as $h) {
            unset($headers[$h]);
        }

        return $this->postJson(self::WEBHOOK_URL, $payload, $headers);
    }

    private function balance(Wallet $w): string
    {
        return bcadd((string)Wallet::whereKey($w->id)->value('amount'), '0', 2);
    }

    private function assertBalance(string $expected, Wallet $w, string $msg = ''): void
    {
        $this->assertSame(bcadd($expected, '0', 2), $this->balance($w), $msg ?: 'wallet balance');
    }

    public function txStatus(TransactionLog $t): string
    {
        return (string)TransactionLog::whereKey($t->id)->value('status');
    }

    private function inbox(array $p): ?object
    {
        return DB::table('payment_webhook_events')
            ->where('provider', 'nomba')
            ->where('event_key', $p['event_type'] . ':' . ($p['data']['transaction']['transactionId'] ?? ''))
            ->first();
    }

    private function inboxCount(): int
    {
        return DB::table('payment_webhook_events')->count();
    }

    private function controller(): NombaWebhookController
    {
        return app(NombaWebhookController::class);
    }

    /* =====================================================================
     |  1. SIGNATURE: AUTHENTICATION
     * ===================================================================== */

    public function test_signing_matches_nombas_published_test_vector(): void
    {
        $doc = [
            'event_type' => 'payment_success',
            'requestId' => '9d3b6f1e-2c4a-4e8b-a7d5-1f0c3e9b8a26',
            'data' => [
                'merchant' => ['walletId' => '66f2a91c4be7d3a5c1e08b47', 'userId' => '3c8e1f72-5a9d-4b16-8e2f-7d4c0a9b6e53'],
                'transaction' => [
                    'transactionId' => 'API-VACT_TRA-3C8E1-a4f7c2d9-6b1e-4f38-9c5a-2e8d7b0f1c64',
                    'type' => 'vact_transfer', 'time' => '2025-09-29T10:51:44Z', 'responseCode' => '',
                ],
            ],
        ];

        $ts = '2025-09-29T10:51:44Z';
        $expected = 'q30yFZDyykoymBf9+mt1wz5UAuLk57raPGPHlGzIv00=';

        $this->assertSame($expected, $this->sign($doc, $ts, 'SampleSignatureKey123'));

        // And the controller must accept exactly that vector.
        config(['services.nomba.webhook_secret' => 'SampleSignatureKey123']);
        $request = Request::create(self::WEBHOOK_URL, 'POST', [], [], [], [
            'HTTP_NOMBA_SIGNATURE' => $expected,
            'HTTP_NOMBA_TIMESTAMP' => $ts,
            'CONTENT_TYPE' => 'application/json',
        ], json_encode($doc));

        $this->assertTrue(NombaWebhookController::verifyNombaSignature($request));
    }

    public function test_missing_signature_header_is_rejected(): void
    {
        $p = $this->payload('payment_success');
        $this->send($p, ['drop' => ['nomba-signature']])->assertStatus(401);
        $this->assertSame(0, $this->inboxCount());
    }

    public function test_missing_timestamp_header_is_rejected(): void
    {
        $p = $this->payload('payment_success');
        $this->send($p, ['drop' => ['nomba-timestamp']])->assertStatus(401);
        $this->assertSame(0, $this->inboxCount());
    }

    public function test_empty_signature_is_rejected(): void
    {
        $this->send($this->payload('payment_success'), ['sig' => ''])->assertStatus(401);
    }

    public function test_wrong_signature_is_rejected(): void
    {
        $this->send($this->payload('payment_success'), ['sig' => base64_encode('not-the-signature')])->assertStatus(401);
        $this->assertSame(0, $this->inboxCount());
    }

    public function test_signature_made_with_a_different_secret_is_rejected(): void
    {
        $p = $this->payload('payment_success');
        $this->send($p, ['sig' => $this->sign($p, self::TS, 'attacker-guess')])->assertStatus(401);
        $this->assertSame(0, $this->inboxCount());
    }

    public function test_signature_comparison_is_exact_not_case_insensitive(): void
    {
        // The vendor samples compare case-insensitively; base64 is case-sensitive, so we must not.
        $p = $this->payload('payment_success');
        $sig = $this->sign($p);
        $swapped = strtoupper($sig) === $sig ? strtolower($sig) : strtoupper($sig);

        $this->assertNotSame($sig, $swapped);
        $this->send($p, ['sig' => $swapped])->assertStatus(401);
    }

    public function test_every_signed_field_is_protected_against_tampering(): void
    {
        $mutations = [
            'event_type' => function (array $p) { $p['event_type'] = 'payout_refund'; return $p; },
            'requestId' => function (array $p) { $p['requestId'] = 'forged'; return $p; },
            'merchant.userId' => function (array $p) { $p['data']['merchant']['userId'] = 'attacker'; return $p; },
            'merchant.walletId' => function (array $p) { $p['data']['merchant']['walletId'] = 'attacker'; return $p; },
            'transactionId' => function (array $p) { $p['data']['transaction']['transactionId'] = 'forged'; return $p; },
            'transaction.type' => function (array $p) { $p['data']['transaction']['type'] = 'vact_transfer'; return $p; },
            'transaction.time' => function (array $p) { $p['data']['transaction']['time'] = '2030-01-01T00:00:00Z'; return $p; },
            'responseCode' => function (array $p) { $p['data']['transaction']['responseCode'] = '00'; return $p; },
        ];

        foreach ($mutations as $field => $mutate) {
            $original = $this->payload('payment_success');
            $sig = $this->sign($original);

            $this->send($mutate($original), ['sig' => $sig])
                ->assertStatus(401, "tampering with {$field} was not rejected");
        }

        // timestamp header is part of the signed string too
        $p = $this->payload('payment_success');
        $this->send($p, ['sig' => $this->sign($p), 'ts' => '2026-11-07T10:00:01Z'])->assertStatus(401);

        $this->assertSame(0, $this->inboxCount(), 'a rejected request must never be stored');
    }

    public function test_response_code_string_null_is_treated_as_empty(): void
    {
        $p = $this->payload('payment_success', ['responseCode' => 'null']);
        $response = $this->send($p); // signed per spec with "" in that slot

        $this->assertNotSame(401, $response->getStatusCode());
    }

    public function test_request_is_rejected_when_the_secret_is_not_configured(): void
    {
        config(['services.nomba.webhook_secret' => null]);
        $this->send($this->payload('payment_success'))->assertStatus(401);

        config(['services.nomba.webhook_secret' => '']);
        $this->send($this->payload('payment_success'))->assertStatus(401);
    }

    public function test_malformed_or_empty_bodies_are_rejected(): void
    {
        $server = ['HTTP_NOMBA_SIGNATURE' => 'x', 'HTTP_NOMBA_TIMESTAMP' => self::TS, 'CONTENT_TYPE' => 'application/json'];

        $this->call('POST', self::WEBHOOK_URL, [], [], [], $server, '{not json')->assertStatus(401);
        $this->call('POST', self::WEBHOOK_URL, [], [], [], $server, '')->assertStatus(401);
        $this->call('POST', self::WEBHOOK_URL, [], [], [], $server, '[]')->assertStatus(401);

        $this->assertSame(0, $this->inboxCount());
    }

    public function test_signed_but_unsupported_event_is_acknowledged_and_not_stored(): void
    {
        $p = $this->payload('something_new');
        $this->send($p)->assertStatus(200);
        $this->assertSame(0, $this->inboxCount());
    }

    public function test_signed_event_without_transaction_id_is_acknowledged_and_not_stored(): void
    {
        $p = $this->payload('payment_success');
        unset($p['data']['transaction']['transactionId']);

        $this->send($p)->assertStatus(200);
        $this->assertSame(0, $this->inboxCount());
    }

    /* =====================================================================
     |  2. UNSIGNED FIELDS: Nomba does NOT sign amount / fee / customer / references.
     |     A valid signature must never be enough to move money for a wrong amount.
     * ===================================================================== */

    public function test_tampered_amount_on_payment_success_is_parked_and_never_credited(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet, ['amount' => '100.00']);

        $p = $this->evt('payment_success', $txn, ['transactionAmount' => 999999]);
        $sig = $this->sign($p); // signature does not cover the amount, so this stays valid

        $this->send($p, ['sig' => $sig])->assertStatus(200);

        $this->assertBalance('1000.00', $wallet);
        $this->assertSame('pending', $this->txStatus($txn));
        $this->assertSame('needs_review', $this->inbox($p)->status);
        $this->assertSame('manual_review_required', $this->inbox($p)->result);
    }

    public function test_tampered_amount_on_payout_refund_is_parked_and_never_credited(): void
    {
        [$user, $wallet] = $this->userWithWallet('500.00');
        $txn = $this->payoutTxn($user, $wallet, '100.00');

        $p = $this->evt('payout_refund', $txn, ['transactionAmount' => 5000]);
        $this->send($p)->assertStatus(200);

        $this->assertBalance('500.00', $wallet);
        $this->assertSame('pending', $this->txStatus($txn));
        $this->assertSame('needs_review', $this->inbox($p)->status);
    }

    public function test_replaying_a_processed_event_with_a_bigger_amount_does_not_credit_again(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet);

        $p = $this->evt('payment_success', $txn);
        $sig = $this->sign($p);

        $this->send($p, ['sig' => $sig])->assertStatus(200);
        $this->assertBalance('1100.00', $wallet);

        $forged = $p;
        $forged['data']['transaction']['transactionAmount'] = 999999;
        $this->send($forged, ['sig' => $sig])->assertStatus(200)->assertSee('duplicate_ignored');

        $this->assertBalance('1100.00', $wallet, 'replay with forged amount must not move money');
    }

    public function test_reference_swap_on_an_already_processed_event_cannot_hit_another_users_transaction(): void
    {
        [$attacker, $attackerWallet] = $this->userWithWallet('0.00');
        [$victim, $victimWallet] = $this->userWithWallet('0.00');

        $attackerTxn = $this->localTxn($attacker, $attackerWallet);
        $victimTxn = $this->localTxn($victim, $victimWallet);

        $legit = $this->evt('payment_success', $attackerTxn);
        $sig = $this->sign($legit);
        $this->send($legit, ['sig' => $sig])->assertStatus(200);

        // merchantTxRef is NOT signed: attacker re-points the captured request at the victim's transaction.
        $swapped = $legit;
        $swapped['data']['transaction']['merchantTxRef'] = $victimTxn->transaction_reference;
        $this->send($swapped, ['sig' => $sig])->assertStatus(200)->assertSee('duplicate_ignored');

        $this->assertSame('pending', $this->txStatus($victimTxn));
        $this->assertBalance('0.00', $victimWallet);
    }

    /* =====================================================================
     |  3. INJECTION via unsigned fields
     * ===================================================================== */

    public function test_sql_injection_in_virtual_account_alias_cannot_attribute_funds(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $this->virtualAccountFor($user, '9679130245');

        $p = $this->vaEvent("' OR '1'='1", 500);
        $this->send($p)->assertStatus(200);

        $this->assertBalance('1000.00', $wallet);
        $this->assertSame('needs_review', $this->inbox($p)->status);
        $this->assertSame(0, TransactionLog::where('provider', 'nomba')->where('type', 'credit')->count());
    }

    public function test_sql_injection_in_merchant_tx_ref_cannot_match_other_transactions(): void
    {
        [$user, $wallet] = $this->userWithWallet('500.00');
        $victim = $this->payoutTxn($user, $wallet);

        $p = $this->payload('payout_success', ['merchantTxRef' => "x' OR '1'='1", 'transactionAmount' => 100]);
        $this->send($p)->assertStatus(503); // no match => "not there yet", never "matched everything"

        $this->assertSame('pending', $this->txStatus($victim));
    }

    /* =====================================================================
     |  4. IDEMPOTENCY / REPLAY / DUPLICATES
     * ===================================================================== */

    public function test_same_request_delivered_five_times_credits_once(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet);
        $p = $this->evt('payment_success', $txn);

        $this->send($p)->assertStatus(200)->assertSee('success');
        for ($i = 0; $i < 4; $i++) {
            $this->send($p)->assertStatus(200)->assertSee('duplicate_ignored');
        }

        $this->assertBalance('1100.00', $wallet);
        $this->assertSame(1, DB::table('payment_webhook_events')->count());
        $this->assertSame('processed', $this->inbox($p)->status);
    }

    public function test_changing_request_id_does_not_defeat_deduplication(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet);

        $first = $this->evt('payment_success', $txn);
        $this->send($first)->assertStatus(200);

        $second = $first;
        $second['requestId'] = (string)Str::uuid(); // a retry with a new delivery id, same transaction
        $this->send($second)->assertStatus(200)->assertSee('duplicate_ignored');

        $this->assertBalance('1100.00', $wallet);
        $this->assertSame(1, DB::table('payment_webhook_events')->count());
    }

    public function test_duplicate_virtual_account_deposit_credits_once(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $this->virtualAccountFor($user);

        $p = $this->vaEvent('9679130245', 500);

        $this->send($p)->assertStatus(200);
        $this->send($p)->assertStatus(200)->assertSee('duplicate_ignored');
        $this->send($p)->assertStatus(200)->assertSee('duplicate_ignored');

        $this->assertBalance('1500.00', $wallet);
        $this->assertSame(1, TransactionLog::where('provider', 'nomba')->where('type', 'credit')->count());
    }

    public function test_duplicate_payout_refund_credits_once(): void
    {
        [$user, $wallet] = $this->userWithWallet('500.00');
        $txn = $this->payoutTxn($user, $wallet);
        $p = $this->evt('payout_refund', $txn);

        $this->send($p)->assertStatus(200);
        $this->send($p)->assertStatus(200)->assertSee('duplicate_ignored');

        $this->assertBalance('600.00', $wallet);
        $this->assertSame(1, TransactionLog::where('service_type', 'payout_refund')->count());
    }

    /* =====================================================================
     |  5. PAYOUT STATE MACHINE (money OUT)
     * ===================================================================== */

    public function test_payout_failed_moves_no_money(): void
    {
        [$user, $wallet] = $this->userWithWallet('500.00');
        $txn = $this->payoutTxn($user, $wallet);

        $this->send($this->evt('payout_failed', $txn))->assertStatus(200);

        $this->assertSame('failed', $this->txStatus($txn));
        $this->assertBalance('500.00', $wallet, 'Nomba: refund only on payout_refund');
        $this->assertSame(0, TransactionLog::where('service_type', 'payout_refund')->count());
    }

    public function test_payout_failed_then_payout_refund_refunds_exactly_once(): void
    {
        // The original double-refund bug: both events used to credit the wallet.
        [$user, $wallet] = $this->userWithWallet('500.00');
        $txn = $this->payoutTxn($user, $wallet);

        $this->send($this->evt('payout_failed', $txn))->assertStatus(200);
        $this->send($this->evt('payout_refund', $txn))->assertStatus(200);

        $this->assertSame('refunded', $this->txStatus($txn));
        $this->assertBalance('600.00', $wallet, 'refund must be credited once, not twice');
    }

    public function test_payout_success_then_payout_refund_refunds_once(): void
    {
        [$user, $wallet] = $this->userWithWallet('500.00');
        $txn = $this->payoutTxn($user, $wallet);

        $this->send($this->evt('payout_success', $txn))->assertStatus(200);
        $this->assertSame('successful', $this->txStatus($txn));
        $this->assertBalance('500.00', $wallet);

        $this->send($this->evt('payout_refund', $txn))->assertStatus(200);
        $this->assertSame('refunded', $this->txStatus($txn));
        $this->assertBalance('600.00', $wallet);
    }

    public function test_out_of_order_refund_before_success_is_not_undone_by_the_late_success(): void
    {
        [$user, $wallet] = $this->userWithWallet('500.00');
        $txn = $this->payoutTxn($user, $wallet);

        $this->send($this->evt('payout_refund', $txn))->assertStatus(200);
        $this->assertBalance('600.00', $wallet);

        $late = $this->evt('payout_success', $txn);
        $this->send($late)->assertStatus(200)->assertSee('stale_ignored');

        $this->assertSame('refunded', $this->txStatus($txn));
        $this->assertBalance('600.00', $wallet);
    }

    public function test_payout_failed_arriving_after_success_is_ignored(): void
    {
        [$user, $wallet] = $this->userWithWallet('500.00');
        $txn = $this->payoutTxn($user, $wallet);

        $this->send($this->evt('payout_success', $txn))->assertStatus(200);
        $this->send($this->evt('payout_failed', $txn))->assertStatus(200)->assertSee('stale_ignored');

        $this->assertSame('successful', $this->txStatus($txn));
        $this->assertBalance('500.00', $wallet);
    }

    public function test_payout_success_after_failed_is_applied_because_money_really_left(): void
    {
        [$user, $wallet] = $this->userWithWallet('500.00');
        $txn = $this->payoutTxn($user, $wallet);

        $this->send($this->evt('payout_failed', $txn))->assertStatus(200);
        $this->send($this->evt('payout_success', $txn))->assertStatus(200);

        $this->assertSame('successful', $this->txStatus($txn));
        $this->assertBalance('500.00', $wallet);
    }

    public function test_payout_refund_on_a_non_debit_transaction_is_parked(): void
    {
        [$user, $wallet] = $this->userWithWallet('500.00');
        $credit = $this->localTxn($user, $wallet, ['type' => 'credit']);

        $p = $this->evt('payout_refund', $credit);
        $this->send($p)->assertStatus(200);

        $this->assertBalance('500.00', $wallet);
        $this->assertSame('needs_review', $this->inbox($p)->status);
    }

    public function test_refund_uses_the_recorded_amount_and_writes_one_credit_ledger_row(): void
    {
        [$user, $wallet] = $this->userWithWallet('500.00');
        $txn = $this->payoutTxn($user, $wallet, '100.00');

        $this->send($this->evt('payout_refund', $txn))->assertStatus(200);

        $row = TransactionLog::where('service_type', 'payout_refund')->firstOrFail();
        $this->assertSame('credit', $row->type);
        $this->assertSame('100.00', bcadd((string)$row->amount, '0', 2));
        $this->assertSame('500.00', bcadd((string)$row->amount_before, '0', 2));
        $this->assertSame('600.00', bcadd((string)$row->amount_after, '0', 2));
    }

    /* =====================================================================
     |  6. COLLECTION STATE MACHINE (money IN)
     * ===================================================================== */

    public function test_payment_success_credits_exactly_once_and_records_the_ledger_balances(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet, ['amount' => '250.50']);

        $this->send($this->evt('payment_success', $txn))->assertStatus(200);

        $fresh = TransactionLog::find($txn->id);
        $this->assertSame('successful', $fresh->status);
        $this->assertBalance('1250.50', $wallet);
        $this->assertSame('1000.00', bcadd((string)$fresh->amount_before, '0', 2));
        $this->assertSame('1250.50', bcadd((string)$fresh->amount_after, '0', 2));
        $this->assertSame('success', NombaTransaction::first()->status);
    }

    public function test_money_arithmetic_has_no_float_drift(): void
    {
        [$user, $wallet] = $this->userWithWallet('0.10');
        $txn = $this->localTxn($user, $wallet, ['amount' => '0.20']);

        $this->send($this->evt('payment_success', $txn))->assertStatus(200);

        $this->assertBalance('0.30', $wallet, '0.1 + 0.2 must be exactly 0.30');
    }

    public function test_payment_failed_moves_no_money(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet);

        $this->send($this->evt('payment_failed', $txn))->assertStatus(200);

        $this->assertSame('failed', $this->txStatus($txn));
        $this->assertBalance('1000.00', $wallet);
    }

    public function test_failed_card_attempt_followed_by_a_successful_one_is_credited(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet);

        $this->send($this->evt('payment_failed', $txn))->assertStatus(200);
        $this->send($this->evt('payment_success', $txn))->assertStatus(200);

        $this->assertSame('successful', $this->txStatus($txn));
        $this->assertBalance('1100.00', $wallet);
    }

    public function test_late_payment_failed_cannot_undo_a_successful_payment(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet);

        $this->send($this->evt('payment_success', $txn))->assertStatus(200);
        $this->send($this->evt('payment_failed', $txn))->assertStatus(200)->assertSee('stale_ignored');

        $this->assertSame('successful', $this->txStatus($txn));
        $this->assertBalance('1100.00', $wallet);
    }

    public function test_reversal_debits_the_wallet_once_and_writes_a_debit_ledger_row(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet);

        $this->send($this->evt('payment_success', $txn))->assertStatus(200);
        $this->assertBalance('1100.00', $wallet);

        $reversal = $this->evt('payment_reversal', $txn);
        $this->send($reversal)->assertStatus(200);
        $this->send($reversal)->assertStatus(200)->assertSee('duplicate_ignored');

        $this->assertSame('reversed', $this->txStatus($txn));
        $this->assertBalance('1000.00', $wallet);

        $row = TransactionLog::where('service_type', 'payment_reversal')->firstOrFail();
        $this->assertSame('debit', $row->type, 'a reversal takes money out: it must be a DEBIT row');
        $this->assertSame('1100.00', bcadd((string)$row->amount_before, '0', 2));
        $this->assertSame('1000.00', bcadd((string)$row->amount_after, '0', 2));
    }

    public function test_reversal_with_insufficient_balance_is_parked_not_half_applied(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet);

        $this->send($this->evt('payment_success', $txn))->assertStatus(200);
        DB::table('wallets')->where('id', $wallet->id)->update(['amount' => '20.00']); // user spent it

        $reversal = $this->evt('payment_reversal', $txn);
        $this->send($reversal)->assertStatus(200); // 200: no endless provider retries

        $this->assertSame('successful', $this->txStatus($txn), 'must stay successful until a human decides');
        $this->assertBalance('20.00', $wallet);
        $this->assertSame('needs_review', $this->inbox($reversal)->status);

        // Provider redelivers: still settled, never reprocessed, never an error.
        $this->send($reversal)->assertStatus(200)->assertSee('duplicate_ignored');
    }

    public function test_reversal_with_a_different_amount_is_parked(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet);
        $this->send($this->evt('payment_success', $txn))->assertStatus(200);

        $p = $this->evt('payment_reversal', $txn, ['transactionAmount' => 40]);
        $this->send($p)->assertStatus(200);

        $this->assertBalance('1100.00', $wallet);
        $this->assertSame('needs_review', $this->inbox($p)->status);
    }

    public function test_reversal_before_success_closes_the_payment_and_the_late_success_does_not_credit(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet);

        $this->send($this->evt('payment_reversal', $txn))->assertStatus(200);
        $this->assertSame('reversed', $this->txStatus($txn));
        $this->assertBalance('1000.00', $wallet);

        $this->send($this->evt('payment_success', $txn))->assertStatus(200)->assertSee('stale_ignored');
        $this->assertBalance('1000.00', $wallet, 'late success after reversal must not credit');
    }

    /* =====================================================================
     |  7. VIRTUAL ACCOUNT FUNDING
     * ===================================================================== */

    public function test_virtual_account_deposit_credits_only_the_owning_wallet(): void
    {
        [$owner, $ownerWallet] = $this->userWithWallet('1000.00');
        [, $otherWallet] = $this->userWithWallet('777.00');
        $this->virtualAccountFor($owner);

        $this->send($this->vaEvent('9679130245', 500))->assertStatus(200);

        $this->assertBalance('1500.00', $ownerWallet);
        $this->assertBalance('777.00', $otherWallet, 'other users must be untouched');
    }

    public function test_virtual_account_deposit_to_unknown_account_is_parked_and_credits_nobody(): void
    {
        [, $wallet] = $this->userWithWallet('1000.00');

        $p = $this->vaEvent('0000000000', 500);
        $this->send($p)->assertStatus(200);

        $this->assertBalance('1000.00', $wallet);
        $this->assertSame('needs_review', $this->inbox($p)->status);
        $this->assertSame(0, TransactionLog::where('provider', 'nomba')->count());
    }

    public function test_virtual_account_deposit_with_zero_or_negative_amount_is_ignored(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $this->virtualAccountFor($user);

        foreach ([0, -50] as $amount) {
            $this->send($this->vaEvent('9679130245', $amount))->assertStatus(200);
        }

        $this->assertBalance('1000.00', $wallet);
        $this->assertSame(0, TransactionLog::where('provider', 'nomba')->count());
    }

    public function test_virtual_account_deposit_with_fee_keeps_a_consistent_ledger_chain(): void
    {
        TransactionFee::forceCreate(['provider' => 'nomba', 'type' => 'deposit', 'min' => 0, 'max' => 10000000, 'fee' => 50]);

        [$user, $wallet] = $this->userWithWallet('1000.00');
        $this->virtualAccountFor($user);

        $p = $this->vaEvent('9679130245', 500);
        $this->send($p)->assertStatus(200);

        $this->assertBalance('1450.00', $wallet);

        $credit = TransactionLog::where('provider', 'nomba')->where('type', 'credit')->firstOrFail();
        $fee = TransactionLog::where('service_type', 'transaction_fee')->firstOrFail();

        $this->assertSame('1000.00', bcadd((string)$credit->amount_before, '0', 2));
        $this->assertSame('1500.00', bcadd((string)$credit->amount_after, '0', 2));
        $this->assertSame('1500.00', bcadd((string)$fee->amount_before, '0', 2), 'fee starts where the credit ended');
        $this->assertSame('1450.00', bcadd((string)$fee->amount_after, '0', 2));
        $this->assertNotSame($credit->transaction_reference, $fee->transaction_reference,
            'fee row must not share the payment reference (unique index + lookup collisions)');
    }

    public function test_a_later_reversal_finds_the_payment_not_the_fee_row(): void
    {
        TransactionFee::forceCreate(['provider' => 'nomba', 'type' => 'deposit', 'min' => 0, 'max' => 10000000, 'fee' => 50]);

        [$user, $wallet] = $this->userWithWallet('1000.00');
        $this->virtualAccountFor($user);

        $deposit = $this->vaEvent('9679130245', 500);
        $this->send($deposit)->assertStatus(200);
        $this->assertBalance('1450.00', $wallet);

        // Reversal events are looked up by transactionId: same value as the deposit's reference.
        $reversal = $this->payload('payment_reversal', [
            'transactionId' => 'REV-' . Str::uuid(),
            'merchantTxRef' => $deposit['data']['transaction']['transactionId'],
            'transactionAmount' => 500,
        ]);
        $this->send($reversal)->assertStatus(200);

        $this->assertBalance('950.00', $wallet, '500 taken back; the 50 fee is NOT refunded by this flow');
    }

    /* =====================================================================
     |  8. FAILURE HANDLING, RETRIES, ROLLBACK, ALERTING
     * ===================================================================== */

    public function test_event_for_an_unknown_transaction_returns_503_so_nomba_retries(): void
    {
        $p = $this->payload('payout_success', ['merchantTxRef' => 'NOT-HERE-YET']);
        $this->send($p)->assertStatus(503);

        $row = $this->inbox($p);
        $this->assertSame('failed', $row->status);
        $this->assertSame(1, (int)$row->attempts);
        $this->assertStringContainsString('no local transaction', (string)$row->last_error);
        $this->assertNotNull($row->next_retry_at);
    }

    public function test_failed_event_succeeds_on_replay_once_the_missing_row_exists(): void
    {
        [$user, $wallet] = $this->userWithWallet('500.00');
        $ref = 'PAYOUT-' . Str::upper(Str::random(8));

        $p = $this->payload('payout_success', ['merchantTxRef' => $ref]);
        $this->send($p)->assertStatus(503);

        $txn = $this->payoutTxn($user, $wallet);
        $txn->update(['transaction_reference' => $ref]);

        $result = $this->controller()->replayEvent((int)$this->inbox($p)->id);

        $this->assertSame(200, $result['http']);
        $this->assertSame('successful', $this->txStatus($txn));
        $this->assertSame('processed', $this->inbox($p)->status);
    }

    public function test_event_becomes_dead_after_max_attempts_and_is_then_acknowledged(): void
    {
        $p = $this->payload('payout_success', ['merchantTxRef' => 'NEVER-EXISTS']);
        $this->send($p)->assertStatus(503);

        DB::table('payment_webhook_events')->where('id', $this->inbox($p)->id)
            ->update(['attempts' => self::MAX_ATTEMPTS - 1]);

        $this->send($p)->assertStatus(503);
        $this->assertSame('dead', $this->inbox($p)->status);

        // Settled: further deliveries are acknowledged so Nomba stops retrying; a human replays it.
        $this->send($p)->assertStatus(200)->assertSee('duplicate_ignored');
    }

    public function test_a_failure_mid_processing_rolls_everything_back(): void
    {
        // A transaction pointing at a wallet that does not exist (needs no FK on wallet_id; if you have one,
        // simulate the failure another way, e.g. mock the wallet lookup to throw).
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet, ['wallet_id' => 999999]);

        $p = $this->evt('payment_success', $txn);
        $this->send($p)->assertStatus(503);

        $this->assertSame('pending', $this->txStatus($txn), 'must never be marked paid without crediting');
        $this->assertSame(0, NombaTransaction::count());
        $this->assertSame('failed', $this->inbox($p)->status, 'the failure itself must survive the rollback');
    }

    public function test_notifications_are_sent_only_after_a_committed_success(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet);

        // failing run: nothing should be pushed
        $this->send($this->payload('payout_success', ['merchantTxRef' => 'NOPE']))->assertStatus(503);
        Event::assertNotDispatched(PushNotificationEvent::class);

        // successful run: pushed
        $this->send($this->evt('payment_success', $txn))->assertStatus(200);
        Event::assertDispatched(PushNotificationEvent::class);
    }

    public function test_reprocess_stuck_retries_failed_events_whose_retry_time_has_come(): void
    {
        [$user, $wallet] = $this->userWithWallet('500.00');
        $ref = 'PAYOUT-' . Str::upper(Str::random(8));

        $p = $this->payload('payout_success', ['merchantTxRef' => $ref]);
        $this->send($p)->assertStatus(503);

        $txn = $this->payoutTxn($user, $wallet);
        $txn->update(['transaction_reference' => $ref]);

        DB::table('payment_webhook_events')->where('id', $this->inbox($p)->id)->update([
            'next_retry_at' => now()->subMinute(),
            'updated_at' => now()->subMinutes(5),
        ]);

        $this->assertSame(1, $this->controller()->reprocessStuck());
        $this->assertSame('processed', $this->inbox($p)->status);
        $this->assertSame('successful', $this->txStatus($txn));
    }

    public function test_reprocess_stuck_skips_events_that_are_not_due_yet(): void
    {
        $p = $this->payload('payout_success', ['merchantTxRef' => 'LATER']);
        $this->send($p)->assertStatus(503); // next_retry_at is in the future

        DB::table('payment_webhook_events')->where('id', $this->inbox($p)->id)
            ->update(['updated_at' => now()->subMinutes(5)]);

        $this->assertSame(0, $this->controller()->reprocessStuck());
    }

    public function test_reprocess_stuck_recovers_an_event_stored_but_never_processed(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet);
        $p = $this->evt('payment_success', $txn);

        // simulates a crash between "stored" and "processed"
        DB::table('payment_webhook_events')->insert([
            'provider' => 'nomba',
            'event_key' => 'payment_success:' . $p['data']['transaction']['transactionId'],
            'event_type' => 'payment_success',
            'payload' => json_encode($p),
            'status' => 'received',
            'attempts' => 0,
            'created_at' => now()->subMinutes(10),
            'updated_at' => now()->subMinutes(10),
        ]);

        $this->controller()->reprocessStuck();

        $this->assertBalance('1100.00', $wallet);
        $this->assertSame('processed', $this->inbox($p)->status);
    }

    public function test_reprocess_stuck_does_not_race_a_request_that_is_in_flight(): void
    {
        $p = $this->payload('payment_success');
        DB::table('payment_webhook_events')->insert([
            'provider' => 'nomba',
            'event_key' => 'payment_success:' . $p['data']['transaction']['transactionId'],
            'event_type' => 'payment_success',
            'payload' => json_encode($p),
            'status' => 'received',
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(), // just arrived
        ]);

        $this->assertSame(0, $this->controller()->reprocessStuck());
    }

    public function test_events_needing_attention_are_alerted_exactly_once_and_never_auto_retried(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet);

        $p = $this->evt('payment_success', $txn, ['transactionAmount' => 999]); // mismatch => needs_review
        $this->send($p)->assertStatus(200);
        $this->assertNull($this->inbox($p)->alerted_at);

        $this->controller()->reprocessStuck();
        $alertedAt = $this->inbox($p)->alerted_at;
        $this->assertNotNull($alertedAt);

        $this->controller()->reprocessStuck();
        $this->assertSame($alertedAt, $this->inbox($p)->alerted_at, 'alert only once');
        $this->assertBalance('1000.00', $wallet, 'needs_review is never auto-retried');
    }

    public function test_manual_replay_of_a_parked_event_after_the_cause_is_fixed(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet, ['amount' => '100.00']);

        $p = $this->evt('payment_success', $txn, ['transactionAmount' => 150]);
        $this->send($p)->assertStatus(200);
        $this->assertSame('needs_review', $this->inbox($p)->status);

        // ops confirm the true amount is 150 and correct the recorded amount, then replay
        $txn->update(['amount' => '150.00']);
        $this->controller()->replayEvent((int)$this->inbox($p)->id);

        $this->assertBalance('1150.00', $wallet);
        $this->assertSame('processed', $this->inbox($p)->status);
    }

    /* =====================================================================
     |  9. STORAGE + SCHEMA GUARANTEES (deployment checks)
     * ===================================================================== */

    public function test_inbox_stores_the_exact_payload_for_audit(): void
    {
        [$user, $wallet] = $this->userWithWallet('1000.00');
        $txn = $this->localTxn($user, $wallet);

        $p = $this->evt('payment_success', $txn);
        $this->send($p)->assertStatus(200);

        $row = $this->inbox($p);
        $this->assertSame($p['data']['transaction']['transactionId'], json_decode($row->payload, true)['data']['transaction']['transactionId']);
        $this->assertSame($p['requestId'], $row->request_id);
        $this->assertSame('nomba', $row->provider);
    }

    public function test_schema_inbox_rejects_a_second_row_with_the_same_provider_and_event_key(): void
    {
        $row = [
            'provider' => 'nomba', 'event_key' => 'payment_success:dup', 'event_type' => 'payment_success',
            'payload' => '{}', 'status' => 'received', 'created_at' => now(), 'updated_at' => now(),
        ];
        DB::table('payment_webhook_events')->insert($row);

        $this->expectException(QueryException::class);
        DB::table('payment_webhook_events')->insert($row);
    }

    public function test_schema_transaction_logs_rejects_a_duplicate_provider_reference(): void
    {
        // If this fails, run the REQUIRED unique-index ALTER from the controller docblock.
        [$user, $wallet] = $this->userWithWallet();
        $first = $this->localTxn($user, $wallet, ['transaction_reference' => 'DUP-REF']);

        $this->expectException(QueryException::class);
        $this->localTxn($user, $wallet, ['transaction_reference' => $first->transaction_reference]);
    }
}

/*
 * ─────────────────────────────────────────────────────────────────────────────
 *  TRUE CONCURRENCY (cannot be done inside one PHPUnit process: one DB connection, no parallelism)
 * ─────────────────────────────────────────────────────────────────────────────
 *  Run against a local server + MySQL after seeding one pending credit transaction:
 *
 *   1. In `php artisan tinker`, build ONE signed request (same headers + body) for that transaction,
 *      using the same signing rule as sign() above, and save the body to body.json.
 *   2. Fire 25 identical deliveries at the same instant:
 *        seq 25 | xargs -P25 -I{} curl -s -o /dev/null -w "%{http_code}\n" -X POST "$URL" \
 *          -H "Content-Type: application/json" -H "nomba-signature: $SIG" -H "nomba-timestamp: $TS" \
 *          --data @body.json
 *   3. Expect: every response 200 (or a retried 5xx that later succeeds), and in the database:
 *        SELECT COUNT(*) FROM payment_webhook_events WHERE event_key = '<type>:<transactionId>';   -- exactly 1
 *        SELECT COUNT(*) FROM transaction_logs WHERE transaction_reference LIKE '%<ref>%';          -- no duplicates
 *        wallet balance = start + amount (exactly once)
 *   4. Repeat with payout_failed + payout_refund fired together (two different events, same payout):
 *        balance must rise by the payout amount exactly once.
 */
