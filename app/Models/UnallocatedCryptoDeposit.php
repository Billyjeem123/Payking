<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UnallocatedCryptoDeposit extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'unallocated_crypto_deposits';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'event_id',
        'deposit_tx_hash',
        'asset',
        'network',
        'crypto_amount',
        'ngn_amount',
        'reason',
        'raw_payload',
        'status',
        'resolved_by_user_id',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'crypto_amount' => 'decimal:8',
        'ngn_amount'    => 'decimal:2',
        'raw_payload'   => 'array',
        'created_at'    => 'datetime',
        'updated_at'    => 'datetime',
    ];

    /**
     * Get the admin user who manually resolved this deposit.
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    /**
     * Scope a query to only include deposits pending review.
     */
    public function scopePendingReview($query)
    {
        return $query->where('status', 'pending_review');
    }

    /**
     * Scope a query to only include manually resolved deposits.
     */
    public function scopeResolved($query)
    {
        return $query->where('status', 'manually_resolved');
    }
}
