<?php

namespace App\Services\Bridge;

use App\Exceptions\BridgeException;
use App\Models\Bridge\BridgeCustomer;
use App\Models\Bridge\BridgeOperation;
use App\Models\Bridge\BridgePayout;
use App\Models\Bridge\BridgeQuote;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BridgeOperations
{
    public static function canonical(array $value): string
    {
        $sort = function (array $items) use (&$sort): array {
            if (!array_is_list($items)) {
                ksort($items);
            }
            foreach ($items as &$item) {
                if (is_array($item)) {
                    $item = $sort($item);
                }
            }
            return $items;
        };

        return json_encode($sort($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    public function enqueue(BridgeCustomer $customer, string $type, string $key, array $payload): BridgeOperation
    {
        return DB::transaction(function () use ($customer, $type, $key, $payload) {
            // Serializes idempotency, daily-limit checks and resource provisioning per customer.
            BridgeCustomer::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $hash = hash('sha256', self::canonical($payload));
            $existing = BridgeOperation::where('bridge_customer_id', $customer->id)->where('type', $type)->where('client_key', $key)->first();
            if ($existing) {
                if (!hash_equals($existing->payload_hash, $hash)) {
                    throw new BridgeException('IDEMPOTENCY_CONFLICT', 'This key was already used with different input.', 409);
                }
                return $existing;
            }
            // Do not duplicate an unresolved resource creation by supplying a fresh key.
            // Beneficiaries are independent resources, so only block a matching payload;
            // a different beneficiary may be created while another is still resolving.
            if (in_array($type, ['onboarding', 'wallet', 'virtual_account', 'beneficiary'], true)) {
                $pending = BridgeOperation::where('bridge_customer_id', $customer->id)->where('type', $type)
                    ->whereIn('status', ['pending', 'processing', 'review'])
                    ->when($type === 'beneficiary', fn ($query) => $query->where('payload_hash', $hash))
                    ->oldest()->first();
                if ($pending) {
                    throw new BridgeException('BRIDGE_OPERATION_PENDING', 'Wait for the existing account operation to resolve.', 409, data: [
                        'operation_id' => $pending->id,
                        'status' => $pending->status,
                        'status_url' => url('/api/bridge/operations/'.$pending->id),
                    ]);
                }
            }
            $operation = BridgeOperation::create([
                'id' => (string) Str::uuid(), 'bridge_customer_id' => $customer->id,
                'type' => $type, 'client_key' => $key, 'payload_hash' => $hash,
                'provider_key' => (string) Str::uuid(), 'payload' => $payload, 'status' => 'pending',
            ]);
            if ($type === 'payout') {
                $quote = BridgeQuote::where('bridge_customer_id', $customer->id)->whereKey($payload['quote_id'])->lockForUpdate()->firstOrFail();
                if ($quote->consumed_at || $quote->expires_at->isPast()) {
                    throw new BridgeException('BRIDGE_QUOTE_EXPIRED', 'The preview has expired or was already used.');
                }
                app(BridgeWalletLock::class)->transaction($customer->id, $quote->wallet_id, function ($wallet) use ($customer, $quote, $operation) {
                    if (BridgePayout::where('wallet_id', $wallet->id)->where('reserved', true)->exists()) {
                        throw new BridgeException('BRIDGE_WALLET_BUSY', 'This wallet already has an unresolved payout.', 409);
                    }
                    // The daily limit is measured in the USD source amount sent by Bridge, whatever the
                    // payout currency. Never mix with NGN or payout-currency totals.
                    $sourceTotal = (string) ($quote->source_total ?? $quote->total_debit);
                    $used = BridgePayout::where('bridge_customer_id', $customer->id)->where('created_at', '>=', now()->startOfDay())
                        ->whereNotIn('status', ['failed', 'canceled'])->sum(DB::raw('COALESCE(source_total, total_debit)'));
                    if (bccomp(bcadd((string) $used, $sourceTotal, 2), (string) config('bridge.daily_limit'), 2) > 0) {
                        throw new BridgeException('BRIDGE_DAILY_LIMIT', 'Bridge daily payout limit exceeded.');
                    }
                    $payout = BridgePayout::create([
                        'id' => $operation->id, 'bridge_customer_id' => $customer->id,
                        'wallet_id' => $wallet->id, 'quote_id' => $quote->id, 'operation_id' => $operation->id,
                        'amount' => $quote->amount, 'currency' => $quote->currency, 'payment_rail' => $quote->payment_rail,
                        'fee' => $quote->fee, 'total_debit' => $quote->total_debit, 'source_total' => $sourceTotal,
                        'status' => 'queued', 'reserved' => true,
                    ]);
                    // Reserve the payout-currency ledger balance; throws (and rolls back) when insufficient.
                    app(BridgeLedger::class)->holdPayout($customer, $payout);
                    $quote->update(['consumed_at' => now()]);
                });
            }

            return $operation;
        }, 3);
    }

    public function process(string $id): void
    {
        $operation = DB::transaction(function () use ($id) {
            $candidate = BridgeOperation::findOrFail($id);
            BridgeCustomer::whereKey($candidate->bridge_customer_id)->lockForUpdate()->firstOrFail();
            $candidate = BridgeOperation::whereKey($id)->lockForUpdate()->firstOrFail();
            if (!in_array($candidate->status, ['pending', 'processing'], true)
                || ($candidate->lease_until && $candidate->lease_until->isFuture())
                || ($candidate->next_attempt_at && $candidate->next_attempt_at->isFuture())) {
                return null;
            }
            if (BridgeOperation::where('bridge_customer_id', $candidate->bridge_customer_id)->where('id', '!=', $id)
                ->where('status', 'processing')->where('lease_until', '>', now())->exists()) {
                return null;
            }
            if ($candidate->first_attempt_at && $candidate->first_attempt_at->lt(now()->subHours(23))) {
                $candidate->update(['status' => 'review', 'error_code' => 'BRIDGE_RETRY_WINDOW_EXPIRED']);
                BridgePayout::where('operation_id', $id)->update(['status' => 'review']);
                return null;
            }
            $candidate->update(['status' => 'processing', 'attempts' => $candidate->attempts + 1,
                'lease_until' => now()->addMinutes(3), 'first_attempt_at' => $candidate->first_attempt_at ?? now()]);
            return $candidate;
        });
        if (!$operation) {
            return;
        }
        try {
            // No database transaction/row lock is held across provider HTTP requests.
            $result = app(BridgeService::class)->execute($operation);
            $operation->update(['status' => 'succeeded', 'result' => $result, 'error_code' => null, 'error_detail' => null, 'lease_until' => null, 'next_attempt_at' => null]);
        } catch (BridgeException $exception) {
            if ($operation->fresh()->status === 'succeeded') {
                return;
            }
            // Once a submission may have reached Bridge, never infer a safe refund from a later error.
            $retry = $exception->retryable || $operation->attempts > 1;
            $operation->update(['status' => $retry ? 'pending' : 'failed', 'error_code' => $exception->errorCode, 'error_detail' => $exception->diagnostics ?? ['message' => $exception->getMessage()],
                'lease_until' => null, 'next_attempt_at' => $retry ? now()->addSeconds(min(900, 30 * (2 ** min($operation->attempts, 5)))) : null]);
            if (!$retry) {
                BridgePayout::where('operation_id', $id)->whereNull('provider_id')->update(['status' => 'failed', 'reserved' => false]);
                try {
                    app(BridgeLedger::class)->settlePayout($id);
                } catch (\Throwable) {
                    // The hold stays in place (ledger_state = held) and is finalised by bridge:process.
                }
            }
        } catch (\Throwable $exception) {
            if ($operation->fresh()->status === 'succeeded') {
                return;
            }
            $operation->update(['status' => 'pending', 'error_code' => 'BRIDGE_PROCESSING_ERROR', 'lease_until' => null, 'next_attempt_at' => now()->addMinute()]);
            // Intentionally do not log exception context: it can contain decrypted bank/KYC data.
        }
    }
}
