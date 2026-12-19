<?php

namespace App\Models\Bridge;

use Illuminate\Database\Eloquent\Model;

class BridgePayout extends Model
{
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
    protected $casts = ['data' => 'encrypted:array', 'amount' => 'decimal:2', 'fee' => 'decimal:2', 'total_debit' => 'decimal:2', 'source_total' => 'decimal:2', 'reserved' => 'boolean', 'synced_at' => 'datetime'];
    protected $hidden = ['data'];
}
