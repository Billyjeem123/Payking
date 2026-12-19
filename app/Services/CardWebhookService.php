<?php

namespace App\Services;

use App\Helpers\NairaCardLogger;
use App\Helpers\Utility;
use App\Models\CardTransaction;
use App\Models\NairaCard;
use App\Models\Settings;
use App\Models\TransactionLog;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;

class CardWebhookService
{
    /**
     * Pending authorization holds older than this window (minutes) are ignored for available balance.
     */
    private const HOLD_TTL_MINUTES = 30;

    public function handleAuthorization(array $payload): array
    {
        $cardId = $payload['card_Id'] ?? null;
        $authorizationId = $payload['authorization.request'] ?? null;
        $merchantAmount = (float) ($payload['merchantAmount'] ?? 0);

        if (!$cardId || !$authorizationId || $merchantAmount <= 0) {
            return ['APPROVE' => 'NO', 'reason' => 'Invalid request data'];
        }

        $nairaCard = NairaCard::where('card_id', $cardId)->first();
        if (!$nairaCard) {
            return ['APPROVE' => 'NO', 'reason' => 'Card not found'];
        }

        if (strtolower((string) $nairaCard->status) !== 'active') {
            return ['APPROVE' => 'NO', 'reason' => 'Card is not active'];
        }

        return DB::transaction(function () use ($nairaCard, $cardId, $authorizationId, $merchantAmount, $payload) {
            $wallet = Wallet::where('user_id', $nairaCard->user_id)->lockForUpdate()->first();
            if (!$wallet) {
                return ['APPROVE' => 'NO', 'reason' => 'Wallet not found'];
            }

            // Idempotency: if this authorization_id was already approved, do not duplicate the hold
            $existingAuth = CardTransaction::where('authorization_id', $authorizationId)
                ->lockForUpdate()
                ->first();

            if ($existingAuth) {
                return ['APPROVE' => 'YES'];
            }

            $activeHolds = $this->getActiveAuthorizationHolds($nairaCard->user_id);
            $platformFee = $this->calculatePlatformSpendFee($merchantAmount);
            $requiredHold = round($merchantAmount + $platformFee, 2);
            $availableBalance = (float) $wallet->amount - $activeHolds;

            if ($availableBalance < $requiredHold) {
                NairaCardLogger::warning('Naira Card Authorization Declined: Insufficient Balance', [
                    'user_id'           => $nairaCard->user_id,
                    'card_id'           => $cardId,
                    'authorization_id'  => $authorizationId,
                    'merchant_amount'   => $merchantAmount,
                    'platform_fee'      => $platformFee,
                    'available_balance' => $availableBalance,
                ]);
                return ['APPROVE' => 'NO', 'reason' => 'Insufficient balance'];
            }

            CardTransaction::create([
                'user_id'          => $nairaCard->user_id,
                'card_id'          => $cardId,
                'authorization_id' => $authorizationId,
                'amount'           => $merchantAmount,
                'fee'              => $platformFee,
                'total_amount'     => $requiredHold,
                'currency'         => $payload['currency'] ?? 'NGN',
                'merchant_name'    => $payload['merchant']['name'] ?? null,
                'merchant_id'      => $payload['merchant']['merchantId'] ?? null,
                'channel'          => $payload['channel'] ?? null,
                'type'             => $payload['type'] ?? 'purchase',
                'status'           => 'pending',
                'payload'          => $payload,
            ]);

            return ['APPROVE' => 'YES'];
        });
    }

    public function handleTransactionCreated(array $payload): array
    {
        $transactionId = $payload['transaction.created'] ?? null;
        $cardId = $payload['card_Id'] ?? null;
        $merchantAmount = (float) ($payload['merchantAmount'] ?? 0);
        $providerFee = (float) ($payload['fee'] ?? 0);
        $platformFee = $this->calculatePlatformSpendFee($merchantAmount);
        $fee = round($providerFee + $platformFee, 2);
        $totalAmount = round($merchantAmount + $fee, 2);

        if (!$transactionId || !$cardId || $totalAmount <= 0) {
            return ['success' => false, 'message' => 'Invalid data'];
        }

        $nairaCard = NairaCard::where('card_id', $cardId)->first();
        if (!$nairaCard) {
            return ['success' => false, 'message' => 'Card not found'];
        }

        return DB::transaction(function () use ($nairaCard, $transactionId, $totalAmount, $merchantAmount, $fee, $payload, $cardId) {
            $wallet = Wallet::where('user_id', $nairaCard->user_id)->lockForUpdate()->first();
            if (!$wallet) {
                return ['success' => false, 'message' => 'Wallet not found'];
            }

            // Strict idempotency check BEFORE debiting wallet
            $alreadySettled = CardTransaction::where('transaction_id', $transactionId)
                ->lockForUpdate()
                ->first();

            if ($alreadySettled && in_array($alreadySettled->status, ['completed', 'refunded'], true)) {
                return ['success' => true, 'message' => 'Transaction already processed'];
            }

            // Release matching pending authorization hold if present (by RRN/STAN or amount+card)
            $pendingAuth = CardTransaction::where('user_id', $nairaCard->user_id)
                ->where('card_id', $cardId)
                ->where('status', 'pending')
                ->whereNull('transaction_id')
                ->where('amount', $merchantAmount)
                ->latest()
                ->lockForUpdate()
                ->first();

            $before = (float) $wallet->amount;
            $wallet->decrement('amount', $totalAmount);
            $wallet->refresh();
            $after = (float) $wallet->amount;

            $recordData = [
                'user_id'       => $nairaCard->user_id,
                'card_id'       => $cardId,
                'transaction_id'=> $transactionId,
                'amount'        => $merchantAmount,
                'fee'           => $fee,
                'total_amount'  => $totalAmount,
                'currency'      => $payload['currency'] ?? 'NGN',
                'merchant_name' => $payload['merchant']['name'] ?? null,
                'merchant_id'   => $payload['merchant']['merchantId'] ?? null,
                'channel'       => $payload['channel'] ?? null,
                'type'          => $payload['type'] ?? 'purchase',
                'status'        => 'completed',
                'amount_before' => $before,
                'amount_after'  => $after,
                'payload'       => $payload,
            ];

            if ($pendingAuth) {
                $pendingAuth->update($recordData);
            } else {
                CardTransaction::create($recordData);
            }

            $merchantLabel = $payload['merchant']['name'] ?? 'Card Merchant';
            TransactionLog::create([
                'user_id'               => $nairaCard->user_id,
                'wallet_id'             => $wallet->id,
                'transaction_reference' => 'NCARD-' . $transactionId,
                'service_type'          => 'naira_card_spend',
                'category'              => 'naira_card_spend',
                'image'                 => Utility::getCardBrandLogo($nairaCard->brand),
                'amount'                => $totalAmount,
                'charges'               => $fee,
                'amount_before'         => $before,
                'amount_after'          => $after,
                'status'                => 'successful',
                'provider'              => 'Strowallet',
                'channel'               => strtoupper((string) ($payload['channel'] ?? 'CARD')),
                'type'                  => 'debit',
                'currency'              => $payload['currency'] ?? 'NGN',
                'description'           => "Naira Card Spend - {$merchantLabel}",
                'payload'               => $payload,
            ]);

            return ['success' => true];
        });
    }

    public function handleTransactionRefund(array $payload): array
    {
        $refundTransactionId = $payload['transaction.refund'] ?? null;
        $cardId = $payload['card_Id'] ?? null;
        $merchantAmount = (float) ($payload['merchantAmount'] ?? 0);
        $fee = (float) ($payload['fee'] ?? 0);
        $totalAmount = round($merchantAmount + $fee, 2);

        if (!$refundTransactionId || !$cardId || $totalAmount <= 0) {
            return ['success' => false, 'message' => 'Invalid data'];
        }

        $nairaCard = NairaCard::where('card_id', $cardId)->first();
        if (!$nairaCard) {
            return ['success' => false, 'message' => 'Card not found'];
        }

        return DB::transaction(function () use ($nairaCard, $refundTransactionId, $totalAmount, $merchantAmount, $fee, $payload, $cardId) {
            $wallet = Wallet::where('user_id', $nairaCard->user_id)->lockForUpdate()->first();
            if (!$wallet) {
                return ['success' => false, 'message' => 'Wallet not found'];
            }

            // Distinct refund key avoids colliding with UNIQUE(transaction_id) on the original settled row
            $refundKey = 'REFUND-' . $refundTransactionId;
            $existingRefund = CardTransaction::where('transaction_id', $refundKey)
                ->lockForUpdate()
                ->first();

            if ($existingRefund) {
                return ['success' => true, 'message' => 'Refund already processed'];
            }

            // Verify an original settled transaction exists for this card before crediting funds
            $originalTx = CardTransaction::where('transaction_id', $refundTransactionId)
                ->where('card_id', $cardId)
                ->where('user_id', $nairaCard->user_id)
                ->where('status', 'completed')
                ->lockForUpdate()
                ->first();

            if (!$originalTx) {
                return ['success' => false, 'message' => 'Original settled transaction not found'];
            }

            // Cap refund to the original debited total_amount to prevent over-crediting
            $creditAmount = min($totalAmount, (float) $originalTx->total_amount);

            $before = (float) $wallet->amount;
            $wallet->increment('amount', $creditAmount);
            $wallet->refresh();
            $after = (float) $wallet->amount;

            $originalTx->update(['status' => 'refunded']);

            CardTransaction::create([
                'user_id'        => $nairaCard->user_id,
                'card_id'        => $cardId,
                'transaction_id' => $refundKey,
                'amount'         => $merchantAmount,
                'fee'            => $fee,
                'total_amount'   => $creditAmount,
                'currency'       => $payload['currency'] ?? 'NGN',
                'merchant_name'  => $payload['merchant']['name'] ?? $originalTx->merchant_name,
                'merchant_id'    => $payload['merchant']['merchantId'] ?? $originalTx->merchant_id,
                'channel'        => $payload['channel'] ?? $originalTx->channel,
                'type'           => 'refund',
                'status'         => 'completed',
                'amount_before'  => $before,
                'amount_after'   => $after,
                'payload'        => $payload,
            ]);

            $merchantLabel = $payload['merchant']['name'] ?? $originalTx->merchant_name ?? 'Card Merchant';
            TransactionLog::create([
                'user_id'               => $nairaCard->user_id,
                'wallet_id'             => $wallet->id,
                'transaction_reference' => 'NCARD-' . $refundKey,
                'service_type'          => 'naira_card_refund',
                'category'              => 'naira_card_refund',
                'image'                 => Utility::getCardBrandLogo($nairaCard->brand),
                'amount'                => $creditAmount,
                'charges'               => 0,
                'amount_before'         => $before,
                'amount_after'          => $after,
                'status'                => 'successful',
                'provider'              => 'Strowallet',
                'channel'               => strtoupper((string) ($payload['channel'] ?? 'CARD')),
                'type'                  => 'credit',
                'currency'              => $payload['currency'] ?? 'NGN',
                'description'           => "Naira Card Refund - {$merchantLabel}",
                'payload'               => $payload,
            ]);

            return ['success' => true];
        });
    }

    /**
     * Handle Strowallet card.balance inquiry webhook.
     * Must return {"balance": <float>}.
     */
    public function handleBalanceInquiry(array $payload): array
    {
        $cardId = $payload['card_Id'] ?? null;
        if (!$cardId) {
            return ['balance' => 0.0];
        }

        $nairaCard = NairaCard::where('card_id', $cardId)->first();
        if (!$nairaCard) {
            return ['balance' => 0.0];
        }

        $wallet = Wallet::where('user_id', $nairaCard->user_id)->first();
        if (!$wallet) {
            return ['balance' => 0.0];
        }

        $activeHolds = $this->getActiveAuthorizationHolds($nairaCard->user_id);
        $available = max(0.0, (float) $wallet->amount - $activeHolds);

        return ['balance' => round($available, 2)];
    }

    private function getActiveAuthorizationHolds(int $userId): float
    {
        return (float) CardTransaction::where('user_id', $userId)
            ->where('status', 'pending')
            ->whereNull('transaction_id')
            ->where('created_at', '>=', now()->subMinutes(self::HOLD_TTL_MINUTES))
            ->sum('total_amount');
    }

    /**
     * Calculate optional admin-configured platform markup fee on Naira card spend transactions.
     */
    public function calculatePlatformSpendFee(float $merchantAmount): float
    {
        $feeValue = (float) Settings::get('naira_card_platform_fee', 0);
        if ($feeValue <= 0 || $merchantAmount <= 0) {
            return 0.0;
        }

        $feeType = strtolower((string) Settings::get('naira_card_platform_fee_type', 'flat'));

        if ($feeType === 'percentage') {
            return round(($merchantAmount * $feeValue) / 100, 2);
        }

        return round($feeValue, 2);
    }
}
