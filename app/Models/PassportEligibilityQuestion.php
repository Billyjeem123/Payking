<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PassportEligibilityQuestion extends Model
{
    use HasFactory;

    protected $fillable = [
        'passport_service_id',
        'question_text',
        'reject_if',
    ];

    protected $casts = [
        'reject_if' => 'boolean',
    ];
}
