<?php

namespace App\Models\Ledger;

use Illuminate\Database\Eloquent\Model;

class CurrencyBalance extends Model
{
    protected $table = 'currency_balances';
    protected $guarded = [];
    protected $casts = ['balance' => 'decimal:2', 'locked_balance' => 'decimal:2'];
}
