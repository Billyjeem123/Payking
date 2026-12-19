<?php

namespace App\Http\Controllers\v1\Payment;

use App\Helpers\PaymentLogger;
use App\Helpers\Utility;
use App\Http\Controllers\Controller;
use App\Http\Requests\GlobalRequest;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\InAppTransferReceivedNotification;
use App\Notifications\InAppTransferSentNotification;
use App\Services\ActivityTracker;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

class SecureInAppTransferController extends Controller
{
    private const SCALE = 2;
    protected ActivityTracker $tracker;

    public function __construct(ActivityTracker $activityTracker)
    {
        $this->tracker = $activityTracker;
    }

    /**
     * Primary entry point for In-App Transfers
     */
    public function InAppTransferNow(GlobalRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $idempotencyKey = request()->attributes->get('idempotency_key') ?? request()->header('X-Idempotency-Key');
        $sender = Auth::user();

        Utility::ensureIsNotRateLimited();

        try {
            // 1. Strict bcmath Amount Sanitization
            $amount = $this->validateAndSanitizeAmount($validated['amount'] ?? null);
            $recipient = $this->validateRecipient($validated['identifier'], $sender);

            if (!$this->verifyTransactionPin($sender, $validated['transaction_pin'])) {
                throw new TransferException('Invalid transaction PIN', 401);
            }

            // 2. Early Idempotency Intercept (Check before acquiring distributed locks)
            if ($idempotencyKey) {
                $existingLog = TransactionLog::where('idempotency_key', $idempotencyKey)
                    ->where('user_id', $sender->id)
                    ->first();

                if ($existingLog) {
                    return response()->json([
                        'status' => true,
                        'message' => 'Transaction already processed successfully',
                        'data' => [
                            'reference' => $existingLog->transaction_reference,
                            'new_balance' => $existingLog->amount_after,
                        ]
                    ], 200);
                }
            }

            // 3. Lock targeted to Sender's isolated resource key
            $lockKey = "transfer_lock:user_{$sender->id}";

            $result = Utility::executeWithWalletLock(function () use ($sender, $recipient, $amount, $idempotencyKey, $validated) {

                return DB::transaction(function () use ($sender, $recipient, $amount, $idempotencyKey, $validated) {

                    PaymentLogger::log("[IN-APP-TRANSFER] Processing for sender {$sender->id} to recipient {$recipient->id} Amount: {$amount}", [
                        ['correlation_id' => $idempotencyKey]
                    ]);

                    // A. Deadlock Prevention: Sequential row-level locking by sorted User ID
                    $wallets = $this->lockWalletsSequentially($sender, $recipient);
                    /** @var Wallet $senderWallet */
                    $senderWallet = $wallets['sender'];
                    /** @var Wallet $recipientWallet */
                    $recipientWallet = $wallets['recipient'];

                    // B. Precise bcmath string balances
                    $senderBalanceBefore = $this->decimal($senderWallet->amount);
                    $recipientBalanceBefore = $this->decimal($recipientWallet->amount);

                    // C. Insufficient balance check
                    if (bccomp($senderBalanceBefore, $amount, self::SCALE) < 0) {
                        PaymentLogger::log("[IN-APP-TRANSFER] Insufficient balance for sender {$sender->id}. Required: {$amount}, Available: {$senderBalanceBefore}", [
                            ['correlation_id' => $idempotencyKey]
                        ]);
                        throw new TransferException('Insufficient balance.', 400);
                    }


                    // D. Calculate Exact New Balances using bcmath
                    $senderBalanceAfter = bcsub($senderBalanceBefore, $amount, self::SCALE);
                    $recipientBalanceAfter = bcadd($recipientBalanceBefore, $amount, self::SCALE);

                    // E. Atomic Single-Statement Balance Commit
                    $senderWallet->forceFill(['amount' => $senderBalanceAfter])->save();
                    $recipientWallet->forceFill(['amount' => $recipientBalanceAfter])->save();

                    $reference = Utility::txRef("in-app", "internal", true, $recipient->first_name);

                    PaymentLogger::log("[IN-APP-TRANSFER-{$reference}] Balances updated - Sender: {$senderBalanceBefore} → {$senderBalanceAfter}, Recipient: {$recipientBalanceBefore} → {$recipientBalanceAfter}", [
                        ['correlation_id' => $idempotencyKey]
                    ]);

                    // F. Dual-Entry Ledger Persistence
                    $this->logTransferTransaction(
                        $sender, $recipient, $amount, $reference, $idempotencyKey,
                        $senderWallet->id, $recipientWallet->id,
                        $senderBalanceBefore, $recipientBalanceBefore,
                        $senderBalanceAfter, $recipientBalanceAfter
                    );

                    $this->trackTransferActivity($sender, $recipient, $amount, $reference, $idempotencyKey);

                    return [
                        'sender' => $sender,
                        'recipient' => $recipient,
                        'amount' => $amount,
                        'reference' => $reference,
                        'new_balance' => $senderBalanceAfter
                    ];
                });

            }, 'IN-APP-TRANSFER', $idempotencyKey ?? $lockKey);

            // Post-commit async notifications
            $this->sendTransferNotifications($result);

            return $this->successResponse($result);

        } catch (TransferException $e) {
            return $this->errorResponse($e->getMessage(), $e->getCode() ?: 400);
        } catch ( QueryException $e) {
            if ($e->getCode() == 23000) {
                return $this->errorResponse($e->getMessage(), 429);
            }
            throw $e;
        } catch (Throwable $e) {
            PaymentLogger::log('[IN-APP-TRANSFER] Transfer engine failure', [
                'user_id' => $sender->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            return $this->errorResponse('An unexpected error occurred.', 400);
        }
    }

    /**
     * Prevents Deadlocks by sorting User IDs before locking rows
     */
    private function lockWalletsSequentially(User $sender, User $recipient): array
    {
        $ids = collect([$sender->id, $recipient->id])->sort()->values();

        $wallets = Wallet::whereIn('user_id', $ids)
            ->lockForUpdate()
            ->get()
            ->keyBy('user_id');

        $sWallet = $wallets->get($sender->id);
        $rWallet = $wallets->get($recipient->id);

        if (!$sWallet || !$rWallet) throw new TransferException('Account wallet not found.', 404);
        if ($sWallet->status === 'locked') throw new TransferException('Your wallet is restricted.', 423);
        if ($rWallet->status === 'locked') throw new TransferException('Recipient wallet is frozen.', 423);

        return ['sender' => $sWallet, 'recipient' => $rWallet];
    }

    /**
     * Records the dual-entry transaction logs with unique reference constraints
     */
    private function logTransferTransaction(
        User $sender, User $recipient, string $amount, string $ref, ?string $key,
        int $sWalletId, int $rWalletId,
        string $sBef, string $rBef, string $sAft, string $rAft
    ): void {
        $common = [
            'idempotency_key'       => $key,
            'status'                => 'successful',
            'currency'              => 'NGN',
            'channel'               => 'internal',
            'service_type'          => 'wallet_transfer',
            'provider'              => 'internal',
            'image'                 => Utility::getAppLogo(),
            'ip_address'            => request()->ip(),
        ];

        // 1. Debit Ledger Entry (Sender) -> Suffixed with -OUT
        TransactionLog::create(array_merge($common, [
            'transaction_reference' => "{$ref}-OUT",
            'user_id'               => $sender->id,
            'wallet_id'             => $sWalletId,
            'category'              => 'wallet_transfer_out',
            'type'                  => 'debit',
            'amount'                => $amount,
            'amount_before'         => $sBef,
            'amount_after'          => $sAft,
            'description'           => "Transfer to {$recipient->first_name}",
        ]));

        // 2. Credit Ledger Entry (Recipient) -> Suffixed with -IN
        TransactionLog::create(array_merge($common, [
            'transaction_reference' => "{$ref}-IN",
            'user_id'               => $recipient->id,
            'wallet_id'             => $rWalletId,
            'category'              => 'wallet_transfer_in',
            'type'                  => 'credit',
            'amount'                => $amount,
            'amount_before'         => $rBef,
            'amount_after'          => $rAft,
            'description'           => "Received from {$sender->first_name}",
        ]));
    }

    private function verifyTransactionPin(User $user, string $pin): bool
    {
        return password_verify($pin, $user->pin);
    }


    private function validateAndSanitizeAmount(mixed $amount): string
    {
        $parsed = $this->decimal($amount);
        if (!$parsed || bccomp($parsed, '0', self::SCALE) <= 0) {
            throw new TransferException('Invalid transaction amount.', 400);
        }
        return $parsed;
    }

    private function validateRecipient(string $identifier, User $sender): User
    {
        $recipient = User::where('email', $identifier)->first();
        if (!$recipient) throw new TransferException('Recipient not found.', 404);
        if ($recipient->id === $sender->id) throw new TransferException('Self-transfer is not allowed.', 400);
        return $recipient;
    }

    private function sendTransferNotifications(array $data): void
    {
        try {
            $data['sender']->notify(new InAppTransferSentNotification($data['recipient'], $data['amount'], $data['reference'], $data['new_balance']));
            $data['recipient']->notify(new InAppTransferReceivedNotification($data['sender'], $data['amount'], $data['reference']));

            $formattedAmount = number_format((float) $data['amount'], 2);
            $recipientName   = trim(($data['recipient']->first_name ?? '') . ' ' . ($data['recipient']->last_name ?? '')) ?: 'recipient';
            $senderName      = trim(($data['sender']->first_name ?? '') . ' ' . ($data['sender']->last_name ?? '')) ?: 'a ReonCash user';

            event(new \App\Events\PushNotificationEvent(
                $data['sender'],
                'Transfer Sent',
                "You sent ₦{$formattedAmount} to {$recipientName}.",
                ['category' => 'transaction', 'reference' => (string) $data['reference'], 'type' => 'in_app_transfer_sent']
            ));

            event(new \App\Events\PushNotificationEvent(
                $data['recipient'],
                'Money Received',
                "You received ₦{$formattedAmount} from {$senderName}.",
                ['category' => 'transaction', 'reference' => (string) $data['reference'], 'type' => 'in_app_transfer_received']
            ));
        } catch (\Exception $e) {
            PaymentLogger::error('Notification failure: ' . $e->getMessage());
        }
    }

    private function trackTransferActivity(User $sender, User $recipient, string $amount, string $ref, ?string $key): void
    {
        $this->tracker->track('wallet_transfer', "Sent ₦{$amount} to {$recipient->first_name}", [
            'sender_id'       => $sender->id,
            'recipient_id'    => $recipient->id,
            'reference'       => $ref,
            'idempotency_key' => $key
        ]);
    }

    private function successResponse(array $result): JsonResponse
    {
        return response()->json([
            'status' => true,
            'message' => 'Transfer successful',
            'data' => [
                'reference' => $result['reference'],
                'new_balance' => $result['new_balance']
            ]
        ], 200);
    }

    private function errorResponse(string $message, int $code): JsonResponse
    {
        return response()->json(['status' => false, 'message' => $message], $code);
    }

    private function decimal(mixed $v): ?string
    {
        if ($v === null || $v === '') return null;
        if (is_float($v)) $v = number_format($v, self::SCALE, '.', '');
        if (!is_string($v) && !is_int($v)) return null;

        return preg_match('/^\d+(\.\d{1,18})?$/', (string) $v) ? bcadd((string) $v, '0', self::SCALE) : null;
    }
}
