<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisaPricingTier extends Model
{
    use HasFactory;

    protected $fillable = [
        'visa_type_id',
        'tier_name',
        'amount',
        'processing_time',
        'is_active',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function visaType(): BelongsTo
    {
        return $this->belongsTo(VisaType::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(VisaApplication::class, 'pricing_tier_id');
    }
}
