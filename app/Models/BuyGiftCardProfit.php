<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BuyGiftCardProfit extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'transaction_log_id',
        'transaction_reference',
        'provider_reference',
        'provider_name',
        'product_id',
        'product_name',
        'face_value',
        'currency_code',
        'quantity',
        'provider_cost_ngn',
        'user_charged_ngn',
        'markup_percentage',
        'profit_ngn',
        'status',
    ];

    protected $casts = [
        'face_value'          => 'float',
        'provider_cost_ngn'   => 'float',
        'user_charged_ngn'    => 'float',
        'markup_percentage'   => 'float',
        'profit_ngn'          => 'float',
        'quantity'            => 'integer',
    ];

    /**
     * User who bought the gift card.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Associated debit transaction log.
     */
    public function transactionLog(): BelongsTo
    {
        return $this->belongsTo(TransactionLog::class);
    }
}
