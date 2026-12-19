<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InvestmentWallet extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'balance',
        'locked_balance',
        'total_roi_earned',
        'currency',
        'status',
    ];

    protected $casts = [
        'balance'          => 'decimal:2',
        'locked_balance'   => 'decimal:2',
        'total_roi_earned' => 'decimal:2',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get or create investment wallet instance
     */
    public static function getForUser(int $userId, string $currency = 'NGN'): self
    {
        return static::firstOrCreate(
            ['user_id' => $userId, 'currency' => $currency],
            [
                'balance'          => 0.00,
                'locked_balance'   => 0.00,
                'total_roi_earned' => 0.00,
                'status'          => 'active',
            ]
        );
    }
}
