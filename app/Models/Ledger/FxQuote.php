<?php

namespace App\Models\Ledger;

use Illuminate\Database\Eloquent\Model;

class FxQuote extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $table = 'fx_quotes';
    protected $guarded = [];
    protected $casts = ['from_amount' => 'decimal:2', 'to_amount' => 'decimal:2', 'rate' => 'decimal:10', 'expires_at' => 'datetime', 'consumed_at' => 'datetime'];
}
