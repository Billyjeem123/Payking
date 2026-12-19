<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuidaxWallet extends Model
{
    protected $fillable = [
        'user_id',
        'currency',
        'amount',
        'locked_amount',
        'unswept_platform_fees',
        'last_fee_swept_at',
        'status',
        'provider_reported_balance',
        'provider_synced_at',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
