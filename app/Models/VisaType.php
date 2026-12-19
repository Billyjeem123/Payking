<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisaType extends Model
{
    use HasFactory;

    protected $fillable = [
        'country_code',
        'country_name',
        'visa_name',
        'validity',
        'stay_per_entry',
        'entry_type',
        'required_documents',
        'is_active',
        'processing_summary',
    ];

    protected $casts = [
        'required_documents' => 'array',
        'is_active' => 'boolean',
    ];

    public function pricingTiers(): HasMany
    {
        return $this->hasMany(VisaPricingTier::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(VisaApplication::class);
    }
}
