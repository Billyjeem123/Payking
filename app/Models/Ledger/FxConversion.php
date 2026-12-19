<?php

namespace App\Models\Ledger;

use Illuminate\Database\Eloquent\Model;

class FxConversion extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $table = 'fx_conversions';
    protected $guarded = [];
    protected $casts = ['from_amount' => 'decimal:2', 'to_amount' => 'decimal:2', 'rate' => 'decimal:10'];
}
