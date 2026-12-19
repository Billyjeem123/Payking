<?php

namespace App\Models\Ledger;

use Illuminate\Database\Eloquent\Model;

class FxRate extends Model
{
    protected $table = 'fx_rates';
    protected $guarded = [];
    protected $casts = ['rate' => 'decimal:10', 'active' => 'boolean', 'min_amount' => 'decimal:2', 'max_amount' => 'decimal:2', 'expires_at' => 'datetime'];
}
