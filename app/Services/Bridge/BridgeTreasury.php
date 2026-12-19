<?php

namespace App\Services\Bridge;

use App\Exceptions\BridgeException;
use App\Models\Bridge\BridgePayout;
use App\Models\Settings;

/**
 * The platform treasury: a Bridge prefunded wallet that pays out on behalf of every customer
 * (payout_funding = treasury_wallet). It belongs to no app user, so its webhooks are recorded here
 * and its last reported balance guards payouts before they are accepted.
 */
class BridgeTreasury
{
    private const KEY = 'bridge_treasury_balance';

    public function isTreasuryWallet(?string $walletId): bool
    {
        $treasury = (string) config('bridge.treasury_wallet_id');
        return $treasury !== '' && $walletId === $treasury;
    }

    /** The asset payouts are sent in from the treasury. */
    public function asset(): string
    {
        return strtolower((string) (config('bridge.treasury_wallet_asset') ?: config('bridge.asset')));
    }

    /**
     * Stores the balance reported by a treasury webhook (bridge_wallet.activity carries
     * available_balance; bridge_wallet carries balances[]). Older events never overwrite newer ones.
     */
    public function record(array $object, ?string $occurredAt): void
    {
        $asset = $this->asset();
        $balance = null;
        if (isset($object['available_balance']) && strtolower((string) ($object['currency'] ?? '')) === $asset) {
            $balance = (string) $object['available_balance'];
        } elseif (isset($object['balances']) && is_array($object['balances'])) {
            foreach ($object['balances'] as $row) {
                if (strtolower((string) ($row['currency'] ?? '')) === $asset && isset($row['balance'])) {
                    $balance = (string) $row['balance'];
                }
            }
        }
        if ($balance === null || !preg_match('/^\d+(\.\d+)?$/D', $balance)) {
            return;
        }
        $occurredAt = $occurredAt ?: now()->toIso8601String();
        $current = $this->snapshot();
        if ($current && strtotime($current['as_of']) > strtotime($occurredAt)) {
            return;
        }
        Settings::set(self::KEY, json_encode(['wallet_id' => config('bridge.treasury_wallet_id'), 'currency' => $asset,
            'balance' => bcadd($balance, '0', 2), 'as_of' => $occurredAt]));
    }

    /** The last reported balance of the currently configured treasury wallet and asset, if any. */
    public function snapshot(): ?array
    {
        $data = json_decode((string) Settings::get(self::KEY, ''), true);
        if (!is_array($data) || !$this->isTreasuryWallet($data['wallet_id'] ?? null) || ($data['currency'] ?? null) !== $this->asset()) {
            return null;
        }
        return $data;
    }

    /**
     * Rejects a treasury-funded payout the pool cannot cover: last reported balance minus accepted
     * payouts not yet sent to Bridge. Best effort (no balance reported yet = allowed); Bridge still
     * rejects an underfunded transfer.
     */
    public function ensureCovers(string $amount, ?string $exceptPayoutId = null): void
    {
        $snapshot = $this->snapshot();
        if (!$snapshot) {
            return;
        }
        $pending = (string) BridgePayout::whereNull('provider_id')->where('reserved', true)
            ->whereNotIn('status', ['failed', 'canceled', 'refunded'])
            ->when($exceptPayoutId, fn ($query) => $query->whereKeyNot($exceptPayoutId))
            ->sum('source_total');
        $available = bcsub((string) $snapshot['balance'], bcadd($pending, '0', 2), 2);
        if (bccomp($available, $amount, 2) < 0) {
            throw new BridgeException('BRIDGE_TREASURY_INSUFFICIENT', 'Payouts are temporarily unavailable. Please try again later.', 503);
        }
    }
}
