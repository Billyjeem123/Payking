<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InvestmentPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'min_amount',
        'max_amount',
        'roi_percentage',
        'min_duration_days',
        'max_duration_days',
        'status',
    ];


    protected $hidden = ['pivot', 'created_at', 'updated_at'];

    public function investments()
    {
        return $this->hasMany(UserInvestment::class);
    }
}
