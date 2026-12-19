<?php

namespace App\Services\Ledger;

use App\Exceptions\BridgeException;
use App\Models\Ledger\CurrencyBalance;
use App\Models\Ledger\LedgerEntry;
use App\Models\TransactionLog;
use App\Models\Wallet;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Internal multi-currency ledger.
 *
 * NGN lives in the existing `wallets` table (amount); USD/EUR/GBP live in `currency_balances`,
 * where `balance` is the total owned and `locked_balance` is the part held for in-flight payouts
 * (available = balance - locked_balance). Every movement writes one `currency_ledger_entries` row,
 * unique per (reference_type, reference_id, currency, action), so replays are no-ops.
 */
class LedgerService
{
    public const CURRENCIES = ['ngn', 'usd', 'eur', 'gbp'];

    /** User IDs whose wallet lock is held by the current process (re-entrancy). */
    private static array $held = [];

    /**
     * Runs $callback in a DB transaction while holding the same per-user wallet lock used by the
     * existing NGN wallet operations (Utility::executeWithWalletLock), so NGN debits never race.
     */
    public function atomically(int $userId, callable $callback): mixed
    {
        if (isset(self::$held[$userId])) {
            return DB::transaction($callback, 3);
        }
        $lock = Cache::lock('wallet_lock_'.$userId, 30);
        if (!$lock->block(5)) {
            throw new BridgeException('LEDGER_BUSY', 'Your wallet is busy. Please retry shortly.', 409, true);
        }
        self::$held[$userId] = true;
        try {
            return DB::transaction($callback, 3);
        } finally {
            unset(self::$held[$userId]);
            $lock->release();
        }
    }

    /** @return array<string, array{currency: string, balance: string, locked: string, available: string}> */
    public function balances(int $userId): array
    {
        $ngn = $this->amount((string) (Wallet::where('user_id', $userId)->value('amount') ?? '0'));
        $result = ['ngn' => ['currency' => 'ngn', 'balance' => $ngn, 'locked' => '0.00', 'available' => $ngn]];
        $rows = CurrencyBalance::where('user_id', $userId)->get()->keyBy('currency');
        foreach (array_slice(self::CURRENCIES, 1) as $currency) {
            $balance = $this->amount((string) ($rows[$currency]->balance ?? '0'));
            $locked = $this->amount((string) ($rows[$currency]->locked_balance ?? '0'));
            $result[$currency] = ['currency' => $currency, 'balance' => $balance, 'locked' => $locked, 'available' => bcsub($balance, $locked, 2)];
        }
        return $result;
    }

    public function available(int $userId, string $currency): string
    {
        return $this->balances($userId)[$this->currency($currency)]['available'];
    }

    public function credit(int $userId, string $currency, string $amount, string $refType, string $refId, ?string $description = null): LedgerEntry
    {
        return $this->move($userId, $currency, 'credit', $amount, $refType, $refId, $description);
    }

    public function debit(int $userId, string $currency, string $amount, string $refType, string $refId, ?string $description = null): LedgerEntry
    {
        return $this->move($userId, $currency, 'debit', $amount, $refType, $refId, $description);
    }

    /** Reserve available funds for an in-flight operation (non-NGN only). */
    public function hold(int $userId, string $currency, string $amount, string $refType, string $refId, ?string $description = null): LedgerEntry
    {
        return $this->move($userId, $currency, 'hold', $amount, $refType, $refId, $description);
    }

    /** Return held funds to the available balance. */
    public function release(int $userId, string $currency, string $amount, string $refType, string $refId, ?string $description = null): LedgerEntry
    {
        return $this->move($userId, $currency, 'release', $amount, $refType, $refId, $description);
    }

    /** Permanently remove previously held funds. */
    public function settle(int $userId, string $currency, string $amount, string $refType, string $refId, ?string $description = null): LedgerEntry
    {
        return $this->move($userId, $currency, 'settle', $amount, $refType, $refId, $description);
    }

    private function move(int $userId, string $currency, string $action, string $amount, string $refType, string $refId, ?string $description): LedgerEntry
    {
        $currency = $this->currency($currency);
        $amount = $this->amount($amount);
        if (bccomp($amount, '0', 2) <= 0) {
            throw new BridgeException('LEDGER_INVALID_AMOUNT', 'Amount must be greater than zero.');
        }
        if ($currency === 'ngn' && !in_array($action, ['credit', 'debit'], true)) {
            throw new BridgeException('LEDGER_UNSUPPORTED', 'NGN balances cannot be held.', 500);
        }

        return $this->atomically($userId, function () use ($userId, $currency, $action, $amount, $refType, $refId, $description) {
            $existing = LedgerEntry::where(['reference_type' => $refType, 'reference_id' => $refId, 'currency' => $currency, 'action' => $action])->first();
            if ($existing) {
                if ((int) $existing->user_id !== $userId || bccomp((string) $existing->amount, $amount, 2) !== 0) {
                    throw new BridgeException('LEDGER_REFERENCE_CONFLICT', 'Ledger reference was already used with different values.', 409);
                }
                return $existing;
            }

            if ($currency === 'ngn') {
                $row = Wallet::where('user_id', $userId)->lockForUpdate()->first();
                if (!$row) {
                    throw new BridgeException('LEDGER_WALLET_NOT_FOUND', 'NGN wallet not found.', 404);
                }
                if ($action === 'debit' && $row->status && $row->status !== 'active') {
                    throw new BridgeException('LEDGER_WALLET_INACTIVE', 'Your NGN wallet is not active.', 403);
                }
                $before = $this->amount((string) $row->amount);
                $lockedBefore = $lockedAfter = '0.00';
            } else {
                CurrencyBalance::firstOrCreate(['user_id' => $userId, 'currency' => $currency]);
                $row = CurrencyBalance::where('user_id', $userId)->where('currency', $currency)->lockForUpdate()->firstOrFail();
                $before = $this->amount((string) $row->balance);
                $lockedBefore = $lockedAfter = $this->amount((string) $row->locked_balance);
            }
            $available = bcsub($before, $lockedBefore, 2);
            $after = $before;

            switch ($action) {
                case 'credit':
                    $after = bcadd($before, $amount, 2);
                    break;
                case 'debit':
                    $this->require(bccomp($available, $amount, 2) >= 0);
                    $after = bcsub($before, $amount, 2);
                    break;
                case 'hold':
                    $this->require(bccomp($available, $amount, 2) >= 0);
                    $lockedAfter = bcadd($lockedBefore, $amount, 2);
                    break;
                case 'release':
                    $this->require(bccomp($lockedBefore, $amount, 2) >= 0, 'LEDGER_HOLD_MISMATCH');
                    $lockedAfter = bcsub($lockedBefore, $amount, 2);
                    break;
                case 'settle':
                    $this->require(bccomp($lockedBefore, $amount, 2) >= 0, 'LEDGER_HOLD_MISMATCH');
                    $lockedAfter = bcsub($lockedBefore, $amount, 2);
                    $after = bcsub($before, $amount, 2);
                    break;
                default:
                    throw new BridgeException('LEDGER_UNSUPPORTED', 'Unsupported ledger action.', 500);
            }

            if ($currency === 'ngn') {
                $row->amount = $after;
            } else {
                $row->balance = $after;
                $row->locked_balance = $lockedAfter;
            }
            $row->save();

            $entry = LedgerEntry::create([
                'user_id' => $userId, 'currency' => $currency, 'action' => $action, 'amount' => $amount,
                'balance_before' => $before, 'balance_after' => $after,
                'locked_before' => $lockedBefore, 'locked_after' => $lockedAfter,
                'reference_type' => $refType, 'reference_id' => $refId, 'description' => $description,
            ]);

            if (in_array($action, self::HISTORY_ACTIONS, true)) {
                self::logToHistory($entry, $currency === 'ngn' ? $row->id : null);
            }

            return $entry;
        });
    }

    /** Movements that change the balance and so appear in the user's transaction history (holds/releases do not). */
    public const HISTORY_ACTIONS = ['credit', 'debit', 'settle'];

    /** Mirrors a ledger movement into transaction_logs, which the app's transaction history reads. Idempotent. */
    public static function logToHistory(LedgerEntry $entry, ?int $walletId = null): TransactionLog
    {
        return TransactionLog::firstOrCreate(['transaction_reference' => 'LEDGER|'.$entry->id], [
            'user_id' => $entry->user_id, 'wallet_id' => $walletId,
            'service_type' => $entry->reference_type, 'category' => $entry->reference_type, 'amount' => $entry->amount, 'charges' => 0,
            'amount_before' => $entry->balance_before, 'amount_after' => $entry->balance_after, 'currency' => strtoupper($entry->currency),
            'status' => 'success', 'provider' => 'Internal', 'channel' => 'Internal', 'type' => $entry->action === 'settle' ? 'debit' : $entry->action,
            'description' => $entry->description,
            'payload' => ['ledger_entry_id' => $entry->id, 'reference_type' => $entry->reference_type, 'reference_id' => $entry->reference_id],
        ]);
    }

    private function require(bool $condition, string $code = 'LEDGER_INSUFFICIENT_FUNDS'): void
    {
        if (!$condition) {
            throw new BridgeException($code, $code === 'LEDGER_INSUFFICIENT_FUNDS' ? 'Insufficient balance.' : 'Held amount does not match.', $code === 'LEDGER_INSUFFICIENT_FUNDS' ? 422 : 500);
        }
    }

    public function currency(string $currency): string
    {
        $currency = strtolower($currency);
        if (!in_array($currency, self::CURRENCIES, true)) {
            throw new BridgeException('LEDGER_CURRENCY_UNSUPPORTED', 'Unsupported currency.');
        }
        return $currency;
    }

    public function amount(string $value): string
    {
        if (!preg_match('/^-?\d+(\.\d+)?$/D', $value)) {
            throw new BridgeException('LEDGER_INVALID_AMOUNT', 'Invalid amount.');
        }
        return bcadd($value, '0', 2);
    }
}
