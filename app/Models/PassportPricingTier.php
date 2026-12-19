<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PassportPricingTier extends Model
{
    use HasFactory;

    protected $fillable = [
        'passport_service_id',
        'tier_name',
        'renewal_fee',
        'processing_fee',
        'total_amount',
        'processing_time',
        'is_active',
    ];

    protected $casts = [
        'renewal_fee' => 'decimal:2',
        'processing_fee' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'is_active' => 'boolean',
    ];
}
