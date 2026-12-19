<?php

namespace App\Models\Bridge;

use Illuminate\Database\Eloquent\Model;

class BridgeDeposit extends Model
{
    protected $guarded = [];
    protected $casts = ['data' => 'encrypted:array', 'gross_amount' => 'decimal:2', 'fee_amount' => 'decimal:2', 'net_amount' => 'decimal:2', 'credited_at' => 'datetime'];
    protected $hidden = ['data'];
}
