<?php

namespace App\Models\Ledger;

use Illuminate\Database\Eloquent\Model;

class FxRateChange extends Model
{
    protected $table = 'fx_rate_changes';
    protected $guarded = [];
    protected $casts = ['old_rate' => 'decimal:10', 'new_rate' => 'decimal:10', 'active' => 'boolean', 'min_amount' => 'decimal:2', 'max_amount' => 'decimal:2', 'expires_at' => 'datetime'];
}
