<?php

namespace App\Services\Bridge;

use App\Models\Bridge\BridgeAccount;
use Illuminate\Support\Facades\DB;

class BridgeWalletLock
{
    /** Short local critical section; independent of Auth and legacy virtual accounts. */
    public function transaction(int $customerId, int $walletId, callable $callback): mixed
    {
        return DB::transaction(function () use ($customerId, $walletId, $callback) {
            $wallet = BridgeAccount::where('bridge_customer_id', $customerId)->where('kind', 'wallet')
                ->whereKey($walletId)->lockForUpdate()->firstOrFail();

            return $callback($wallet);
        }, 3);
    }
}
