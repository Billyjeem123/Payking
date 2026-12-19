<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuidaxAccount extends Model
{
    protected $fillable = [
        'user_id',
        'quidax_user_id',
        'sn',
        'status',
        'provider_response'
    ];

    protected $casts = ['provider_response' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function paymentAddresses()
    {
        return $this->hasMany(QuidaxPaymentAddress::class, 'quidax_account_id');
    }

    /**
     * Scope a query to find a Quidax account by its User ID or a specific Crypto Address.
     */
    public function scopeResolveFromWebhook($query, ?string $quidaxUserId, ?string $cryptoAddress)
    {
        return $query->where(function ($q) use ($quidaxUserId, $cryptoAddress) {
            if ($quidaxUserId) {
                $q->where('quidax_user_id', $quidaxUserId);
            }

            if ($cryptoAddress) {
                $q->orWhereHas('paymentAddresses', function ($addressQuery) use ($cryptoAddress) {
                    $addressQuery->where('address', $cryptoAddress);
                });
            }
        });
    }


}
