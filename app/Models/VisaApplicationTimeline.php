<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisaApplicationTimeline extends Model
{
    use HasFactory;

    protected $fillable = [
        'visa_application_id',
        'title',
        'status_state',
        'description',
        'event_date',
    ];

    protected $casts = [
        'event_date' => 'datetime',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(
            VisaApplication::class,
            'visa_application_id'
        );
    }
}
