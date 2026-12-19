<?php

namespace App\Models\Ledger;

use Illuminate\Database\Eloquent\Model;

class LedgerEntry extends Model
{
    protected $table = 'currency_ledger_entries';
    protected $guarded = [];
    protected $casts = ['amount' => 'decimal:2', 'balance_before' => 'decimal:2', 'balance_after' => 'decimal:2', 'locked_before' => 'decimal:2', 'locked_after' => 'decimal:2'];
}
