<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EligibilitySetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'assessment_fee',
        'currency',
        'description',
    ];

    protected $casts = [
        'assessment_fee' => 'decimal:2',
    ];
}
