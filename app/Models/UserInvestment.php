<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserInvestment extends Model
{
    use HasFactory;

    protected $fillable = [
        'reference',
        'user_id',
        'investment_plan_id',
        'amount',
        'roi_percentage',
        'expected_roi_amount',
        'expected_total_return',
        'duration_days',
        'subscribed_at',
        'start_date',
        'maturity_date',
        'completed_at',
        'status',
        'admin_notes',
    ];

    protected $casts = [
        'subscribed_at' => 'datetime',
        'start_date' => 'datetime',
        'maturity_date' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function plan()
    {
        return $this->belongsTo(InvestmentPlan::class, 'investment_plan_id');
    }

    /**
     * Get all ledger transactions related to this investment contract.
     */
    public function investmentTransactions()
    {
        return $this->hasMany(InvestmentTransaction::class, 'user_investment_id');
    }
}
