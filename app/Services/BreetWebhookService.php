<?php

namespace App\Services;

use App\Exceptions\RetryWebhookLater;
use App\Helpers\CryptoToCash;
use App\Helpers\Utility;
use App\Models\CryptoToCashDepositAddress;
use App\Models\Settings;
use App\Models\TransactionLog;
use App\Models\UnallocatedCryptoDeposit;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\BreetDepositFlaggedNotification;
use App\Notifications\CryptoToCashNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class BreetWebhookService
{
    private const PROVIDER = 'breet';
    private const INBOX_TABLE = 'payment_webhook_events';
    private const SCALE = 2;
    private const SETTLED_INBOX_STATES = ['processed', 'needs_review', 'dead'];
    private const TERMINAL_TX_STATES = ['successful', 'completed', 'failed', 'refunded'];

    private BreetService $breetService;

    public function __construct(BreetService $breetService)
    {
        $this->breetService = $breetService;
    }

    /**
     * Entry point: Dual-phase inbox pattern for Breet webhooks.
     * Always processes Breet webhooks regardless of the active crypto provider setting.
     */
    public function dispatchAndHandle(array $payload): JsonResponse
    {
        $event     = (string) ($payload['event'] ?? '');
        $reference = isset($payload['id']) && $payload['id'] !== '' ? (string) $payload['id'] : null;
        $eventId   = isset($payload['eventId']) && $payload['eventId'] !== '' ? (string) $payload['eventId'] : null;

        $logContext = [
            'provider'  => self::PROVIDER,
            'event'     => $event,
            'event_id'  => $eventId,
            'reference' => $reference,
            'tx_hash'   => $payload['txHash'] ?? null,
        ];

        CryptoToCash::log('Breet Webhook Received', $logContext);

        if ($event === '' || !$reference) {
            CryptoToCash::error('Breet Webhook Rejected: Missing event or id', $logContext);
            return response()->json(['status' => 'invalid_payload'], 400);
        }

        // Deduplicate on Breet's eventId when provided, otherwise fallback to event + trade/address id
        $eventKey = $eventId ? "event:{$eventId}" : "{$event}:{$reference}";

        // PHASE 1: Register inbox row outside money transaction
        DB::table(self::INBOX_TABLE)->insertOrIgnore([
            'provider'   => self::PROVIDER,
            'event_key'  => $eventKey,
            'event_type' => $event,
            'reference'  => $reference,
            'request_id' => $eventId,
            'payload'    => json_encode($payload),
            'status'     => 'received',
            'attempts'   => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $inboxId = (int) DB::table(self::INBOX_TABLE)
            ->where('provider', self::PROVIDER)
            ->where('event_key', $eventKey)
            ->value('id');

        try {
            $result = DB::transaction(function () use ($inboxId, $event, $payload, $logContext) {
                // PHASE 2: Lock inbox row inside transaction
                $inboxRow = DB::table(self::INBOX_TABLE)
                    ->where('id', $inboxId)
                    ->lockForUpdate()
                    ->first();

                if (!$inboxRow) {
                    throw new \RuntimeException("Breet webhook inbox row {$inboxId} not found");
                }

                if (in_array($inboxRow->status, self::SETTLED_INBOX_STATES, true)) {
                    CryptoToCash::log('Breet Webhook Ignored: Already Processed in Inbox', $logContext);
                    return ['status' => 'duplicate_ignored'];
                }

                $workResult = $this->routeEvent($event, $payload, $logContext);
                $needsReview = ($workResult['status'] ?? '') === 'manual_review_required';

                DB::table(self::INBOX_TABLE)->where('id', $inboxId)->update([
                    'status'          => $needsReview ? 'needs_review' : 'processed',
                    'result'          => $workResult['status'] ?? 'success',
                    'attempts'        => DB::raw('attempts + 1'),
                    'processed_at'    => now(),
                    'last_attempt_at' => now(),
                    'last_error'      => null,
                    'updated_at'      => now(),
                ]);

                return $workResult;
            }, 3);
        } catch (Throwable $e) {
            // PHASE 3: Record failure after rollback so Breet retries
            DB::table(self::INBOX_TABLE)->where('id', $inboxId)->update([
                'status'          => 'failed',
                'attempts'        => DB::raw('attempts + 1'),
                'last_error'      => mb_substr(get_class($e) . ': ' . $e->getMessage(), 0, 500),
                'last_attempt_at' => now(),
                'updated_at'      => now(),
            ]);

            CryptoToCash::error("Breet Webhook Processing Failed: {$e->getMessage()}", array_merge($logContext, [
                'exception' => get_class($e),
            ]));

            return $e instanceof RetryWebhookLater
                ? response()->json(['status' => 'retry_later'], 503)
                : response()->json(['error' => 'internal_error'], 500);
        }

        // Post-commit side effects (notifications, bank payout dispatch)
        if (isset($result['after']) && is_callable($result['after'])) {
            try {
                ($result['after'])();
            } catch (Throwable $e) {
                CryptoToCash::error("Breet Post-Commit Side Effect Exception: {$e->getMessage()}", $logContext);
            }
        }

        return response()->json(['status' => $result['status'] ?? 'success'], 200);
    }

    private function routeEvent(string $event, array $payload, array $logContext): array
    {
        return match ($event) {
            'trade.completed'         => $this->handleTradeCompleted($payload, $logContext),
            'trade.pending'           => $this->handleTradePending($payload, $logContext),
            'trade.flagged'           => $this->handleTradeFlagged($payload, $logContext),
            'trade.deleted'           => $this->handleTradeDeleted($payload, $logContext),
            'trade.address.created'   => $this->handleAddressCreated($payload, $logContext),
            'trade.settlement.failed' => $this->handleSettlementFailed($payload, $logContext),
            'withdrawal.pending',
            'withdrawal.processing',
            'withdrawal.completed',
            'withdrawal.reversed',
            'withdrawal.rejected'     => $this->handleWithdrawalEvent($event, $payload, $logContext),
            default                   => ['status' => 'ignored_unsupported_event'],
        };
    }

    /**
     * Handle trade.completed: verify, attribute to user, calculate NGN + platform fee,
     * and atomically credit wallet or dispatch external bank payout.
     */
    private function handleTradeCompleted(array $payload, array $logContext): array
    {
        $tradeId            = (string) ($payload['id'] ?? '');
        $txHash             = isset($payload['txHash']) && $payload['txHash'] !== '' ? (string) $payload['txHash'] : null;
        $destinationAddress = trim((string) ($payload['destinationAddress'] ?? ''));
        $label              = isset($payload['destinationDescription']) ? trim((string) $payload['destinationDescription']) : null;
        $breetAssetId       = (string) ($payload['asset'] ?? '');
        $rawCryptoAmount    = $payload['cryptoAmount'] ?? 0;
        $cryptoAmount       = sprintf('%.8f', (float) $rawCryptoAmount);

        if ($tradeId === '' || $destinationAddress === '' || $breetAssetId === '' || bccomp($cryptoAmount, '0', 8) <= 0) {
            CryptoToCash::error('Breet trade.completed ignored: missing required fields', $logContext);
            return ['status' => 'ignored_invalid_payload'];
        }

        $parsedAsset = $this->breetService->parseBreetAsset($breetAssetId);
        $asset       = $parsedAsset['asset'];
        $network     = $parsedAsset['network'];

        try {
            // 1. Secondary deduplication under pessimistic lock (protects even if eventId changes)
            $existingTx = TransactionLog::where('provider', self::PROVIDER)
                ->where(function ($query) use ($tradeId) {
                    $query->where('vtpass_transaction_id', $tradeId)
                        ->orWhere('transaction_reference', $tradeId);
                })
                ->lockForUpdate()
                ->first();

            if ($existingTx && in_array($existingTx->status, ['successful', 'completed', 'pending'], true)) {
                CryptoToCash::log('Breet trade.completed ignored: already settled locally', $logContext);
                return ['status' => 'duplicate_ignored'];
            }

            // 2. Optional defence-in-depth verification via Breet API (GET /trades/transactions/{id})
            if (config('services.breet.webhook_verify_via_api', false)) {
                $remote = $this->breetService->fetchTransactionById($tradeId);
                if (!$remote) {
                    throw new RetryWebhookLater("Unable to verify Breet trade {$tradeId} via API");
                }

                $remoteStatus   = strtolower((string) ($remote['status'] ?? ''));
                $remoteAddress  = trim((string) ($remote['address'] ?? $remote['destinationAddress'] ?? ''));
                $remoteTxHash   = trim((string) ($remote['txHash'] ?? ''));
                $walletCredited = array_key_exists('walletCredited', $remote) ? (bool) $remote['walletCredited'] : true;

                if (
                    $remoteStatus !== 'completed'
                    || !$walletCredited
                    || ($remoteAddress !== '' && strcasecmp($remoteAddress, $destinationAddress) !== 0)
                    || ($txHash !== null && $remoteTxHash !== '' && strcasecmp($remoteTxHash, $txHash) !== 0)
                ) {
                    CryptoToCash::error('Breet API verification mismatch on trade.completed', array_merge($logContext, [
                        'remote_status'   => $remoteStatus,
                        'remote_address'  => $remoteAddress,
                        'remote_tx_hash'  => $remoteTxHash,
                        'wallet_credited' => $walletCredited,
                    ]));
                    return ['status' => 'manual_review_required'];
                }
            }

            // 3. Resolve gross NGN settlement amount (prevents double conversion)
            $grossNgn = $this->resolveGrossNgnAmount($payload);
            if ($grossNgn === null) {
                CryptoToCash::error('Breet trade.completed parked: unable to determine valid NGN settlement amount', array_merge($logContext, [
                    'currency'        => $payload['currency'] ?? null,
                    'amount_credited' => $payload['amountCredited'] ?? null,
                    'amount_in_usd'   => $payload['amountInUSD'] ?? null,
                    'rate'            => $payload['rate'] ?? null,
                    'amount_settled'  => $payload['amountSettled'] ?? null,
                ]));
                return ['status' => 'manual_review_required'];
            }

            if (bccomp($grossNgn, '0', self::SCALE) <= 0) {
                return ['status' => 'ignored_invalid_payload'];
            }

            // 4. Resolve deposit address ownership strictly within provider = 'breet'
            $depositAddress = $this->findBreetDepositAddress($destinationAddress);
            $labelUserId    = $this->breetService->parseUserIdFromLabel($label);

            if ($depositAddress && $labelUserId !== null && (int) $depositAddress->user_id !== $labelUserId) {
                CryptoToCash::error('Breet address/label user ownership mismatch', array_merge($logContext, [
                    'address_user_id' => $depositAddress->user_id,
                    'label_user_id'   => $labelUserId,
                ]));
                return ['status' => 'manual_review_required'];
            }

            if (!$depositAddress) {
                UnallocatedCryptoDeposit::updateOrCreate(
                    ['event_id' => $tradeId],
                    [
                        'deposit_tx_hash' => $txHash ?: $tradeId,
                        'asset'           => $asset,
                        'network'         => $network,
                        'crypto_amount'   => $cryptoAmount,
                        'ngn_amount'      => $grossNgn,
                        'reason'          => 'NO_MATCHING_BREET_ADDRESS',
                        'raw_payload'     => $payload,
                        'status'          => 'pending_review',
                    ]
                );

                CryptoToCash::log('Breet deposit queued as unallocated: no matching local address', array_merge($logContext, [
                    'destination_address' => $destinationAddress,
                    'asset'               => $asset,
                    'network'             => $network,
                ]));

                return ['status' => 'unallocated_queued'];
            }

            $user = $depositAddress->user;
            if (!$user) {
                throw new RetryWebhookLater("User missing for Breet deposit address #{$depositAddress->id}");
            }

            // 5. Determine whether Breet per-address auto-settlement is handling the external bank payout directly
            $setting        = $user->cryptoSetting;
            $rawAddrMeta    = is_array($depositAddress->raw_response) ? $depositAddress->raw_response : [];
            $amountSettled  = $this->decimal($payload['amountSettled'] ?? null);
            $markupAmount   = $this->decimal($payload['markupAmount'] ?? null) ?? '0.00';
            $markupPercent  = isset($payload['markupPercent']) ? (string) $payload['markupPercent'] : '0.00';

            $isBreetAutoSettled = ($amountSettled !== null && bccomp($amountSettled, '0', self::SCALE) > 0)
                || !empty($rawAddrMeta['auto_settlement_enabled']);

            // --- BREET DIRECT AUTO-SETTLEMENT BANK PAYOUT PATH ---
            // Breet pays the user's linked external bank directly; do NOT credit in-app wallet or dispatch a second payout.
            if ($isBreetAutoSettled) {
                $bankPayoutAmount = ($amountSettled !== null && bccomp($amountSettled, '0', self::SCALE) > 0)
                    ? $amountSettled
                    : $grossNgn;

                $payloadData = [
                    'breet_trade_id'  => $tradeId,
                    'breet_asset_id'  => $breetAssetId,
                    'asset'           => $asset,
                    'network'         => $network,
                    'crypto_amount'   => $cryptoAmount,
                    'gross_amount'    => $grossNgn,
                    'amount_settled'  => $bankPayoutAmount,
                    'markup_percent'  => $markupPercent,
                    'markup_amount'   => $markupAmount,
                    'tx_hash'         => $txHash,
                    'event_time'      => $payload['eventTime'] ?? null,
                    'settled_trades'  => $payload['settledTrades'] ?? null,
                    'flag_fee_usd'    => $payload['flagFeeUSD'] ?? 0,
                    'bank_details'    => $setting ? $setting->toArray() : null,
                ];

                $accountSuffix = $setting && !empty($setting->account_number)
                    ? " to {$setting->account_number}"
                    : '';

                $cleanCryptoAmount = $this->formatDisplayAmount($cryptoAmount);

                $bankLogData = [
                    'transaction_reference' => $tradeId,
                    'user_id'               => $user->id,
                    'wallet_id'             => null,
                    'type'                  => 'debit',
                    'category'              => 'crypto_offramp_bank',
                    'image'                 => Utility::getBankLogo($setting?->bank_code, $setting?->bank_name),
                    'amount'                => $bankPayoutAmount,
                    'charges'               => $markupAmount,
                    'vtpass_transaction_id' => $tradeId,
                    'service_type'          => 'crypto_deposit',
                    'status'                => 'pending',
                    'provider'              => self::PROVIDER,
                    'channel'               => 'breet_auto_settlement',
                    'currency'              => 'NGN',
                    'tx_hash'               => $txHash,
                    'network'               => $network,
                    'description'           => "Bank Payout · {$cleanCryptoAmount} " . strtoupper($asset) . $accountSuffix,
                    'provider_response'     => $payload,
                    'payload'               => $payloadData,
                ];

                if ($existingTx) {
                    $existingTx->update($bankLogData);
                } else {
                    TransactionLog::create($bankLogData);
                }

                return [
                    'status' => 'success',
                    'after'  => function () use ($user, $bankPayoutAmount, $cryptoAmount, $asset, $logContext) {
                        CryptoToCash::log("Breet auto-settlement bank payout recorded for User #{$user->id} (handled directly by Breet)", array_merge($logContext, [
                            'user_id'        => $user->id,
                            'amount_settled' => $bankPayoutAmount,
                            'crypto_amount'  => $cryptoAmount,
                            'asset'          => $asset,
                        ]));
                    },
                ];
            }

            // --- IN-APP WALLET CREDIT PATH ---
            $financials     = $this->calculateCryptoToCashDeduction($grossNgn);
            $netPayoutNgn   = $financials['net_user_amount'];
            $platformCharge = $financials['platform_charge'];
            $feePercentage  = $financials['fee_percentage'];

            $payloadData = [
                'breet_trade_id'  => $tradeId,
                'breet_asset_id'  => $breetAssetId,
                'asset'           => $asset,
                'network'         => $network,
                'crypto_amount'   => $cryptoAmount,
                'gross_amount'    => $grossNgn,
                'platform_charge' => $platformCharge,
                'fee_percentage'  => $feePercentage,
                'tx_hash'         => $txHash,
                'event_time'      => $payload['eventTime'] ?? null,
                'settled_trades'  => $payload['settledTrades'] ?? null,
                'flag_fee_usd'    => $payload['flagFeeUSD'] ?? 0,
            ];

            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();
            if (!$wallet) {
                throw new RetryWebhookLater("Wallet missing for user #{$user->id}");
            }

            $oldBalance = $this->decimal($wallet->amount) ?? '0.00';
            $newBalance = bcadd($oldBalance, $netPayoutNgn, self::SCALE);

            $wallet->forceFill(['amount' => $newBalance])->save();

            $cleanCryptoAmount = $this->formatDisplayAmount($cryptoAmount);

            $creditLogData = [
                'transaction_reference' => $tradeId,
                'user_id'               => $user->id,
                'wallet_id'             => $wallet->id,
                'type'                  => 'credit',
                'category'              => 'crypto_offramp',
                'image'                 => Utility::getAppLogo(),
                'amount'                => $netPayoutNgn,
                'charges'               => $platformCharge,
                'vtpass_transaction_id' => $tradeId,
                'service_type'          => 'crypto_deposit',
                'amount_before'         => $oldBalance,
                'amount_after'          => $newBalance,
                'status'                => 'successful',
                'provider'              => self::PROVIDER,
                'channel'               => 'crypto',
                'currency'              => 'NGN',
                'tx_hash'               => $txHash,
                'network'               => $network,
                'description'           => "Sold {$cleanCryptoAmount} " . strtoupper($asset),
                'provider_response'     => $payload,
                'payload'               => $payloadData,
            ];

            if ($existingTx) {
                $existingTx->update($creditLogData);
                $creditLog = $existingTx->fresh();
            } else {
                $creditLog = TransactionLog::create($creditLogData);
            }

            return [
                'status' => 'success',
                'after'  => function () use ($user, $creditLog, $payload, $netPayoutNgn, $cleanCryptoAmount, $asset, $tradeId, $logContext) {
                    CryptoToCash::log("Breet wallet credit completed for User #{$user->id}", array_merge($logContext, [
                        'user_id'        => $user->id,
                        'net_payout_ngn' => $netPayoutNgn,
                    ]));
                    $user->notify(new CryptoToCashNotification($creditLog, 'success', $payload));
                    event(new \App\Events\PushNotificationEvent(
                        $user,
                        'Crypto Sale Credited',
                        "Sold {$cleanCryptoAmount} " . strtoupper($asset) . ' — ₦' . number_format((float) $netPayoutNgn, 2) . ' credited to your wallet.',
                        ['category' => 'transaction', 'reference' => $tradeId, 'type' => 'crypto_offramp']
                    ));
                },
            ];
        } catch (UniqueConstraintViolationException $e) {
            CryptoToCash::log('Breet trade.completed duplicate caught via DB constraint', $logContext);
            return ['status' => 'duplicate_ignored'];
        }
    }

    /**
     * Handle trade.pending: on-chain detection awaiting confirmations. Never credits wallet.
     */
    private function handleTradePending(array $payload, array $logContext): array
    {
        $tradeId = (string) ($payload['id'] ?? '');
        $existingTx = TransactionLog::where('provider', self::PROVIDER)
            ->where(function ($query) use ($tradeId) {
                $query->where('vtpass_transaction_id', $tradeId)
                    ->orWhere('transaction_reference', $tradeId);
            })
            ->lockForUpdate()
            ->first();

        if ($existingTx && in_array($existingTx->status, self::TERMINAL_TX_STATES, true)) {
            CryptoToCash::log('Breet stale trade.pending ignored for terminal transaction', $logContext);
            return ['status' => 'stale_ignored'];
        }

        CryptoToCash::log('Breet trade.pending acknowledged (no wallet credit)', array_merge($logContext, [
            'confirmations'          => $payload['confirmations'] ?? 0,
            'is_wrong_asset_deposit' => (bool) ($payload['isWrongAssetDeposit'] ?? false),
        ]));

        return ['status' => 'pending_acknowledged'];
    }

    /**
     * Handle trade.flagged: held for compliance or below minimum. Never credits wallet.
     */
    private function handleTradeFlagged(array $payload, array $logContext): array
    {
        $tradeId = (string) ($payload['id'] ?? '');
        $existingTx = TransactionLog::where('provider', self::PROVIDER)
            ->where(function ($query) use ($tradeId) {
                $query->where('vtpass_transaction_id', $tradeId)
                    ->orWhere('transaction_reference', $tradeId);
            })
            ->lockForUpdate()
            ->first();

        if ($existingTx && in_array($existingTx->status, self::TERMINAL_TX_STATES, true)) {
            CryptoToCash::log('Breet stale trade.flagged ignored for terminal transaction', $logContext);
            return ['status' => 'stale_ignored'];
        }

        $destinationAddress = trim((string) ($payload['destinationAddress'] ?? $payload['address'] ?? ''));
        $asset              = strtolower((string) ($payload['asset'] ?? 'crypto'));
        $network            = strtolower((string) ($payload['network'] ?? 'default'));
        $cryptoAmount       = $this->decimal($payload['cryptoAmount'] ?? null, 8) ?? '0.00000000';
        $amountUsd          = $this->decimal($payload['amountInUSD'] ?? null, 2) ?? '0.00';
        $balanceRemaining   = $this->decimal($payload['balanceRemaining'] ?? null, 2) ?? '0.00';
        $topupCrypto        = isset($payload['topup']['cryptoAmount']) ? (string) $payload['topup']['cryptoAmount'] : '';
        $topupUsd           = $this->decimal($payload['topup']['usdAmount'] ?? null, 2) ?? $balanceRemaining;
        $subStatus          = strtolower((string) ($payload['subStatus'] ?? 'flagged'));
        $txHash             = !empty($payload['txHash']) ? (string) $payload['txHash'] : null;

        $depositAddress = $destinationAddress !== '' ? $this->findBreetDepositAddress($destinationAddress) : null;
        $user = $depositAddress?->user;

        $cleanCrypto = $this->formatDisplayAmount($cryptoAmount);
        $cleanTopup  = $topupCrypto !== '' ? $this->formatDisplayAmount($topupCrypto) : '';

        $flaggedDetails = [
            'breet_trade_id'        => $tradeId,
            'asset'                 => $asset,
            'network'               => $depositAddress?->network ?? $network,
            'crypto_amount'         => $cryptoAmount,
            'amount_usd'            => $amountUsd,
            'sub_status'            => $subStatus,
            'is_below_minimum'      => $subStatus !== 'under_review',
            'balance_remaining_usd' => $balanceRemaining,
            'topup_crypto_amount'   => $topupCrypto,
            'topup_usd_amount'      => $topupUsd,
            'destination_address'   => $destinationAddress,
            'tx_hash'               => $txHash,
            'kyt'                   => $payload['kyt'] ?? null,
            'gross_amount'          => 0,
            'platform_charge'       => 0,
        ];

        $flaggedLog = null;
        if ($user) {
            $description = $subStatus === 'under_review'
                ? "Held (Under Review) · {$cleanCrypto} " . strtoupper($asset)
                : "Held (Below Min) · {$cleanCrypto} " . strtoupper($asset) . " (Top up \${$balanceRemaining})";

            $logAttributes = [
                'transaction_reference' => $tradeId,
                'user_id'               => $user->id,
                'wallet_id'             => null,
                'type'                  => 'credit',
                'category'              => 'crypto_offramp',
                'image'                 => Utility::getCryptoIcon($asset),
                'amount'                => 0,
                'charges'               => 0,
                'vtpass_transaction_id' => $tradeId,
                'service_type'          => 'crypto_deposit',
                'status'                => 'flagged',
                'provider'              => self::PROVIDER,
                'channel'               => 'crypto',
                'currency'              => 'NGN',
                'tx_hash'               => $txHash,
                'network'               => $depositAddress?->network ?? $network,
                'description'           => $description,
                'provider_response'     => $payload,
                'payload'               => $flaggedDetails,
            ];

            if ($existingTx) {
                $existingTx->update($logAttributes);
                $flaggedLog = $existingTx->fresh();
            } else {
                $flaggedLog = TransactionLog::create($logAttributes);
            }
        }

        CryptoToCash::log('Breet trade.flagged acknowledged (no wallet credit)', array_merge($logContext, [
            'user_id'           => $user?->id,
            'sub_status'        => $subStatus,
            'balance_remaining' => $payload['balanceRemaining'] ?? null,
            'topup_crypto'      => $topupCrypto,
            'kyt'               => $payload['kyt'] ?? null,
        ]));

        return [
            'status' => 'flagged_acknowledged',
            'after'  => function () use ($user, $flaggedLog, $flaggedDetails, $subStatus, $cleanCrypto, $cleanTopup, $asset, $balanceRemaining, $tradeId) {
                if (!$user || !$flaggedLog) {
                    return;
                }

                $user->notify(new BreetDepositFlaggedNotification($flaggedLog, $flaggedDetails));

                if ($subStatus === 'under_review') {
                    $pushTitle = 'Crypto Deposit Under Review';
                    $pushBody  = "Your {$cleanCrypto} " . strtoupper($asset) . ' deposit is undergoing compliance review. We will notify you once it clears.';
                } else {
                    $pushTitle = 'Deposit Held (Below Minimum)';
                    $pushBody  = $cleanTopup !== ''
                        ? "Your {$cleanCrypto} " . strtoupper($asset) . " deposit is below the minimum. Send at least {$cleanTopup} more " . strtoupper($asset) . " (~\${$balanceRemaining}) to release your funds."
                        : "Your {$cleanCrypto} " . strtoupper($asset) . " deposit is below the minimum. Top up at least \${$balanceRemaining} to the same address to release your funds.";
                }

                event(new \App\Events\PushNotificationEvent(
                    $user,
                    $pushTitle,
                    $pushBody,
                    [
                        'category'  => 'transaction',
                        'reference' => $tradeId,
                        'type'      => 'crypto_deposit_flagged',
                    ]
                ));
            },
        ];
    }

    /**
     * Handle trade.deleted: failed on-chain or rejected after review. Terminal, never credits wallet.
     */
    private function handleTradeDeleted(array $payload, array $logContext): array
    {
        $tradeId = (string) ($payload['id'] ?? '');
        $existingTx = TransactionLog::where('provider', self::PROVIDER)
            ->where(function ($query) use ($tradeId) {
                $query->where('vtpass_transaction_id', $tradeId)
                    ->orWhere('transaction_reference', $tradeId);
            })
            ->lockForUpdate()
            ->first();

        if ($existingTx) {
            if (in_array($existingTx->status, ['successful', 'completed'], true)) {
                CryptoToCash::error('Breet trade.deleted arrived for already settled transaction', $logContext);
                return ['status' => 'manual_review_required'];
            }

            if ($existingTx->status === 'failed') {
                return ['status' => 'duplicate_ignored'];
            }

            $existingTx->update([
                'status'            => 'failed',
                'provider_response' => $payload,
            ]);
        }

        CryptoToCash::log('Breet trade.deleted recorded (terminal failure, no credit)', array_merge($logContext, [
            'reason' => $payload['reason'] ?? null,
        ]));

        return ['status' => 'deleted_acknowledged'];
    }

    /**
     * Handle trade.address.created: fallback address creation or wrong-asset recovery address.
     */
    private function handleAddressCreated(array $payload, array $logContext): array
    {
        $address      = trim((string) ($payload['address'] ?? ''));
        $breetAssetId = (string) ($payload['asset'] ?? '');
        $label        = isset($payload['label']) ? trim((string) $payload['label']) : null;
        $walletId     = isset($payload['id']) ? (string) $payload['id'] : null;

        if ($address === '' || $breetAssetId === '') {
            return ['status' => 'ignored_invalid_payload'];
        }

        $userId = $this->breetService->parseUserIdFromLabel($label);
        if (!$userId || !User::whereKey($userId)->exists()) {
            CryptoToCash::log('Breet trade.address.created ignored: unmapped label', array_merge($logContext, [
                'label' => $label,
            ]));
            return ['status' => 'address_ignored_unmapped_label'];
        }

        // Prevent cross-user ownership conflict
        $conflict = CryptoToCashDepositAddress::where('provider', self::PROVIDER)
            ->where('address', $address)
            ->where('user_id', '!=', $userId)
            ->exists();

        if ($conflict) {
            CryptoToCash::error('Breet trade.address.created ownership conflict', $logContext);
            return ['status' => 'manual_review_required'];
        }

        $parsed = $this->breetService->parseBreetAsset($breetAssetId);

        CryptoToCashDepositAddress::firstOrCreate(
            [
                'provider' => self::PROVIDER,
                'user_id'  => $userId,
                'asset'    => $parsed['asset'],
                'network'  => $parsed['network'],
            ],
            [
                'provider_wallet_id' => $walletId,
                'provider_asset_id'  => $breetAssetId,
                'address'            => $address,
                'label'              => $label,
                'idempotency_key'    => Str::uuid()->toString(),
                'is_active'          => true,
                'raw_response'       => $payload,
            ]
        );

        return ['status' => 'address_synced'];
    }

    /**
     * Handle trade.settlement.failed: deposit already credited to Breet wallet; payout failed to start.
     * Marks any linked pending auto-settlement log as failed and parks for manual reconciliation.
     * Never double-credits user wallet.
     */
    private function handleSettlementFailed(array $payload, array $logContext): array
    {
        $tradeId = (string) ($payload['id'] ?? '');

        if ($tradeId !== '') {
            $txLog = TransactionLog::where('provider', self::PROVIDER)
                ->where('channel', 'breet_auto_settlement')
                ->where(function ($query) use ($tradeId) {
                    $query->where('vtpass_transaction_id', $tradeId)
                        ->orWhere('transaction_reference', $tradeId);
                })
                ->lockForUpdate()
                ->first();

            if ($txLog && in_array($txLog->status, ['pending', 'processing'], true)) {
                $txLog->update([
                    'status'            => 'failed',
                    'provider_response' => array_merge((array) $txLog->provider_response, [
                        'settlement_failed' => $payload,
                    ]),
                ]);
            }
        }

        CryptoToCash::error('Breet auto-settlement failed to start; manual reconciliation required', array_merge($logContext, [
            'amount'   => $payload['amount'] ?? null,
            'currency' => $payload['currency'] ?? null,
            'reason'   => $payload['reason'] ?? null,
        ]));

        return ['status' => 'manual_review_required'];
    }

    /**
     * Handle withdrawal.* webhooks, reconciling Breet auto-settlement payouts linked to a trade ID.
     */
    private function handleWithdrawalEvent(string $event, array $payload, array $logContext): array
    {
        $tradeId = isset($payload['trade']) && $payload['trade'] !== '' ? (string) $payload['trade'] : null;

        if ($tradeId !== null) {
            $txLog = TransactionLog::where('provider', self::PROVIDER)
                ->where('channel', 'breet_auto_settlement')
                ->where(function ($query) use ($tradeId) {
                    $query->where('vtpass_transaction_id', $tradeId)
                        ->orWhere('transaction_reference', $tradeId);
                })
                ->lockForUpdate()
                ->first();

            if ($txLog) {
                if ($event === 'withdrawal.completed') {
                    if ($txLog->status === 'successful') {
                        return ['status' => 'duplicate_ignored'];
                    }

                    $txLog->update([
                        'status'            => 'successful',
                        'provider_response' => array_merge((array) $txLog->provider_response, [
                            'withdrawal_completed' => $payload,
                        ]),
                    ]);

                    $user = $txLog->user;

                    return [
                        'status' => 'success',
                        'after'  => function () use ($user, $txLog, $payload, $tradeId) {
                            if ($user) {
                                $user->notify(new CryptoToCashNotification($txLog, 'success', $payload));
                                event(new \App\Events\PushNotificationEvent(
                                    $user,
                                    'Bank Payout Successful',
                                    'Your crypto payout of ₦' . number_format((float) $txLog->amount, 2) . ' has been sent to your bank.',
                                    ['category' => 'transaction', 'reference' => $tradeId, 'type' => 'crypto_offramp_bank']
                                ));
                            }
                        },
                    ];
                }

                if (in_array($event, ['withdrawal.reversed', 'withdrawal.rejected'], true)) {
                    if ($txLog->status !== 'successful') {
                        $txLog->update([
                            'status'            => 'failed',
                            'provider_response' => array_merge((array) $txLog->provider_response, [
                                'withdrawal_failure' => $payload,
                            ]),
                        ]);
                    }

                    CryptoToCash::error("Breet auto-settlement {$event}; manual reconciliation required", array_merge($logContext, [
                        'trade_id' => $tradeId,
                        'reason'   => $payload['reason'] ?? null,
                    ]));

                    return ['status' => 'manual_review_required'];
                }
            }
        }

        CryptoToCash::log("Breet {$event} acknowledged", array_merge($logContext, [
            'status'   => $payload['status'] ?? null,
            'amount'   => $payload['amount'] ?? null,
            'currency' => $payload['currency'] ?? null,
        ]));

        return ['status' => 'withdrawal_acknowledged'];
    }

    /**
     * Convert Breet trade.completed amounts into a 2-dp NGN decimal string without double conversion.
     */
    private function resolveGrossNgnAmount(array $payload): ?string
    {
        $currency = strtoupper(trim((string) ($payload['currency'] ?? 'USD')));

        // 1. Auto-settlement payload already provides settled NGN amount
        $amountSettled = $this->decimal($payload['amountSettled'] ?? null);
        if ($amountSettled !== null && bccomp($amountSettled, '0', self::SCALE) > 0) {
            if ($currency !== '' && !in_array($currency, ['NGN', 'USD'], true)) {
                return null;
            }
            return $amountSettled;
        }

        // 2. Breet wallet already settled in NGN — do NOT multiply by rate again
        if ($currency === 'NGN') {
            $amountCredited = $this->decimal($payload['amountCredited'] ?? null);
            if ($amountCredited !== null && bccomp($amountCredited, '0', self::SCALE) > 0) {
                return $amountCredited;
            }
        }

        // 3. Breet wallet settled in USD — convert net USD to NGN once using Breet's completion rate
        if ($currency === 'USD' || $currency === '') {
            $rate = $this->decimal($payload['rate'] ?? null, 8);
            if ($rate === null || bccomp($rate, '0', 8) <= 0) {
                return null;
            }

            $netUsd = $this->decimal($payload['amountCredited'] ?? null, 8);
            if ($netUsd === null || bccomp($netUsd, '0', 8) <= 0) {
                $amountInUsd = $this->decimal($payload['amountInUSD'] ?? null, 8);
                if ($amountInUsd === null || bccomp($amountInUsd, '0', 8) <= 0) {
                    return null;
                }
                $feeUsd     = $this->decimal($payload['feeAmountInUsd'] ?? 0, 8) ?? '0.00000000';
                $flagFeeUsd = $this->decimal($payload['flagFeeUSD'] ?? 0, 8) ?? '0.00000000';
                $netUsd     = bcsub(bcsub($amountInUsd, $feeUsd, 8), $flagFeeUsd, 8);
            }

            if (bccomp($netUsd, '0', 8) <= 0) {
                return null;
            }

            return bcmul($netUsd, $rate, self::SCALE);
        }

        // Unsupported currency (e.g. GHS) — park for manual review rather than crediting as NGN
        return null;
    }

    private function findBreetDepositAddress(string $address): ?CryptoToCashDepositAddress
    {
        $exact = CryptoToCashDepositAddress::where('provider', self::PROVIDER)
            ->where('address', $address)
            ->first();

        if ($exact) {
            return $exact;
        }

        // EVM hex addresses are case-insensitive (EIP-55 checksum vs lowercase)
        if (str_starts_with(strtolower($address), '0x')) {
            return CryptoToCashDepositAddress::where('provider', self::PROVIDER)
                ->whereRaw('LOWER(address) = ?', [strtolower($address)])
                ->first();
        }

        return null;
    }

    private function calculateCryptoToCashDeduction(string $grossAmountNgn): array
    {
        $percentageRate = (string) Settings::get('crypto_to_cash_percentage', '0.00');

        if (bccomp($percentageRate, '0', 4) <= 0 || bccomp($grossAmountNgn, '0', 4) <= 0) {
            return [
                'gross_amount'    => $grossAmountNgn,
                'fee_percentage'  => '0.00',
                'platform_charge' => '0.00',
                'net_user_amount' => $grossAmountNgn,
            ];
        }

        $percentageFactor = bcdiv($percentageRate, '100', 8);
        $platformCharge   = bcmul($grossAmountNgn, $percentageFactor, self::SCALE);
        $netUserAmount    = bcsub($grossAmountNgn, $platformCharge, self::SCALE);

        return [
            'gross_amount'    => $grossAmountNgn,
            'fee_percentage'  => $percentageRate,
            'platform_charge' => $platformCharge,
            'net_user_amount' => $netUserAmount,
        ];
    }

    private function formatDisplayAmount(mixed $v): string
    {
        $str = trim((string) $v);
        if ($str === '') {
            return '0';
        }
        if (!str_contains($str, '.')) {
            return $str;
        }
        $trimmed = rtrim(rtrim($str, '0'), '.');

        return $trimmed === '' ? '0' : $trimmed;
    }

    private function decimal(mixed $v, int $scale = self::SCALE): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_float($v) || is_int($v)) {
            $v = number_format((float) $v, $scale, '.', '');
        }
        if (!is_string($v)) {
            return null;
        }

        $v = trim($v);

        return preg_match('/^\d+(\.\d{1,18})?$/', $v) ? bcadd($v, '0', $scale) : null;
    }
}
