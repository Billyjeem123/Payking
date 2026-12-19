<?php

namespace App\Services\Ledger;

use App\Exceptions\BridgeException;
use App\Models\Ledger\FxConversion;
use App\Models\Ledger\FxQuote;
use App\Models\Ledger\FxRate;
use App\Models\Ledger\FxRateChange;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Conversions between ledger currencies at admin-set rates only. Every directed pair is
 * configured separately; a pair without an active, unexpired rate is simply not offered.
 */
class FxService
{
    public function __construct(private LedgerService $ledger)
    {
    }

    /** All directed pairs between ledger currencies, e.g. ['ngn', 'usd']. */
    public static function pairs(): array
    {
        $pairs = [];
        foreach (LedgerService::CURRENCIES as $from) {
            foreach (LedgerService::CURRENCIES as $to) {
                if ($from !== $to) {
                    $pairs[] = [$from, $to];
                }
            }
        }
        return $pairs;
    }

    public function available(): Collection
    {
        return FxRate::where('active', true)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderBy('from_currency')->orderBy('to_currency')->get();
    }

    public function rate(string $from, string $to): FxRate
    {
        $rate = FxRate::where('from_currency', $from)->where('to_currency', $to)->first();
        if (!$rate || !$rate->active || ($rate->expires_at && $rate->expires_at->isPast()) || bccomp((string) $rate->rate, '0', 10) <= 0) {
            throw new BridgeException('FX_RATE_UNAVAILABLE', 'Conversion between these currencies is currently unavailable.');
        }
        return $rate;
    }

    public function quote(int $userId, string $from, string $to, string $amount): FxQuote
    {
        $from = $this->ledger->currency($from);
        $to = $this->ledger->currency($to);
        if ($from === $to) {
            throw new BridgeException('FX_SAME_CURRENCY', 'Choose two different currencies.');
        }
        $amount = $this->ledger->amount($amount);
        $rate = $this->rate($from, $to);
        if (bccomp($amount, (string) $rate->min_amount, 2) < 0 || ($rate->max_amount !== null && bccomp($amount, (string) $rate->max_amount, 2) > 0)) {
            throw new BridgeException('FX_AMOUNT_LIMIT', 'The amount is outside the allowed limits for this conversion.', data: [
                'min_amount' => $rate->min_amount, 'max_amount' => $rate->max_amount,
            ]);
        }
        // Rounded down to the cent, in favour of the platform.
        $toAmount = bcmul($amount, (string) $rate->rate, 2);
        if (bccomp($toAmount, '0.01', 2) < 0) {
            throw new BridgeException('FX_AMOUNT_TOO_SMALL', 'The converted amount is too small.');
        }
        if (bccomp($this->ledger->available($userId, $from), $amount, 2) < 0) {
            throw new BridgeException('LEDGER_INSUFFICIENT_FUNDS', 'Insufficient balance.');
        }
        $version = FxRateChange::where('fx_rate_id', $rate->id)->latest('id')->first();
        if (!$version) {
            throw new BridgeException('FX_RATE_UNAVAILABLE', 'Conversion between these currencies is currently unavailable.');
        }

        return FxQuote::create([
            'id' => (string) Str::uuid(), 'user_id' => $userId, 'fx_rate_change_id' => $version->id,
            'from_currency' => $from, 'to_currency' => $to, 'from_amount' => $amount, 'to_amount' => $toAmount,
            'rate' => $rate->rate, 'expires_at' => now()->addSeconds((int) config('bridge.fx_quote_ttl_seconds', 60)),
        ]);
    }

    /** @return array{0: FxConversion, 1: bool} the conversion and whether it was created by this call. */
    public function convert(int $userId, string $quoteId, string $idempotencyKey): array
    {
        $replay = function () use ($userId, $quoteId, $idempotencyKey) {
            $existing = FxConversion::where('user_id', $userId)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing && $existing->quote_id !== $quoteId) {
                throw new BridgeException('IDEMPOTENCY_CONFLICT', 'This key was already used with different input.', 409);
            }
            return $existing;
        };
        if ($existing = $replay()) {
            return [$existing, false];
        }

        return $this->ledger->atomically($userId, function () use ($userId, $quoteId, $idempotencyKey, $replay) {
            if ($existing = $replay()) {
                return [$existing, false];
            }
            $quote = FxQuote::where('user_id', $userId)->whereKey($quoteId)->lockForUpdate()->firstOrFail();
            if ($quote->consumed_at) {
                throw new BridgeException('FX_QUOTE_USED', 'This quote has already been used.', 409);
            }
            if ($quote->expires_at->isPast()) {
                throw new BridgeException('FX_QUOTE_EXPIRED', 'This quote has expired. Request a new one.');
            }
            // The quoted rate is honoured for its lifetime unless the admin disables the pair.
            $this->rate($quote->from_currency, $quote->to_currency);

            $id = (string) Str::uuid();
            $from = (string) $quote->from_amount;
            $to = (string) $quote->to_amount;
            $label = sprintf('Converted %s %s to %s %s', $from, strtoupper($quote->from_currency), $to, strtoupper($quote->to_currency));
            $this->ledger->debit($userId, $quote->from_currency, $from, 'fx_conversion', $id, $label);
            $this->ledger->credit($userId, $quote->to_currency, $to, 'fx_conversion', $id, $label);
            $conversion = FxConversion::create([
                'id' => $id, 'user_id' => $userId, 'quote_id' => $quote->id, 'idempotency_key' => $idempotencyKey,
                'from_currency' => $quote->from_currency, 'to_currency' => $quote->to_currency,
                'from_amount' => $from, 'to_amount' => $to, 'rate' => $quote->rate, 'status' => 'completed',
            ]);
            $quote->update(['consumed_at' => now()]);

            return [$conversion, true];
        });
    }

    /**
     * Admin rate update. Returns the change record. A move larger than fx_max_change_percent
     * requires $confirmLargeChange, guarding against fat-finger errors.
     */
    public function setRate(string $from, string $to, array $values, ?int $adminId, bool $confirmLargeChange): FxRateChange
    {
        $from = $this->ledger->currency($from);
        $to = $this->ledger->currency($to);
        if ($from === $to) {
            throw new BridgeException('FX_SAME_CURRENCY', 'Choose two different currencies.');
        }
        $newRate = bcadd((string) $values['rate'], '0', 10);
        $rate = FxRate::firstOrNew(['from_currency' => $from, 'to_currency' => $to]);
        $oldRate = $rate->exists ? (string) $rate->rate : null;
        if (!$confirmLargeChange && ($change = $this->largeChange($oldRate, $newRate)) !== null) {
            throw new BridgeException('FX_LARGE_CHANGE', sprintf('The %s→%s rate changes by %s%%. Confirm the large change to save it.', strtoupper($from), strtoupper($to), $change));
        }
        $rate->fill([
            'rate' => $newRate, 'active' => (bool) $values['active'],
            'min_amount' => bcadd((string) ($values['min_amount'] ?? '0'), '0', 2),
            'max_amount' => isset($values['max_amount']) && $values['max_amount'] !== '' ? bcadd((string) $values['max_amount'], '0', 2) : null,
            'expires_at' => $values['expires_at'] ?? null, 'updated_by' => $adminId,
        ])->save();

        return FxRateChange::create([
            'fx_rate_id' => $rate->id, 'from_currency' => $from, 'to_currency' => $to,
            'old_rate' => $oldRate, 'new_rate' => $newRate, 'active' => $rate->active,
            'min_amount' => $rate->min_amount, 'max_amount' => $rate->max_amount,
            'expires_at' => $rate->expires_at, 'changed_by' => $adminId,
        ]);
    }

    /**
     * Saves several directions at once, all or nothing. Rows identical to the stored rate are skipped
     * so the history only records real changes. Large moves must be confirmed per pair: if any is
     * unconfirmed, nothing is saved and FX_LARGE_CHANGE lists them in `data.pairs`.
     *
     * @param array<string, array{rate: string, active: bool, min_amount: string, max_amount: ?string, expires_at: ?string, confirm_large_change?: bool}> $rows keyed "from_to"
     * @return string[] the pair keys that were saved
     */
    public function setRates(array $rows, ?int $adminId): array
    {
        $pending = [];
        $unconfirmed = [];
        foreach ($rows as $key => $values) {
            [$from, $to] = explode('_', $key, 2) + [1 => ''];
            $from = $this->ledger->currency($from);
            $to = $this->ledger->currency($to);
            $current = FxRate::where('from_currency', $from)->where('to_currency', $to)->first();
            if ($current && $this->unchanged($current, $values)) {
                continue;
            }
            $change = $this->largeChange($current ? (string) $current->rate : null, bcadd((string) $values['rate'], '0', 10));
            if ($change !== null && empty($values['confirm_large_change'])) {
                $unconfirmed[$key] = sprintf('%s→%s changes by %s%%', strtoupper($from), strtoupper($to), $change);
            }
            $pending[$key] = [$from, $to, $values];
        }
        if ($unconfirmed) {
            throw new BridgeException('FX_LARGE_CHANGE', 'Confirm the large changes to save: '.implode('; ', $unconfirmed).'. Nothing was saved.',
                data: ['pairs' => array_keys($unconfirmed)]);
        }

        DB::transaction(function () use ($pending, $adminId) {
            foreach ($pending as [$from, $to, $values]) {
                $this->setRate($from, $to, $values, $adminId, true);
            }
        });

        return array_keys($pending);
    }

    /** The signed percentage change when it exceeds fx_max_change_percent, otherwise null. */
    private function largeChange(?string $oldRate, string $newRate): ?string
    {
        if ($oldRate === null || bccomp($oldRate, '0', 10) <= 0) {
            return null;
        }
        $change = bcmul(bcdiv(bcsub($newRate, $oldRate, 10), $oldRate, 10), '100', 4);
        return bccomp(ltrim($change, '-'), (string) config('bridge.fx_max_change_percent', '10'), 4) > 0 ? $change : null;
    }

    private function unchanged(FxRate $rate, array $values): bool
    {
        $max = isset($values['max_amount']) && $values['max_amount'] !== '' ? bcadd((string) $values['max_amount'], '0', 2) : null;
        $expires = !empty($values['expires_at']) ? \Illuminate\Support\Carbon::parse($values['expires_at'])->format('Y-m-d H:i') : null;
        return bccomp((string) $rate->rate, bcadd((string) $values['rate'], '0', 10), 10) === 0
            && $rate->active === (bool) $values['active']
            && bccomp((string) $rate->min_amount, bcadd((string) ($values['min_amount'] ?? '0'), '0', 2), 2) === 0
            && ($rate->max_amount === null ? $max === null : $max !== null && bccomp((string) $rate->max_amount, $max, 2) === 0)
            && $rate->expires_at?->format('Y-m-d H:i') === $expires;
    }
}
