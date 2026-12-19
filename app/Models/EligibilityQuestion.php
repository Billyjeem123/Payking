<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EligibilityQuestion extends Model
{
    use HasFactory;

    protected $fillable = [
        'destination_country_id',
        'title',
        'description',
        'questions_schema',
        'pass_score_percentage',
        'is_active',
    ];

    protected $casts = [
        'questions_schema'      => 'array',
        'pass_score_percentage' => 'integer',
        'is_active'             => 'boolean',
    ];

    public function destinationCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'destination_country_id');
    }
}
