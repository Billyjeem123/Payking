<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CryptoToCashRecoveryCases extends Model
{
    use HasFactory;

    protected $table = 'cryto_to_cash_recovery_cases';

    public const STATUS_PENDING_REVIEW = 'pending_review';
    public const STATUS_RECOVERY_REQUESTED = 'recovery_requested';
    public const STATUS_RECOVERED = 'recovered';
    public const STATUS_RESOLVED_NO_RECOVERY = 'resolved_no_recovery';

    protected $fillable = [
        'provider',
        'provider_transaction_id',
        'provider_reference',
        'user_id',
        'crypto_asset',
        'network',
        'crypto_amount',
        'deposit_address',
        'deposit_tx_hash',
        'status',
        'cancellation_reason',
        'provider_payload',
        'recovered_amount',
        'recovery_tx_hash',
        'recovered_at',
        'resolution_notes',
        'reviewed_at',
        'reviewed_by',
    ];


    protected $casts = [
        'crypto_amount' => 'decimal:18',
        'recovered_amount' => 'decimal:18',
        'provider_payload' => 'array',
        'recovered_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];



    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopePendingReview($query)
    {
        return $query->where('status', self::STATUS_PENDING_REVIEW);
    }

    public function scopeRecoveryRequested($query)
    {
        return $query->where('status', self::STATUS_RECOVERY_REQUESTED);
    }

    public function scopeRecovered($query)
    {
        return $query->where('status', self::STATUS_RECOVERED);
    }
}
