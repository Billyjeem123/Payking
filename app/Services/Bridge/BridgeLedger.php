<?php

namespace App\Services\Bridge;

use App\Exceptions\BridgeException;
use App\Models\Bridge\BridgeAccount;
use App\Models\Bridge\BridgeCustomer;
use App\Models\Bridge\BridgeDeposit;
use App\Models\Bridge\BridgePayout;
use App\Services\Ledger\LedgerService;

/**
 * Connects Bridge money movement to the internal ledger:
 *  - payouts hold the payout currency balance when accepted, then settle (debit) when Bridge
 *    processes the transfer or release it when the transfer fails/cancels before completion;
 *  - virtual-account pay-ins credit the balance in the deposit currency once Bridge processes them;
 *  - stablecoins sent straight to a customer's Bridge wallet credit the matching currency 1:1.
 */
class BridgeLedger
{
    public function __construct(private LedgerService $ledger)
    {
    }

    /** Called inside the payout enqueue transaction. Throws when the ledger balance is insufficient. */
    public function holdPayout(BridgeCustomer $customer, BridgePayout $payout): void
    {
        $this->ledger->hold($customer->user_id, $payout->currency, (string) $payout->total_debit, 'bridge_payout', $payout->id,
            sprintf('Payout of %s %s (held)', $payout->amount, strtoupper($payout->currency)));
        $payout->update(['ledger_state' => 'held']);
    }

    /** Idempotent: moves a held payout to debited or released according to its current status. */
    public function settlePayout(string $payoutId): void
    {
        $payout = BridgePayout::find($payoutId);
        if (!$payout || $payout->ledger_state !== 'held') {
            return;
        }
        $userId = (int) BridgeCustomer::whereKey($payout->bridge_customer_id)->value('user_id');
        $this->ledger->atomically($userId, function () use ($payoutId, $userId) {
            $payout = BridgePayout::whereKey($payoutId)->lockForUpdate()->firstOrFail();
            if ($payout->ledger_state !== 'held') {
                return;
            }
            $amount = (string) $payout->total_debit;
            if ($payout->status === 'processed') {
                $this->ledger->settle($userId, $payout->currency, $amount, 'bridge_payout', $payout->id,
                    sprintf('Payout of %s %s', $payout->amount, strtoupper($payout->currency)));
                $payout->update(['ledger_state' => 'debited']);
            } elseif (in_array($payout->status, ['failed', 'canceled', 'refunded'], true)) {
                $this->ledger->release($userId, $payout->currency, $amount, 'bridge_payout', $payout->id,
                    sprintf('Payout of %s %s released', $payout->amount, strtoupper($payout->currency)));
                $payout->update(['ledger_state' => 'released']);
            }
            // processing/review/return_pending keep the hold. A return after `processed` is left
            // for manual review: the funds come back to the funding source, not to the user.
        });
    }

    /** Credits a processed virtual-account pay-in exactly once. */
    public function creditDeposit(BridgeCustomer $customer, BridgeAccount $account, array $activity): void
    {
        if ($account->kind !== 'virtual_account' || ($activity['type'] ?? null) !== 'payment_processed') {
            return;
        }
        $providerId = (string) ($activity['id'] ?? '');
        $currency = strtolower((string) ($activity['currency'] ?? ''));
        if ($providerId === '' || $currency !== strtolower((string) $account->currency)) {
            throw new BridgeException('BRIDGE_DEPOSIT_MISMATCH', 'Deposit details could not be verified.', 502, true);
        }
        $this->credit($customer, $account, $activity, $providerId, $currency, null, 'virtual_account', 'payment_processed');
    }

    /** Stablecoins credited 1:1 to a ledger currency when sent straight to a customer's Bridge wallet. */
    public const WALLET_ASSETS = ['usdc' => 'usd', 'usdt' => 'usd', 'usdb' => 'usd', 'pyusd' => 'usd', 'eurc' => 'eur'];

    /**
     * Credits crypto sent directly to a customer's Bridge wallet (bridge_wallet.activity, type
     * direct_deposit) exactly once. Fiat pay-ins that settle into the wallet are credited from
     * virtual_account.activity instead, so only on-chain deposits (with a sender address) count here.
     */
    public function creditWalletDeposit(BridgeCustomer $customer, BridgeAccount $wallet, array $activity): void
    {
        if ($wallet->kind !== 'wallet' || ($activity['type'] ?? null) !== 'direct_deposit' || empty($activity['source']['from_address'])) {
            return;
        }
        $providerId = (string) ($activity['id'] ?? '');
        $asset = strtolower((string) ($activity['currency'] ?? $activity['source']['currency'] ?? ''));
        if ($providerId === '' || ($activity['bridge_wallet_id'] ?? null) !== $wallet->provider_id) {
            throw new BridgeException('BRIDGE_DEPOSIT_MISMATCH', 'Deposit details could not be verified.', 502, true);
        }
        $currency = self::WALLET_ASSETS[$asset] ?? null;
        if (!$currency) {
            throw new BridgeException('BRIDGE_DEPOSIT_ASSET_UNSUPPORTED', 'Deposited asset cannot be credited automatically.', 422, true);
        }
        $chain = (string) ($activity['source']['payment_rail'] ?? $wallet->chain);
        $this->credit($customer, $wallet, $activity, $providerId, $currency, $asset, 'wallet', 'direct_deposit',
            sprintf(' (%s on %s)', strtoupper($asset), ucfirst($chain)));
    }

    private function credit(BridgeCustomer $customer, BridgeAccount $account, array $activity, string $providerId, string $currency,
        ?string $asset, string $source, string $state, string $suffix = ''): void
    {
        $gross = $this->number($activity['amount'] ?? null);
        $fee = bcadd($this->number($activity['developer_fee_amount'] ?? '0'), $this->number($activity['exchange_fee_amount'] ?? '0'), 2);
        $net = bcsub($gross, $fee, 2);

        $this->ledger->atomically($customer->user_id, function () use ($customer, $account, $activity, $providerId, $currency, $asset, $source, $state, $suffix, $gross, $fee, $net) {
            $deposit = BridgeDeposit::firstOrCreate(['bridge_customer_id' => $customer->id, 'provider_id' => $providerId], [
                'virtual_account_id' => $account->id, 'source' => $source, 'currency' => $currency, 'asset' => $asset, 'gross_amount' => $gross,
                'fee_amount' => $fee, 'net_amount' => $net, 'state' => $state, 'data' => $activity,
            ]);
            $deposit = BridgeDeposit::whereKey($deposit->id)->lockForUpdate()->firstOrFail();
            if ($deposit->credited_at || bccomp((string) $deposit->net_amount, '0', 2) <= 0) {
                return;
            }
            $entry = $this->ledger->credit($customer->user_id, $deposit->currency, (string) $deposit->net_amount, 'bridge_deposit', (string) $deposit->id,
                sprintf('Deposit of %s %s', $deposit->net_amount, strtoupper($deposit->currency)).$suffix);
            if ($source === 'wallet') {
                // Show the on-chain details on the history row (tx_hash is unique there, so never reuse one).
                $hash = $activity['destination']['tx_hash'] ?? $activity['source']['tx_hash'] ?? null;
                \App\Models\TransactionLog::where('transaction_reference', 'LEDGER|'.$entry->id)->update(array_filter([
                    'tx_hash' => $hash && !\App\Models\TransactionLog::where('tx_hash', $hash)->exists() ? $hash : null,
                    'network' => $activity['source']['payment_rail'] ?? $account->chain,
                ]));
            }
            $deposit->update(['credited_at' => now()]);
        });
    }

    private function number(mixed $value): string
    {
        $value = (string) $value;
        if (!preg_match('/^\d+(\.\d+)?$/D', $value)) {
            throw new BridgeException('BRIDGE_DEPOSIT_MISMATCH', 'Deposit amount could not be verified.', 502, true);
        }
        return bcadd($value, '0', 2);
    }
}
