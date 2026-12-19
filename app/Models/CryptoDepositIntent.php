<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CryptoDepositIntent extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'asset',
        'network',
        'expected_amount',
        'status',
        'expires_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'expected_amount' => 'decimal:8',
        'expires_at'      => 'datetime',
    ];

    /**
     * Get the user that created the deposit intent.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the corresponding deposit address mapping for this asset & network.
     */
    public function depositAddress(): BelongsTo
    {
        return $this->belongsTo(CryptoToCashDepositAddress::class, 'asset', 'asset')
            ->where('network', $this->network);
    }

    /**
     * Scope a query to only include open and non-expired intents.
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'open')
            ->where('expires_at', '>', now());
    }
}
