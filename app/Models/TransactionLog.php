<?php

namespace App\Models;

use App\Helpers\PaymentLogger;
use App\Helpers\Utility;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TransactionLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'transaction_reference',
        'service_type',
        'amount',
        'charges',
        'amount_after',
        'payload',
        'provider_response',
        'status',
        'vtpass_transaction_id',
        'vtpass_webhook_data',
        'wallet_id',
        'provider',
        'channel',
        'type',
        'amount_before',
        'description',
        'category',
        'idempotency_key',
        'image',
        'currency',
        'tx_hash',
        'network',
    ];

    protected $casts = [
        'vtpass_webhook_data' => 'array',
        'payload' => 'array',
        'provider_response' => 'array'
    ];

    /**
     * Sensitive secret keys that must NEVER be persisted in transaction_logs JSON columns
     * or exposed in admin/API raw payload views.
     */
    public const SENSITIVE_PAYLOAD_KEYS = [
        'transaction_pin',
        'pin',
        'new_pin',
        'old_pin',
        'confirm_pin',
        'card_pin',
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'cvv',
        'cvc',
        'security_code',
        'secret',
        'secret_key',
        'private_key',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $log): void {
            // Only scrub request `payload` — never alter `provider_response` or `vtpass_webhook_data`
            // (provider responses may legitimately hold purchased gift card / exam PINs).
            $raw = $log->getAttributes()['payload'] ?? null;
            if ($raw === null || $raw === '') {
                return;
            }

            $sanitized = self::sanitizeJsonColumn($raw);
            $log->attributes['payload'] = is_array($sanitized)
                ? json_encode($sanitized)
                : $sanitized;
        });
    }

    /**
     * Recursively remove sensitive secret keys (e.g. transaction_pin, pin, password, cvv)
     * from any array or JSON string (including double-encoded JSON strings).
     */
    public static function stripSensitiveData(mixed $value): mixed
    {
        if (is_array($value)) {
            $cleaned = [];
            foreach ($value as $key => $item) {
                if (is_string($key) && in_array(strtolower(trim($key)), self::SENSITIVE_PAYLOAD_KEYS, true)) {
                    continue;
                }
                $cleaned[$key] = self::stripSensitiveData($item);
            }

            return $cleaned;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed !== '' && (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '['))) {
                $decoded = json_decode($trimmed, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    return json_encode(self::stripSensitiveData($decoded));
                }
            }
        }

        return $value;
    }

    private static function sanitizeJsonColumn(mixed $raw): mixed
    {
        if (is_array($raw)) {
            return self::stripSensitiveData($raw);
        }

        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                if (is_array($decoded)) {
                    return self::stripSensitiveData($decoded);
                }
                // Handle double-encoded JSON string
                if (is_string($decoded)) {
                    $inner = json_decode($decoded, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($inner)) {
                        return self::stripSensitiveData($inner);
                    }
                }
            }
        }

        return $raw;
    }


    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public static function create_transaction($data): array
    {

        $ref = Utility::txRef("bills", "system", true);
        $transaction = TransactionLog::create([
            'user_id' => $data['user_id'] ?? auth()->id(), #  Use user_id from data if available
            'transaction_reference' => $ref,
            'service_type' => $data['service_type'] ?? null,
            'amount' => self::amount($data, $data['amount']),
            'charges' => $data['charges'] ?? 0,
            'amount_before' => $data['amount_before'] ?? null,
            'amount_after' => $data['amount_after'] ?? 0,
            'payload' =>    ($data),
            'status' => $data['status'] ?? 'pending',
            'wallet_id' => $data['wallet_id'] ?? null,
            'provider' => $data['provider'],
            'category' => $data['service_type'],
            'image' => $data['image'] ?? request()->image ?? Utility::getAppLogo(),
            'idempotency_key' => request()->attributes->get('idempotency_key'),
            'channel' => 'Internal',
            'type' => $data['type'],
            'description' => $data['description'] ?? null,
        ]);
        return [
            'transaction_id' => $transaction->id
        ];
    }

    private static function amount(array $data, string $amount): string
    {
        if (($data['vending_type'] ?? null) === 'giftcard') {
            $dollarRate = Utility::getConversionRate();
            $amount = bcmul($amount, $dollarRate, 4);
            $data['amount'] = $amount;
        }

        return $amount;
    }


    public static function update_info(string $transactionId, array $data): void
    {
        $providerResponse = $data['provider_response'] ?? [];

        $providerData = is_array($providerResponse)
            ? $providerResponse
            : json_decode($providerResponse, true);

      # 1. Extract VTPass Transaction ID if present
        if (isset($providerData['content']['transactions']['transactionId'])) {
            $data['vtpass_transaction_id'] = $providerData['content']['transactions']['transactionId'];
        }

      # 2. Extract transaction reference safely across providers (Reloadly, VTPass, System)
        $transactionRef = $data['transaction_reference']
            ?? $providerData['transactionId']
            ?? $providerData['requestId']
            ?? $data['response_code']
            ?? null;

        $updatePayload = [
            'status'            => $data['status'],
            'provider_response' => is_array($providerResponse) ? json_encode($providerResponse) : $providerResponse,
        ];

      # Preserve existing column updates if passed or resolved
        if (isset($data['vtpass_transaction_id'])) {
            $updatePayload['vtpass_transaction_id'] = $data['vtpass_transaction_id'];
        }

        if ($transactionRef !== null) {
            $updatePayload['transaction_reference'] = $transactionRef;
        }

        if (isset($data['amount_after'])) {
            $updatePayload['amount_after'] = $data['amount_after'];
        }

        TransactionLog::where('id', $transactionId)
            ->orWhere('transaction_reference', $transactionId)
            ->update($updatePayload);
    }




    public static function update_9psb_info(string $transactionId, array $data, $reference): void
    {

        # $providerData = json_decode($data['provider_response'] ?? '{}', true);
        $providerResponse = $data['provider_response'] ?? [];

        $providerData = is_array($providerResponse)
            ? $providerResponse
            : json_decode($providerResponse, true);

        TransactionLog::where('id', $transactionId)
            ->orWhere('transaction_reference', $transactionId)
            ->update([
                'status' => $data['status'],
                "provider_response" => ($providerResponse),
                'transaction_reference' => $reference,
            ]);
    }


    public function wallet()
    {

        return $this->belongsTo(Wallet::class);
    }





    /**
     * Check user limits (must be called inside a DB::transaction with wallet locked).
     *
     * @param User $user
     * @param string|float $amount
     * @param Wallet|null $lockedWallet
     * @return array{0: bool, 1: string|null, 2?: array}
     */
    public static function checkLimits(User $user, $amount, ?Wallet $lockedWallet = null): array
    {
        $amountStr = number_format((float) $amount, 2, '.', '');

        #  1. Fail-closed amount validation
        if (bccomp($amountStr, '0.00', 2) <= 0) {
            return [false, 'Transaction amount must be greater than zero.'];
        }

        #  2. Account status checks
        $isInactive = $user->is_active !== null && !$user->is_active;
        if ($isInactive || $user->is_account_restricted || $user->is_ban) {
            $reason = $user->is_ban
                ? 'Your account is currently banned.'
                : ($user->is_account_restricted ? 'Your account is currently restricted.' : 'Your account is inactive.');
            PaymentLogger::log("User ID {$user->id} account blocked: {$reason}");
            return [false, $reason];
        }

        #  3. Wallet existence & lock check
        $wallet = $lockedWallet ?? $user->wallet;
        if (!$wallet) {
            PaymentLogger::log("Wallet not found for user ID {$user->id}");
            return [false, 'Wallet not found for your account.'];
        }

        if ($wallet->status === 'locked') {
            $reason = $wallet->has_exceeded_limit
                ? 'Your wallet is restricted because your balance exceeded your account tier limit. Please upgrade your account tier to continue transacting.'
                : 'Your account is locked. Please contact support to resolve this issue.';
            PaymentLogger::log("User ID {$user->id} wallet locked: {$reason}");
            return [
                false,
                $reason,
                [
                    'error_code' => $wallet->has_exceeded_limit ? 'WALLET_LIMIT_EXCEEDED' : 'WALLET_LOCKED',
                    'action'     => $wallet->has_exceeded_limit ? 'upgrade_tier' : 'contact_support',
                ],
            ];
        }

        #  4. Tier lookup
        $tier = $user->tier;
        if (!$tier) {
            PaymentLogger::log("Tier not found for user ID {$user->id}");
            return [false, 'No tier limits found for your account. Please contact support or complete KYC verification.'];
        }

        #  5. Tier maximum wallet balance check (null = unlimited tier)
        if ($tier->wallet_balance !== null) {
            $currentBalanceStr = number_format((float) $wallet->amount, 2, '.', '');
            $walletLimitStr    = number_format((float) $tier->wallet_balance, 2, '.', '');

            if (bccomp($currentBalanceStr, $walletLimitStr, 2) > 0) {
                $excessStr = bcsub($currentBalanceStr, $walletLimitStr, 2);

                PaymentLogger::log("User ID {$user->id} exceeded {$tier->name} wallet balance limit. Balance: ₦{$currentBalanceStr}, Max: ₦{$walletLimitStr}");

                return [
                    false,
                    "Your wallet balance (₦" . number_format((float) $currentBalanceStr, 2) . ") exceeds the maximum allowed for your {$tier->name} account (₦" . number_format((float) $walletLimitStr, 2) . "). Please upgrade your account tier to continue transacting.",
                    [
                        'error_code'         => 'WALLET_LIMIT_EXCEEDED',
                        'action'             => 'upgrade_tier',
                        'current_tier'       => $tier->name,
                        'wallet_balance'     => (float) $currentBalanceStr,
                        'max_wallet_balance' => (float) $walletLimitStr,
                        'excess_amount'      => (float) $excessStr,
                    ],
                ];
            }
        }

        #  6. New device temporary limit (most restrictive cap)
        $newDeviceLimitCheck = self::checkNewDeviceLimit($user, (float) $amountStr);
        if (!$newDeviceLimitCheck[0]) {
            return $newDeviceLimitCheck;
        }

        #  7. Daily cumulative debit limit check (using bcmath; null = unlimited)
        if ($tier->daily_limit !== null) {
            $todayTotalStr     = number_format((float) $user->sumTodayTransactionAmount(), 2, '.', '');
            $dailyLimitStr     = number_format((float) $tier->daily_limit, 2, '.', '');
            $projectedTotalStr = bcadd($todayTotalStr, $amountStr, 2);

            if (bccomp($projectedTotalStr, $dailyLimitStr, 2) > 0) {
                $remainingRaw   = bcsub($dailyLimitStr, $todayTotalStr, 2);
                $remainingQuota = bccomp($remainingRaw, '0.00', 2) > 0 ? $remainingRaw : '0.00';

                PaymentLogger::log("User ID {$user->id} exceeded {$tier->name} daily limit. Attempted: ₦{$projectedTotalStr}, Max: ₦{$dailyLimitStr}");

                $message = bccomp($remainingQuota, '0.00', 2) === 0
                    ? "You have reached your {$tier->name} daily transaction limit of ₦" . number_format((float) $dailyLimitStr, 2) . ". Please upgrade your account tier to increase your daily limit."
                    : "This transaction exceeds your {$tier->name} daily limit of ₦" . number_format((float) $dailyLimitStr, 2) . ". Your remaining daily limit is ₦" . number_format((float) $remainingQuota, 2) . ". Please upgrade your account tier to transact higher amounts.";

                return [
                    false,
                    $message,
                    [
                        'error_code'            => 'DAILY_LIMIT_EXCEEDED',
                        'action'                => 'upgrade_tier',
                        'current_tier'          => $tier->name,
                        'amount_used_today'     => (float) $todayTotalStr,
                        'attempted_transaction' => (float) $amountStr,
                        'max_allowed'           => (float) $dailyLimitStr,
                        'remaining_quota'       => (float) $remainingQuota,
                    ],
                ];
            }
        }

        return [true, null];
    }

    private static function checkNewDeviceLimit(User $user, float $amount): array
    {
        if (!filter_var(Settings::get('new_device_policy_enabled', false), FILTER_VALIDATE_BOOLEAN)) {
            return [true, null];
        }

        $newDeviceLimitStr = number_format((float) Settings::get('new_device_limit', 10000), 2, '.', '');
        if (bccomp($newDeviceLimitStr, '0.00', 2) <= 0) {
            return [true, null];
        }

        # Get the most recent new device
        $recentDevice = $user->getRecentNewDevice();

        if (!$recentDevice) {
            return [true, null];
        }

        # Check if restriction period has passed
        if (!$recentDevice->isUnderRestriction()) {
            $recentDevice->liftRestriction();
            return [true, null];
        }

        # Sum all NGN debit transactions since device was verified using bcmath
        $spentRaw = $user->transactions()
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

        $spentStr                    = number_format((float) $spentRaw, 2, '.', '');
        $currentAmountStr            = number_format($amount, 2, '.', '');
        $totalWithCurrentTransaction = bcadd($spentStr, $currentAmountStr, 2);

        if (bccomp($totalWithCurrentTransaction, $newDeviceLimitStr, 2) > 0) {
            PaymentLogger::log("User ID {$user->id} exceeded new device limit. Attempted: ₦{$totalWithCurrentTransaction}, Max: ₦{$newDeviceLimitStr}");

            return [
                false,
                'New device security limit: maximum ₦' . number_format((float) $newDeviceLimitStr, 2) . ' allowed for 24hrs',
                [
                    'error_code' => 'NEW_DEVICE_LIMIT_EXCEEDED',
                    'limit'      => (float) $newDeviceLimitStr,
                    'spent'      => (float) $spentStr,
                ],
            ];
        }

        return [true, null];
    }


    public function scopeWithStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public const SETTLED_STATUSES = ['successful', 'success', 'completed'];

    public const INFLOW_EXCLUDED_CATEGORIES = [
        'wallet_transfer_in',
        'in_app_transfer_credit',
        'withdrawal_to_main',
        'refund',
        'reversal',
        'admin_reversal',
        'admin_reversal_credit',
        'fee_reversal',
        'bank_transfer_failed',
        'bank_transfer_reversed',
        'referral',
        'referral_reward',
        'platform_fee_sweep',
    ];

    public const OUTFLOW_EXCLUDED_CATEGORIES = [
        'wallet_transfer_out',
        'in_app_transfer_debit',
        'capital_lock',
        'platform_fee_sweep',
        'admin_reversal',
        'admin_reversal_debit',
        'fee_reversal',
    ];

    public const REFUND_CATEGORIES = [
        'refund',
        'reversal',
        'admin_reversal',
        'admin_reversal_credit',
        'fee_reversal',
        'bank_transfer_failed',
        'bank_transfer_reversed',
    ];

    public const BILL_CATEGORIES = [
        'airtime',
        'data',
        'electricity',
        'cable',
        'tv',
        'bill',
        'bill_payment',
        'vtu',
        'betting',
        'betting_fund',
    ];

    public function scopeNgnCurrency($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('currency')
                ->orWhereRaw('UPPER(currency) = ?', ['NGN']);
        });
    }

    public function scopeCashInflow($query)
    {
        return $query->ngnCurrency()
            ->where('type', 'credit')
            ->whereIn('status', self::SETTLED_STATUSES)
            ->whereNotNull('wallet_id')
            ->where(function ($q) {
                $q->whereNull('category')
                    ->orWhereNotIn('category', self::INFLOW_EXCLUDED_CATEGORIES);
            });
    }

    public static function totalCashInflow(): string
    {
        $sum = static::cashInflow()->sum('amount');

        return bcadd((string) ($sum ?? '0'), '0', 2);
    }

    public function scopeCashOutflow($query)
    {
        return $query->ngnCurrency()
            ->where('type', 'debit')
            ->whereIn('status', self::SETTLED_STATUSES)
            ->whereNotNull('wallet_id')
            ->where(function ($q) {
                $q->whereNull('category')
                    ->orWhereNotIn('category', self::OUTFLOW_EXCLUDED_CATEGORIES);
            });
    }

    public static function totalCashOutflow(): string
    {
        $sum = static::cashOutflow()->sum('amount');

        return bcadd((string) ($sum ?? '0'), '0', 2);
    }

    public function scopeInternalPlatformCredits($query)
    {
        return $query->ngnCurrency()
            ->where('type', 'credit')
            ->whereIn('status', self::SETTLED_STATUSES)
            ->whereIn('category', ['wallet_transfer_in', 'referral', 'referral_reward', 'refund']);
    }

    public function scopeReferralCredits($query)
    {
        return $query->ngnCurrency()
            ->where('type', 'credit')
            ->whereIn('status', self::SETTLED_STATUSES)
            ->whereIn('category', ['referral', 'referral_reward']);
    }

    public static function totalReferralCredits(): string
    {
        $sum = static::referralCredits()->sum('amount');

        return bcadd((string) ($sum ?? '0'), '0', 2);
    }

    public static function countSuccessfulBankTransfersToday(): int
    {
        return static::where('category', 'external_bank_transfer')
            ->whereIn('status', self::SETTLED_STATUSES)
            ->whereDate('created_at', now()->toDateString())
            ->count();
    }

    public static function countFailedTransferRefundsToday(): int
    {
        return static::where('type', 'credit')
            ->whereIn('category', self::REFUND_CATEGORIES)
            ->whereIn('status', self::SETTLED_STATUSES)
            ->whereDate('created_at', now()->toDateString())
            ->count();
    }

    public static function countFailedBankTransfersToday(): int
    {
        return static::whereIn('category', [
            'external_bank_transfer',
            'bank_transfer_failed',
            'bank_transfer_reversed',
        ])
            ->whereIn('status', ['failed', 'reversed'])
            ->whereDate('created_at', today())
            ->count();
    }

    public static function countSuccessfulBillTransactionsToday(): int
    {
        return static::where('type', 'debit')
            ->whereIn('category', self::BILL_CATEGORIES)
            ->whereIn('status', self::SETTLED_STATUSES)
            ->whereDate('created_at', now()->toDateString())
            ->count();
    }

    /**
     * Single aggregated GROUP BY query for settled NGN volume & counts by product vertical.
     *
     * @return array<int, array{key: string, label: string, icon: string, color: string, volume: string, total_count: int, today_count: int}>
     */
    public static function productVerticalsBreakdown(): array
    {
        $today = now()->toDateString();

        $rows = static::query()
            ->ngnCurrency()
            ->whereIn('status', self::SETTLED_STATUSES)
            ->selectRaw('LOWER(COALESCE(category, "")) as cat')
            ->selectRaw('COUNT(*) as total_count')
            ->selectRaw('SUM(CASE WHEN DATE(created_at) = ? THEN 1 ELSE 0 END) as today_count', [$today])
            ->selectRaw('COALESCE(SUM(amount), 0) as total_volume')
            ->groupByRaw('LOWER(COALESCE(category, ""))')
            ->get();

        $definitions = [
            'bank_transfers' => [
                'label' => 'Bank Transfers',
                'icon' => 'uil-university',
                'color' => 'primary',
                'categories' => ['external_bank_transfer'],
            ],
            'bills_vtu' => [
                'label' => 'Bills & VTU',
                'icon' => 'uil-bolt-alt',
                'color' => 'warning',
                'categories' => self::BILL_CATEGORIES,
            ],
            'wallet_funding' => [
                'label' => 'Wallet Funding',
                'icon' => 'uil-arrow-down-left',
                'color' => 'success',
                'categories' => ['deposit', 'external_bank_deposit', 'top_up', 'admin_credit'],
            ],
            'crypto_to_cash' => [
                'label' => 'Crypto to Cash',
                'icon' => 'uil-bitcoin-circle',
                'color' => 'info',
                'categories' => ['crypto_sell', 'crypto_exchange', 'crypto_to_cash', 'crypto_payout'],
            ],
            'gift_cards' => [
                'label' => 'Gift Card Sales',
                'icon' => 'uil-gift',
                'color' => 'danger',
                'categories' => ['gift_card', 'giftcard', 'gift_card_sale'],
            ],
            'in_app_transfers' => [
                'label' => 'In-App Transfers',
                'icon' => 'uil-exchange-alt',
                'color' => 'secondary',
                'categories' => ['wallet_transfer_out', 'in_app_transfer_debit'],
            ],
            'platform_fees' => [
                'label' => 'Platform Fees',
                'icon' => 'uil-receipt',
                'color' => 'dark',
                'categories' => ['charges', 'transaction_fee'],
            ],
        ];

        $result = [];
        foreach ($definitions as $key => $def) {
            $volume = '0.00';
            $totalCount = 0;
            $todayCount = 0;

            foreach ($rows as $row) {
                if (in_array($row->cat, $def['categories'], true)) {
                    $volume = bcadd($volume, (string) ($row->total_volume ?? '0'), 2);
                    $totalCount += (int) $row->total_count;
                    $todayCount += (int) $row->today_count;
                }
            }

            $result[] = [
                'key' => $key,
                'label' => $def['label'],
                'icon' => $def['icon'],
                'color' => $def['color'],
                'volume' => $volume,
                'total_count' => $totalCount,
                'today_count' => $todayCount,
            ];
        }

        return $result;
    }


    public function paystackTransaction()
    {
        return $this->hasOne(PaystackTransaction::class, 'reference', 'transaction_reference');
    }

    public function quidaxTransaction()
    {
        return $this->hasOne(QuidaxTransaction::class, 'transaction_log_id');
    }

    public function cryptoTransaction()
    {
        return $this->hasOneThrough(
            CryptoTransaction::class,
            QuidaxTransaction::class,
            'transaction_log_id',
            'quidax_transaction_id',
            'id',
            'id'
        );
    }


}
