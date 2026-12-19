<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisaApplicationDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'visa_application_id',
        'traveler_id',
        'document_type',
        'file_path',
        'verification_status',
        'rejection_reason',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(
            VisaApplication::class,
            'visa_application_id'
        );
    }

    public function traveler(): BelongsTo
    {
        return $this->belongsTo(
            VisaApplicationTraveler::class,
            'traveler_id'
        );
    }
}
