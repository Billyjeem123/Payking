<?php


namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CryptoToCashDepositAddress extends Model
{

    protected $table = 'crypto_to_cash_deposit_address';

    protected $fillable = [
        'user_id',
        'provider',
        'provider_wallet_id',
        'provider_asset_id',
        'asset',
        'network',
        'address',
        'destination_tag',
        'label',
        'idempotency_key',
        'is_active',
        'raw_response',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'raw_response' => 'array',
    ];

    /**
     * Relationship to the user who owns this deposit address
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
