<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EligibilityAssessment extends Model
{
    use HasFactory;

    protected $fillable = [
        'reference',
        'user_id',
        'citizenship_country_id',
        'destination_country_id',
        'travel_purpose',
        'travel_date',
        'user_answers',
        'fee_paid',
        'calculated_score',
        'passed_eligibility',
        'status',
    ];

    protected $casts = [
        'user_answers'       => 'array', // <--- Add this cast
        'travel_date'        => 'date',
        'fee_paid'           => 'decimal:2',
        'passed_eligibility' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function citizenshipCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'citizenship_country_id');
    }

    public function destinationCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'destination_country_id');
    }
}
