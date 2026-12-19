<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuidaxTransaction extends Model
{

    protected $fillable = [
        'transaction_log_id',
        'reference',
        'quidax_withdrawal_id',
        'amount',
        'currency',
        'network',
        'destination_address',
        'status',
        'narration',
        'payload',
        'quidax_transaction_id',
        'type',
        'from_currency',
        'to_currency',
        'provider_response',
        'pricing_metadata',
    ];

    protected $casts = [
        'payload' => 'array',
        'provider_response' => 'array',
        'pricing_metadata' => 'array'
    ];


    public function transactionLog():BelongsTo
    {
        return $this->belongsTo(TransactionLog::class, 'transaction_log_id');
    }

    public function cryptoTransaction()
    {
        return $this->hasOne(CryptoTransaction::class, 'quidax_transaction_id');
    }
}
