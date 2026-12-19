<?php

namespace App\Models;

use App\Helpers\Utility;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class Wallet extends Model
{
    use HasFactory;

    protected $table = 'wallets';

    public $fillable = [
        'user_id',
        'amount',
        'locked_amount',
        'status',
        'has_exceeded_limit'
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }


    public static function getBalance(): float
    {
        $user = Auth::user();
        $wallet = self::where('user_id', $user->id)->first();
        if (!$wallet) {
            return 0.00;
        }
        return $wallet->amount;
    }

    public static function check_balance()
    {
        $user = Auth::user();
        $wallet = Wallet::where('user_id', $user->id)->first();
        if (!$wallet) {
            return 0;
        }
        return $wallet->amount;
    }


    public static function credit_recipient(float $amount, int $receiverId): ?float
    {
        $amountStr = number_format($amount, 2, '.', '');
        if (bccomp($amountStr, '0.00', 2) <= 0) {
            return null;
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($amountStr, $receiverId) {
            $wallet = self::where('user_id', $receiverId)->lockForUpdate()->first();
            if (!$wallet) {
                return null;
            }

            $current = number_format((float) $wallet->amount, 2, '.', '');
            $wallet->amount = bcadd($current, $amountStr, 2);
            $wallet->save();

            return (float) $wallet->amount;
        });
    }


    public static function add_to_wallet(float $amount): ?float
    {
        $user = Auth::user();
        if (!$user) {
            return null;
        }

        return self::credit_recipient($amount, (int) $user->id);
    }


    public static function remove_From_wallet($amount): float
    {
        $user = Auth::user();
        if (!$user) {
            return 0.00;
        }

        $amountStr = number_format((float) $amount, 2, '.', '');
        if (bccomp($amountStr, '0.00', 2) <= 0) {
            return (float) self::check_balance();
        }

        return (float) \Illuminate\Support\Facades\DB::transaction(function () use ($user, $amountStr) {
            $wallet = self::where('user_id', $user->id)->lockForUpdate()->first();
            if (!$wallet) {
                return 0.00;
            }

            $current = number_format((float) $wallet->amount, 2, '.', '');
            if (bccomp($current, $amountStr, 2) < 0) {
                return (float) $current;
            }

            $newBalance = bcsub($current, $amountStr, 2);
            $wallet->amount = $newBalance;
            $wallet->save();

            return (float) $newBalance;
        });
    }


    public static function credit_user_wallet(float $amount, int $user_id): ?float
    {
        $amountStr = number_format($amount, 2, '.', '');
        if (bccomp($amountStr, '0.00', 2) <= 0) {
            return null;
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($amountStr, $user_id) {
            $wallet = self::where('user_id', $user_id)->lockForUpdate()->first();

            if (!$wallet) {
                return null;
            }

            $current = number_format((float) $wallet->amount, 2, '.', '');
            $newBalance = bcadd($current, $amountStr, 2);
            $wallet->amount = $newBalance;
            $wallet->save();

            return (float) $newBalance;
        });
    }


    public static function moneyInsideWallet()
    {
        return self::sum('amount');
    }

    public static  function moneyInsideLockedWallet()
    {
        return self::sum('locked_amount');
    }

    public static function totalLockedWallet()
    {
        return self::whereIn('status', ['suspended', 'locked'])->count();
    }





}
