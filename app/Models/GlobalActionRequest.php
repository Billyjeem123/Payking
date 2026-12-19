<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GlobalActionRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'module_type',
        'requestable_type',
        'requestable_id',
        'user_id',
        'admin_id',
        'title',
        'description',
        'form_fields',
        'user_responses',
        'status',
        'submitted_at',
    ];

    protected $casts = [
        'form_fields'    => 'array',
        'user_responses' => 'array',
        'submitted_at'   => 'datetime',
    ];

    public function requestable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
