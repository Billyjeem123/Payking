<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VisaApplicationTraveler extends Model
{
    use HasFactory;

    protected $fillable = [
        'visa_application_id',
        'first_name',
        'last_name',
        'date_of_birth',
        'gender',
        'passport_number',
        'passport_issue_date',
        'passport_expiry_date',
        'nationality',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'passport_issue_date' => 'date',
        'passport_expiry_date' => 'date',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(
            VisaApplication::class,
            'visa_application_id'
        );
    }

    public function documents(): HasMany
    {
        return $this->hasMany(
            VisaApplicationDocument::class,
            'traveler_id'
        );
    }
}
