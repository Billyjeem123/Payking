<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InvestmentTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'investment_wallet_id',
        'user_investment_id',
        'type',
        'category',
        'amount',
        'amount_before',
        'amount_after',
        'transaction_reference',
        'description',
        'payload',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'amount_before' => 'decimal:2',
        'amount_after' => 'decimal:2',
        'payload' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function investmentWallet()
    {
        return $this->belongsTo(InvestmentWallet::class);
    }

    public function userInvestment()
    {
        return $this->belongsTo(UserInvestment::class);
    }
}
