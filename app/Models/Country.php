<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Country extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'flag_icon_url',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Eligibility questions linked to this country as a destination.
     */
    public function eligibilityQuestions(): HasMany
    {
        return $this->hasMany(EligibilityQuestion::class, 'destination_country_id');
    }

    /**
     * Assessments where this country is the applicant's current citizenship.
     */
    public function citizenshipAssessments(): HasMany
    {
        return $this->hasMany(EligibilityAssessment::class, 'citizenship_country_id');
    }

    /**
     * Assessments where this country is the target travel destination.
     */
    public function destinationAssessments(): HasMany
    {
        return $this->hasMany(EligibilityAssessment::class, 'destination_country_id');
    }
}
