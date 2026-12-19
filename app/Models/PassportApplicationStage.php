<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PassportApplicationStage extends Model
{
    use HasFactory;

    protected $fillable = [
        'passport_application_id',
        'stage_title',
        'stage_description',
        'status',
        'completed_at',
        'sort_order',
    ];

    protected $casts = [
        'completed_at' => 'datetime',
        'sort_order'   => 'integer',
    ];

    /**
     * Relationship: Stage belongs to a Passport Application
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(PassportApplication::class, 'passport_application_id');
    }
}
