<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TravelPurpose extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'icon_name',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
