<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisaApplication extends Model
{
    use HasFactory;

    protected $fillable = [
        'application_reference',
        'user_id',
        'visa_type_id',
        'pricing_tier_id',
        'total_amount',
        'status',
        'travel_info',
        'employment_info',
        'accommodation_info',
        'admin_action_note',
        'destination_country',
        'passport_country_destination'
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'travel_info' => 'array',
        'employment_info' => 'array',
        'accommodation_info' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function visaType(): BelongsTo
    {
        return $this->belongsTo(VisaType::class);
    }

    public function pricingTier(): BelongsTo
    {
        return $this->belongsTo(
            VisaPricingTier::class,
            'pricing_tier_id'
        );
    }

    public function travelers(): HasMany
    {
        return $this->hasMany(
            VisaApplicationTraveler::class
        );
    }

    public function documents(): HasMany
    {
        return $this->hasMany(
            VisaApplicationDocument::class
        );
    }

    public function timelines(): HasMany
    {
        return $this->hasMany(
            VisaApplicationTimeline::class
        );
    }

    public function actionRequests()
    {
        return $this->morphMany(GlobalActionRequest::class, 'requestable');
    }


}
