<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PassportService extends Model
{
    use HasFactory;

    protected $fillable = [
        'country_name',
        'country_code',
        'service_category',
        'passport_type',
        'page_options',
        'target_regions',
        'investment_brackets',
        'required_documents',
        'is_active',
    ];

    protected $casts = [
        'page_options'        => 'array',
        'target_regions'      => 'array',
        'investment_brackets' => 'array',
        'required_documents'  => 'array',
        'is_active'           => 'boolean',
    ];

    public function pricingTiers(): HasMany
    {
        return $this->hasMany(PassportPricingTier::class);
    }

    public function eligibilityQuestions(): HasMany
    {
        return $this->hasMany(PassportEligibilityQuestion::class);
    }

    /**
     * Relationship: Service has many Applications
     */
    public function applications(): HasMany
    {
        return $this->hasMany(PassportApplication::class);
    }
}
