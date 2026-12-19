<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PassportTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'passport_application_id',
        'transaction_log_id',
        'reference',
        'service_category',
        'passport_type',
        'government_fee',
        'processing_fee',
        'total_amount',
        'currency',
        'status',
    ];

    protected $casts = [
        'government_fee' => 'decimal:8',
        'processing_fee' => 'decimal:8',
        'total_amount'   => 'decimal:8',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(PassportApplication::class, 'passport_application_id');
    }

    public function transactionLog(): BelongsTo
    {
        return $this->belongsTo(TransactionLog::class);
    }
}
