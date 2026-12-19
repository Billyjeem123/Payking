<?php

namespace App\Models;

#  use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Helpers\Utility;
use App\Services\ActivityTracker;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;
use Symfony\Component\HttpKernel\HttpCache\Esi;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'maiden',
        'email',
        'password',
        'phone',
        'pin',
        'referral_code',
        'referral_bonus',
        'account_level',
        'remember_token',
        'username',
        'otp',
        'role',
        'kyc_status',
        'kyc_type',
        'device_token',
        'device_type',
        'is_account_restricted',
        'is_ban',
        'view',
        'reason_restriction',
        'restriction_date',
        'image',
        'is_active',
        'has_received_migration_transfer',
        'country',
        'dob',
        'google_id',
        'account_type',
        'has_completed_onboarding',
        'gender'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'has_exceeded_limit' => 'boolean',
        'has_received_migration_transfer' => 'boolean',
        'has_completed_onboarding' => 'boolean',
        'is_ban' => 'boolean',
        'is_account_restricted' => 'boolean',
    ];

    /**
     * Single source of truth for whether a user is blocked from logging in or using the API.
     * Returns a human-readable block reason when deleted, banned, suspended, or inactive; null if allowed.
     */
    public function getAccountBlockReason(): ?string
    {
        if ($this->trashed()) {
            return 'This account has been deleted. Please contact support if you believe this is an error.';
        }

        if ((bool) $this->is_ban) {
            return 'Your account has been permanently banned. Please contact support.';
        }

        if ((bool) $this->is_account_restricted) {
            return 'Your account is currently suspended. Please contact support.';
        }

        if ($this->is_active !== null && !$this->is_active) {
            return 'Your account is currently inactive. Please contact support.';
        }

        return null;
    }

    public function wallet()
    {
        return $this->hasOne(Wallet::class, 'user_id');
    }


    public function kyc()
    {
        return $this->hasOne(Kyc::class, 'user_id');
    }


    public function virtual_accounts()
    {
        $preferredProvider = Utility::getSetting('preferred_provider');

        return $this->hasMany(VirtualAccount::class, 'user_id')
            ->select('id','user_id', 'account_name', 'bank_name', 'account_number', 'provider')
            ->when($preferredProvider, function ($query, $provider) {
                return $query->where('provider', $provider);
            });
    }

    public function routeNotificationForFcm()
    {
        return $this->device_token;
    }


    public static function findByEmailOrAccountNumber(string $identifier)
    {
        return self::where('email', $identifier)
            ->orWhereHas('virtual_accounts', function ($query) use ($identifier) {
                $query->where('account_number', $identifier);
            })
            ->first();
    }


    public function transactions()
    {
        return $this->hasMany(TransactionLog::class, 'user_id');
    }


    public function sumTodayTransactionAmount(): string
    {
        return (string) $this->transactions()
            ->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()])
            ->where('type', 'debit')
            ->whereIn('status', ['success', 'successful', 'pending', 'processing'])
            ->whereNotIn('category', ['admin_reversal', 'fee_reversal', 'charges'])
            ->sum('amount');
    }




    public function referrals()
    {
        return $this->hasMany(Referral::class, 'referrer_id');
    }

    public function activity_logs()
    {
        return $this->hasMany(UserActivityLog::class, 'user_id')->orderBy('created_at', 'desc');
    }

    public function referredBy()
    {
        return $this->hasOne(Referral::class, 'referred_id');
    }

    public static function generateUniqueReferralCode(string $firstName): string
    {
        $prefix = strtoupper($firstName);

        do {
            $code = $prefix . rand(1000, 9999);
        } while (User::where('referral_code', $code)->exists());

        return $code;
    }


    public function getReferralLink(): array
    {
        return [
            'referral_code' => $this->referral_code,
            'ios_link' => "https://apps.apple.com/app/yourapp?ref={$this->referral_code}",
            'android_link' => "https://play.google.com/store/apps/details?id=com.yourapp&ref={$this->referral_code}",
            'web_link' => url("/register?ref={$this->referral_code}")
        ];
    }

    public function getReferralStats(): array
    {
        $totalReferrals = $this->referrals()->count();
        $completedReferrals = $this->referrals()->completed()->count();
        $pendingReferrals = $this->referrals()->pending()->count();
        $totalEarnings = $this->referrals()->completed()->sum('reward_amount');

        return [
            'total_referrals' => $totalReferrals,
            'completed_referrals' => $completedReferrals,
            'pending_referrals' => $pendingReferrals,
            'total_earnings' => $totalEarnings,
            'referral_code' => $this->referral_code
        ];
    }


    public function tier()
    {
        return $this->hasOne(Tier::class, 'name', 'account_level');
    }

    public function usdtWallet()
    {
        return $this->hasOne(UsdtWallet::class);
    }

    public function physical_card()
    {
        return $this->hasOne(NairaCard::class);
    }

    public function virtual_card()
    {
        $preferredProvider = Utility::getSetting('preferred_virtual_card_provider', 'strowallet');

        return $this->hasOne(VirtualCard::class, 'user_id')
            ->when($preferredProvider, function ($query, $provider) {
                return $query->where('provider', $provider);
            });
    }
    public function virtual_cards()
    {
        return $this->hasMany(UserVirtualCard::class, 'user_id');
    }


    public static function getWalletIdByUserId($userId)
    {
        $user = self::find($userId);

        if (!$user || !$user->wallet) {
            return null; #  or throw an exception if preferred
        }

        return $user->wallet->id;
    }


    #  In app/Models/User.php
    public static function registeredTodayCount(): int
    {
        return static::whereDate('created_at', today())->count();
    }



    public function scopeRestricted($query)
    {
        return $query->where('is_account_restricted', true);
    }

    public function scopeBanned($query)
    {
        return $query->where('is_ban', true);
    }

    public function scopeRecentSignups($query, $days = 7)
    {
        return $query->where('created_at', '>=', now()->subDays($days));
    }






    // NEW: Add this AJAX endpoint for DataTables
    public function getUsersData(Request $request)
    {
        if ($request->ajax()) {
            $query = User::select([
                'id',
                'first_name',
                'last_name',
                'email',
                'phone',
                'is_ban',
                'is_account_restricted',
                'created_at'
            ]);

            return datatables()->of($query)
                ->addColumn('user_id', function ($user) {
                    return '#USR' . str_pad($user->id, 3, '0', STR_PAD_LEFT);
                })
                ->addColumn('name', function ($user) {
                    return [
                        'full_name' => $user->first_name . ' ' . $user->last_name,
                        'id' => $user->id
                    ];
                })
                ->addColumn('status', function ($user) {
                    if ($user->is_ban) {
                        return 'banned';
                    } elseif ($user->is_account_restricted) {
                        return 'restricted';
                    }
                    return 'active';
                })
                ->addColumn('registered', function ($user) {
                    return [
                        'formatted' => $user->created_at->format('d/m/Y'),
                        'human' => $user->created_at->diffForHumans()
                    ];
                })
                ->addColumn('actions', function ($user) {
                    return route('user.info', $user->id);
                })
                ->filterColumn('name', function($query, $keyword) {
                    $query->whereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$keyword}%"]);
                })
                ->orderColumn('name', function ($query, $order) {
                    $query->orderBy('first_name', $order)->orderBy('last_name', $order);
                })
                ->rawColumns(['user_id', 'name', 'status', 'registered', 'actions'])
                ->make(true);
        }
    }


    #  Relationship for UserDevices
    public function userDevice()
    {
        return $this->hasOne(UserDevice::class)->where('is_active', true);
    }

    public function allDevices()
    {
        return $this->hasMany(UserDevice::class);
    }

    /**
     * Register device for user
     */

    public function registerDevice001($deviceId, $deviceInfo = [])
    {
        #  First deactivate any existing devices for this user
        $this->allDevices()->update(['is_active' => false]);

        #  Use updateOrCreate to handle existing devices
        return $this->allDevices()->updateOrCreate(
            ['device_id' => $deviceId], #  Find existing device by device_id
            [
                #  Update/Create with this data
                'device_fingerprint' => $deviceInfo['device_fingerprint'] ?? null,
                'device_name' => $deviceInfo['device_name'] ?? null,
                'device_type' => $deviceInfo['device_type'] ?? null,
                'device_token' => $deviceInfo['device_token'] ?? null,
                'platform' => $deviceInfo['platform'] ?? null,
                'app_version' => $deviceInfo['app_version'] ?? null,
                'is_active' => true,
                'last_active_at' => now()
            ]
        );
    }


    public function registerDevice($deviceId, $deviceInfo = [])
    {
        #  First deactivate any existing devices for this user
        $this->allDevices()->update(['is_active' => false]);

        #  Check if device already exists for this user
        $existingDevice = $this->allDevices()->where('device_id', $deviceId)->first();

        #  Use updateOrCreate to handle existing devices
        $policyEnabled = filter_var(Settings::get('new_device_policy_enabled', false), FILTER_VALIDATE_BOOLEAN);

        return $this->allDevices()->updateOrCreate(
            ['device_id' => $deviceId], #  Find existing device by device_id
            [
                #  Update/Create with this data
                'device_fingerprint' => $deviceInfo['device_fingerprint'] ?? null,
                'device_name' => $deviceInfo['device_name'] ?? null,
                'device_type' => $deviceInfo['device_type'] ?? null,
                'device_token' => $deviceInfo['device_token'] ?? null,
                'platform' => $deviceInfo['platform'] ?? null,
                'app_version' => $deviceInfo['app_version'] ?? null,
                'is_active' => true,
                'last_active_at' => now(),

                #  New device restriction tracking
                #  Only set these if it's a NEW device (not an existing one) and policy is active
                'is_new_device' => $existingDevice ? $existingDevice->is_new_device : $policyEnabled,
                'verified_at' => $existingDevice ? $existingDevice->verified_at : now(),
                'restriction_lifted_at' => $existingDevice
                    ? $existingDevice->restriction_lifted_at
                    : ($policyEnabled ? now()->addHours(24) : null),
            ]
        );
    }




    public function canLoginFromDevice($deviceId): bool
    {
        $knownDevice = $this->allDevices()->where('device_id', $deviceId)->first();
        if ($knownDevice) {
            return true;
        }

        return false;
    }


    public function allVirtualAccounts()
    {
        return $this->hasMany(VirtualAccount::class, 'user_id')
            ->select('id','user_id', 'account_name', 'bank_name', 'account_number', 'provider');
    }


    public function referralsMade()
    {
        return $this->hasMany(Referral::class, 'referrer_id');
    }

    public function referral()
    {
        return $this->hasOne(Referral::class, 'referred_id');
    }


    public function getFcmTokens()
    {
        return $this->fcm_tokens; // or however you store tokens
    }






    /**
     * Get rewards earned by this user (as a referrer)
     */
    public function rewardsEarned()
    {
        return $this->hasMany(ReferralReward::class, 'referrer_id');
    }

    /**
     * Get reward received by this user (as a referee)
     */
    public function rewardReceived()
    {
        return $this->hasOne(ReferralReward::class, 'referee_id');
    }

    /**
     * Check if this user was referred by someone
     */
    public function wasReferred()
    {
        return $this->referral()->exists();
    }

    /**
     * Check if this user has referred anyone
     */
    public function hasReferred()
    {
        return $this->referrals()->exists();
    }


    /**
     * Active devices only
     */
    public function devices()
    {
        return $this->hasMany(UserDevice::class)->where('is_active', true);
    }

    /**
     * Check if user can login from a specific device
     */
    public function canLoginFromActiveDevice(string $deviceId): bool
    {
        return $this->devices()
            ->where('device_id', $deviceId)
            ->exists();
    }




    /**
     * Check if user has any device under new device restriction
     */
    public function hasNewDeviceRestriction(): bool
    {
        if (!filter_var(Settings::get('new_device_policy_enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        return $this->devices()
            ->where('is_new_device', true)
            ->where('verified_at', '>=', now()->subHours(24))
            ->exists();
    }

    /**
     * Get the most recent new device
     */
    public function getRecentNewDevice(): ?UserDevice
    {
        if (!filter_var(Settings::get('new_device_policy_enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        return $this->devices()
            ->where('is_new_device', true)
            ->where('verified_at', '>=', now()->subHours(24))
            ->orderBy('verified_at', 'desc')
            ->first();
    }

    /**
     * Get remaining transaction limit for new device
     */
    public function getNewDeviceRemainingLimit(): float
    {
        if (!filter_var(Settings::get('new_device_policy_enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            return 0.0;
        }

        $newDeviceLimit = (float) Settings::get('new_device_limit', 10000);

        $recentDevice = $this->getRecentNewDevice();

        if (!$recentDevice) {
            return 0.0;
        }

        $transactionsSinceVerification = (float) $this->transactions()
            ->where('created_at', '>=', $recentDevice->verified_at)
            ->where('type', 'debit')
            ->whereIn('status', ['success', 'successful', 'pending', 'processing'])
            ->where(function ($q) {
                $q->whereNull('currency')->orWhereRaw('UPPER(currency) = ?', ['NGN']);
            })
            ->where(function ($q) {
                $q->whereNull('category')
                    ->orWhereNotIn('category', ['external_bank_deposit', 'admin_reversal', 'fee_reversal', 'charges', 'migration']);
            })
            ->sum('amount');

        return max(0.0, $newDeviceLimit - $transactionsSinceVerification);
    }

    public function account_details()
    {
        $preferredProvider = Utility::getSetting('preferred_virtual_card_provider', '9psb');

        return $this->hasOne(VirtualAccount::class, 'user_id')
            ->when($preferredProvider, function ($query, $provider) {
                return $query->where('provider', $provider);
            });
    }


    public function quidaxAccount()
    {
        return $this->hasOne(QuidaxAccount::class, 'user_id');
    }


    public function quidaxPaymentAddresses()
    {
        return $this->hasMany(QuidaxPaymentAddress::class, 'user_id');
    }

    /**
     * Relationship to fetch all quidax  wallets currencies
     */
    public function quidaxWallet()
    {
        return $this->hasMany(QuidaxWallet::class, 'user_id');
    }

    public function quidaxPaymentAddressByCurrency(string $currency)
    {
        return $this->quidaxPaymentAddresses()
            ->select('quidax_user_id', 'network', 'address', 'img')
            ->where('currency', strtolower($currency))
            ->first();
    }

    /**
     * Get all investment subscriptions for the user.
     */
    public function investments()
    {
        return $this->hasMany(UserInvestment::class, 'user_id');
    }

    public function cryptoSetting()
    {
        return $this->hasOne(UserCryptoSetting::class);
    }


    /**
     * Get all investment plan subscriptions for the user.
     */
    public function userInvestments()
    {
        return $this->hasMany(UserInvestment::class, 'user_id');
    }

    /**
     * Get the dedicated investment wallet for the user.
     */
    public function investmentWallet()
    {
        return $this->hasOne(InvestmentWallet::class, 'user_id');
    }

    /**
     * Get all investment transaction ledger logs for the user.
     */
    public function investmentTransactions()
    {
        return $this->hasMany(InvestmentTransaction::class, 'user_id');
    }

}




