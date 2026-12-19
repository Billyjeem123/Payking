<?php

namespace App\Helpers;

use App\Exceptions\APIException;
use App\Helpers\FraudLogger;
use App\Models\Settings;
use Carbon\Carbon;
use HttpException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use Illuminate\Support\Facades\Auth;


class Utility
{
    public static function outputData($boolean, $message, $data, $statusCode): JsonResponse
    {
        return response()->json([
            'status' => $boolean,
            'message' => $message,
            'data' => $data,
            'status_code' => $statusCode
        ], $statusCode);
    }


    public static function token($length = 6): string
    {
        return str_pad(rand(0, pow(10, $length) - 1), $length, '0', STR_PAD_LEFT);
    }


    public static function pin(int $length = 4): string
    {
        $max = pow(10, $length) - 1;
        return str_pad((string)random_int(0, $max), $length, '0', STR_PAD_LEFT);
    }


    public static function getExceptionDetails(Throwable $e): array
    {
        # Always log full exception details server-side
        Log::error('Exception occurred', [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);

        # Never expose internal file paths, SQL errors, or stack details in production
        if (!config('app.debug', false)) {
            return [];
        }

        return [
            'line' => $e->getLine(),
            'file' => $e->getFile(),
            'message' => $e->getMessage()
        ];
    }




    public static function txRef(
        ?string $payment_channel = null,
        ?string $provider = null,
        bool $usePipe = true,
        ?string $extra = null
    ): string {
        $channels = [
            'card' => 'CARD',
            'bank' => 'BANK',
            'bank-transfer' => 'BKTRF',
            'mobile-money' => 'MOBILE',
            'in-app' => 'INAPP',
            'referral' => 'REF',
            'bills' => 'BILL',
            'betting' => 'BET',
            'reverse' => 'REV',
            'virtual' => 'VIRTUAL',
            'sms' => 'SMS',
            'reward' => 'RWD',
            'esim' => 'ESIM',
        ];

        $separator = $usePipe ? '|' : '-';

        $parts = [
            config('app.name'),
            $channels[$payment_channel] ?? 'TRNX',
            substr((string) time(), -4) . Str::upper(Str::random(4)),
        ];

        if ($extra) {
            $parts[] = strtoupper($extra);
        }

        return implode($separator, $parts);
    }


    /**
     * Get app setting by key.
     */
    public static function getSetting(string $key, $default = null)
    {
        return Settings::get($key, $default);
    }

    # You can also add setSetting() if needed
    public static function setSetting(string $key, $value)
    {
        return Settings::set($key, $value);
    }

    public static function getBankLogoByCode($code)
    {
        $banks = json_decode(file_get_contents(public_path('banks.json')), true);
        foreach ($banks as $bank) {
            if ($bank['code'] === $code) {
                return $bank['logo'];
            }
        }

        return "https://nigerianbanks.xyz/logo/default-image.png";
    }


    public static function getBankLogoByName($searchName)
    {
        $banks = json_decode(file_get_contents(public_path('banks.json')), true);
        $searchName = strtolower($searchName);

        foreach ($banks as $bank) {
            $bankName = strtolower($bank['name'] ?? '');

            # Split the bank name into words and check if any match the start of the search
            $bankWords = explode(' ', $bankName);
            if (isset($bankWords[0]) && strpos($searchName, $bankWords[0]) !== false) {
                return $bank['logo'];
            }

            # Optional: check if the searchName contains the first bank word
            if (strpos($bankName, $searchName) !== false) {
                return $bank['logo'];
            }
        }

        # Default image if no match found
        return "https://nigerianbanks.xyz/logo/default-image.png";
    }


    /**
     * Get fee structure with fallback for old format
     *
     * @param string $settingType
     * @return array
     */
    public static function getFeeStructure($settingType)
    {
        $feeConfig = Settings::get($settingType);

        if (!$feeConfig) {
            return [
                'fee_type' => 'fixed',
                'fixed_fee' => 0,
                'percentage_fee' => 0,
            ];
        }

        $config = json_decode($feeConfig, true);

        # Handle old format (just a number)
        if (!is_array($config)) {
            return [
                'fee_type' => 'fixed',
                'fixed_fee' => floatval($feeConfig),
                'percentage_fee' => 0,
            ];
        }

        # Ensure all keys exist
        return [
            'fee_type' => $config['fee_type'] ?? 'fixed',
            'fixed_fee' => $config['fixed_fee'] ?? 0,
            'percentage_fee' => $config['percentage_fee'] ?? 0,
        ];
    }

    /**
     * Format fee for display
     *
     * @param string $settingType
     * @return string
     */
    public static function formatFeeDisplay($settingType)
    {
        $structure = self::getFeeStructure($settingType);

        if (!$structure) {
            return 'Not set';
        }

        $fixed = $structure['fixed_fee'];
        $percentage = $structure['percentage_fee'];

        if ($fixed > 0 && $percentage > 0) {
            return "$" . number_format($fixed, 2) . " + " . number_format($percentage, 2) . "%";
        } elseif ($fixed > 0) {
            return "$" . number_format($fixed, 2);
        } elseif ($percentage > 0) {
            return number_format($percentage, 2) . "%";
        }

        return 'Not set';
    }

    /**
     * Calculate fee based on amount and setting type
     *
     * @param float $amount
     * @param string $settingType
     * @return array
     */
    public static function calculateFee($amount, $settingType): array
    {
        $feeConfig = Settings::get($settingType);

        if (!$feeConfig) {
            return [
                'fee' => 0,
                'total' => $amount,
                'breakdown' => [
                    'fixed_fee' => 0,
                    'percentage_fee' => 0,
                    'percentage_amount' => 0,
                ]
            ];
        }

        $config = json_decode($feeConfig, true);

        # Handle old format (just a number)
        if (!is_array($config)) {
            $fixedFee = floatval($feeConfig);
            return [
                'fee' => $fixedFee,
                'total' => $amount + $fixedFee,
                'breakdown' => [
                    'fixed_fee' => $fixedFee,
                    'percentage_fee' => 0,
                    'percentage_amount' => 0,
                ]
            ];
        }

        # Calculate fees based on new format
        $fixedFee = $config['fixed_fee'] ?? 0;
        $percentageFee = $config['percentage_fee'] ?? 0;

        $percentageAmount = ($amount * $percentageFee) / 100;
        $totalFee = $fixedFee + $percentageAmount;

        return [
            'fee' => round($totalFee, 2),
            'total' => round($amount + $totalFee, 2),
            'breakdown' => [
                'fixed_fee' => round($fixedFee, 2),
                'percentage_fee' => $percentageFee,
                'percentage_amount' => round($percentageAmount, 2),
            ]
        ];
    }


    public static function calculateVirtualPrices(string|int|float $amount, string $settingKey, int $scale = 4): string
    {
        $feeConfig = Settings::get($settingKey);

        if (!$feeConfig) {
            return bcadd('0', '0', $scale);
        }

        $config = is_array($feeConfig) ? $feeConfig : json_decode((string) $feeConfig, true);

        if (!is_array($config)) {
            return is_numeric($feeConfig)
                ? bcadd((string) $feeConfig, '0', $scale)
                : bcadd('0', '0', $scale);
        }

        $amountStr     = (string) $amount;
        $fixedFee      = '0';
        $percentageFee = '0';
        $feeType       = strtolower((string) ($config['fee_type'] ?? ''));

        switch ($feeType) {
            case 'fixed_plus_percentage':
                $fixedFee      = (string) ($config['fixed_fee'] ?? '0');
                $percentageFee = (string) ($config['percentage_fee'] ?? $config['percentage'] ?? '0');
                break;

            case 'fixed':
            case 'fixed_only':
                $fixedFee = (string) ($config['fixed_fee'] ?? '0');
                break;

            case 'percentage':
            case 'percentage_only':
            case 'percentage_capped':
                $percentageFee = (string) ($config['percentage_fee'] ?? $config['percentage'] ?? '0');
                break;
        }

        $percentageAmount = bcdiv(bcmul($amountStr, $percentageFee, 8), '100', 8);
        $totalFee         = bcadd($fixedFee, $percentageAmount, $scale);

        // Optional cap support for 'percentage_capped' if 'max_fee' is configured
        if ($feeType === 'percentage_capped' && isset($config['max_fee']) && is_numeric($config['max_fee'])) {
            $maxFee = bcadd((string) $config['max_fee'], '0', $scale);
            if (bccomp($totalFee, $maxFee, $scale) === 1) {
                $totalFee = $maxFee;
            }
        }

        return $totalFee;
    }

    public static function safeDate($date, $format = 'M j, Y')
    {
        if (!$date || $date === '-' || $date === 'N/A') {
            return 'N/A';
        }

        try {
            return \Carbon\Carbon::parse($date)->format($format);
        } catch (\Exception $e) {
            return 'N/A';
        }
    }


    /**
     * Executes a wallet operation safely within a distributed lock.
     *
     * @param callable $callback
     * @param string $operationType
     * @param string $correlationId
     * @return array
     * @throws \Throwable
     */
    public static function executeWithWalletLock(callable $callback, string $operationType, string $correlationId): array
    {
        $user = Auth::user();
        if (!$user) {
            return [
                'status' => false,
                'message' => 'Unauthenticated.',
                'data' => []
            ];
        }

        #  1. Rate limiting — max 5 wallet ops per minute per user
        $rateLimitKey = "wallet_op_{$user->id}";
        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            $seconds = RateLimiter::availableIn($rateLimitKey);

            FraudLogger::log("[$operationType] Rate limit exceeded for user {$user->id}", [
                'correlation_id' => $correlationId,
                'retry_after' => $seconds,
            ]);

            return [
                'status' => false,
                'message' => "Too many requests. Please wait {$seconds} seconds before retrying.",
                'data' => []
            ];
        }

        #  2. Redis Distributed Lock Key
        $lockKey = "wallet_lock_{$user->id}";
        $lock = Cache::lock($lockKey, 30);

        FraudLogger::log("[$operationType] Attempting lock: {$lockKey}", [
            'correlation_id' => $correlationId,
        ]);

        # 4. Eager-load virtual_accounts to avoid N+1
        $user->loadMissing('virtual_accounts');
        $accountNumber = $user->virtual_accounts->first();

        if (!$accountNumber) {
            return [
                'status' => false,
                'message' => 'Your account is not yet fully set up. Please contact support.',
                'data' => []
            ];
        }

        $acquired = false;

        try {
            #  Wait up to 2 seconds to acquire the lock
            $acquired = $lock->block(2);

            #  Hit the rate limiter only after successfully acquiring lock
            RateLimiter::hit($rateLimitKey, 60);

            FraudLogger::log("[$operationType] Lock acquired for user {$user->id}", [
                'correlation_id' => $correlationId,
            ]);

            return $callback();

        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            FraudLogger::log("[$operationType] Lock timeout for user {$user->id}", [
                'correlation_id' => $correlationId,
            ]);

            throw new HttpException('Wallet is busy processing another operation. Please try again shortly.', 429);

        } catch (\Throwable $e) {
            FraudLogger::error("[$operationType] Operation failed for user {$user->id}", [
                'error' => $e->getMessage(),
                'correlation_id' => $correlationId,
                'trace' => $e->getTraceAsString(),
            ]);

            throw $e;

        } finally {
            #  Safe Release: Ensure we acquired the lock and still own it before releasing
            if ($acquired && method_exists($lock, 'release')) {
                try {
                    $lock->release();
                    FraudLogger::log("[$operationType] Lock released for user {$user->id}", [
                        'correlation_id' => $correlationId,
                    ]);
                } catch (\Throwable $releaseEx) {
                    #  Prevent lock release exceptions from suppressing primary operation errors
                    FraudLogger::error("[$operationType] Failed to release lock for user {$user->id}", [
                        'error' => $releaseEx->getMessage(),
                        'correlation_id' => $correlationId,
                    ]);
                }
            }
        }

    }




    public static function ensureIsNotRateLimited()
    {
        $user = Auth::user();

        if (!$user) {
            return;
        }

        $key = 'transfer-attempt:' . $user->id;

        $maxAttempts = 2;   # max transfers
        $decaySeconds = 60;  # per minute

        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($key);

            return response()->json([
                'status' => false,
                'message' => "Too many transfer attempts. Please try again in {$seconds} seconds.",
                'data' => [
                    'retry_after' => $seconds
                ]
            ], 429);
        }

        # Record the attempt
        RateLimiter::hit($key, $decaySeconds);
    }

    public static function formatPhone($phone)
    {
        # Remove spaces, dashes, etc.
        $phone = preg_replace('/\D/', '', $phone);

        # If number starts with 0, remove it
        if (str_starts_with($phone, '0')) {
            $phone = substr($phone, 1);
        }

        # If number does not already start with 234, prepend it
        if (!str_starts_with($phone, '234')) {
            $phone = '234' . $phone;
        }

        return $phone;
    }

    public static function externalReference(string $prefix = 'SUBACC'): string
    {
        $date = Carbon::now()->format('Ymd');
        $sequence = str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        return "{$prefix}-{$date}-{$sequence}";
    }


    /**
     * Buy Rate: Used when a user is converting NGN to USD (Top-up/Funding)
     * Logic: Market Rate + Markup (Whole number)
     */
    public static function getAppBuyRate(): string
    {
        $baseRate = (string) self::getConversionRate();
        $markup   = (string) Settings::get('buy_rate_markup', 0);

        $markupAmount = bcdiv(
            bcmul($baseRate, $markup, 12),
            '100',
            12
        );

        return bcadd($baseRate, $markupAmount, 0);
    }

    /**
     * Sell Rate: Used when a user is converting USD back to NGN (Withdrawal/Payout)
     * Logic: Market Rate - Markup
     */
    public static function getAppSellRate(): string
    {
        $baseRate = (string) self::getStrowalletSellRate();
        $markup = (string) Settings::get('sell_rate_markup', 0);

        $markupAmount = bcdiv(
            bcmul($baseRate, $markup, 12),
            '100',
            12
        );

        return bcsub($baseRate, $markupAmount, 0);
    }

   # This fetches strollwallet Actual market rate and buy rate Rate
    public static function getConversionRate(): string
    {
        return Cache::remember('strowallet_base_rate_ngn_usd_', 60, function () {
            try {
                $response = Http::timeout(15)->get(
                    'https://strowallet.com/api/exchange-rate/NGN/USD/'
                );

                if ($response->successful()) {
                    $rate = data_get($response->json(), 'rate');

                    if (is_numeric($rate)) {
                        return number_format((float) $rate, 8, '.', '');
                    }
                }

                return '1400.00000000';

            } catch (\Throwable $e) {
                VirtualLogger::error('Strowallet API failed: ' . $e->getMessage());

                return '1400.00000000';
            }
        });
    }


//This fetches strollwallet Sell Rate
    public static function getStrowalletSellRate(): string
    {
        return Cache::remember('strowallet_base_rate_sell_usd_ngn_', 60, function () {
            try {
                $response = Http::timeout(10)->get(
                    'https://strowallet.com/api/exchange-rate/USD/NGN/'
                );

                if ($response->successful()) {
                    $rate = data_get($response->json(), 'rate');

                    if (is_numeric($rate) && $rate > 0) {
                        return bcadd((string) $rate, '0', 8);
                    }
                }

                return bcadd(
                    (string) Settings::get('last_known_market_rate', '1450'),
                    '0',
                    8
                );

            } catch (\Throwable $e) {
                VirtualLogger::error(
                    'Strowallet API Error: ' . $e->getMessage()
                );

                return bcadd(
                    (string) Settings::get('last_known_market_rate', '1450'),
                    '0',
                    8
                );
            }
        });
    }


    /**
     * Retrieve the image URL for a given currency/service ID from config/crypto.php.
     *
     * @param string $serviceId Symbol or service ID (e.g., 'btc', 'usdt', 'ngn')
     * @param string|null $default Optional fallback URL if coin is not found
     * @return string|null
     */
    public static function getCryptoIcon(string $serviceId, ?string $default = null): ?string
    {
        $target = strtolower(trim($serviceId));

        // Search inside 'wallets' array
        $wallets = config('crypto.wallets', []);
        foreach ($wallets as $wallet) {
            if (strtolower($wallet['serviceID'] ?? '') === $target) {
                return $wallet['img'] ?? $default;
            }
        }

        // Search inside 'fiat' array
        $fiats = config('crypto.fiat', []);
        foreach ($fiats as $fiat) {
            if (strtolower($fiat['serviceID'] ?? '') === $target) {
                return $fiat['img'] ?? $default;
            }
        }

        // Fallback icons for additional supported coins (e.g. Breet / Quidax assets not listed in config/crypto.php)
        $fallbackIcons = [
            'ltc'   => 'https://assets.coingecko.com/coins/images/2/large/litecoin.png',
            'bch'   => 'https://assets.coingecko.com/coins/images/780/large/bitcoin-cash-circle.png',
            'ton'   => 'https://assets.coingecko.com/coins/images/17980/large/ton_symbol.png',
            'xrp'   => 'https://assets.coingecko.com/coins/images/44/large/xrp-symbol-white-128.png',
            'avax'  => 'https://assets.coingecko.com/coins/images/12559/large/Avalanche_Circle_RedWhite_Trans.png',
            'pyusd' => 'https://assets.coingecko.com/coins/images/31212/large/PYUSD_Logo_%282%29.png',
            'matic' => 'https://assets.coingecko.com/coins/images/4713/large/polygon.png',
            'pol'   => 'https://assets.coingecko.com/coins/images/4713/large/polygon.png',
        ];

        return $fallbackIcons[$target] ?? $default;
    }

    /**
     * Return the ReonCash app logo URL (Cloudinary) for in-app wallet settlements and platform charges.
     */
    public static function getAppLogo(): string
    {
        return (string) env(
            'APP_LOGO_URL',
            'https://res.cloudinary.com/shwoecbt/image/upload/v1795950822/images/1795950183_duxWi5VRv3.png'
        );
    }

    /**
     * Return the card scheme brand logo URL (Verve, AfriGo, Visa, Mastercard) for card transactions.
     */
    public static function getCardBrandLogo(?string $brand): string
    {
        $key = strtolower(trim((string) $brand));

        return match ($key) {
            'verve'      => (string) env('VERVE_CARD_LOGO_URL', 'https://res.cloudinary.com/shwoecbt/image/upload/v1797441435/images/1797441434_W56C9eTsLx.png'),
            'afrigo'     => (string) env('AFRIGO_CARD_LOGO_URL', 'https://res.cloudinary.com/shwoecbt/image/upload/v1797441501/images/1797441500_AxfHpoQAkl.png'),
            'visa'       => (string) env('VISA_CARD_LOGO_URL', 'https://res.cloudinary.com/shwoecbt/image/upload/v1797441562/images/1797441562_w2lHs0cDM0.jpg'),
            'mastercard' => (string) env('MASTERCARD_CARD_LOGO_URL', 'https://res.cloudinary.com/shwoecbt/image/upload/v1797441603/images/1797441603_gnXxymUx9J.png'),
            default      => self::getAppLogo(),
        };
    }

    /**
     * Resolve a Nigerian bank logo by bank code first, then by bank name, with safe fallback.
     */
    public static function getBankLogo(?string $bankCode = null, ?string $bankName = null): string
    {
        $default = 'https://nigerianbanks.xyz/logo/default-image.png';
        $banksPath = public_path('banks.json');

        if (!is_file($banksPath)) {
            return $default;
        }

        $banks = json_decode((string) file_get_contents($banksPath), true);
        if (!is_array($banks)) {
            return $default;
        }

        $code = trim((string) $bankCode);
        if ($code !== '') {
            foreach ($banks as $bank) {
                if ((string) ($bank['code'] ?? '') === $code && !empty($bank['logo'])) {
                    return (string) $bank['logo'];
                }
            }
        }

        $name = strtolower(trim((string) $bankName));
        if ($name !== '') {
            foreach ($banks as $bank) {
                $candidate = strtolower(trim((string) ($bank['name'] ?? '')));
                if ($candidate === '' || empty($bank['logo'])) {
                    continue;
                }
                if ($candidate === $name || str_contains($candidate, $name) || str_contains($name, $candidate)) {
                    return (string) $bank['logo'];
                }
            }
        }

        return $default;
    }

    /**
     * Format a crypto decimal cleanly for admin/UI display:
     * - Strips redundant trailing zeros (e.g. 3.00000000 -> "3", 11.88310000 -> "11.8831")
     * - Preserves up to $maxDecimals significant decimal digits (never truncates small BTC/ETH values)
     * - Adds thousands separators to the integer part (e.g. 15000.5 -> "15,000.5")
     */
    public static function formatCrypto(mixed $value, int $maxDecimals = 8): string
    {
        if ($value === null || $value === '') {
            return '0';
        }

        $str = is_float($value)
            ? number_format($value, $maxDecimals, '.', '')
            : trim((string) $value);

        if ($str === '' || !is_numeric($str)) {
            return (string) $value;
        }

        $negative = str_starts_with($str, '-');
        $abs      = ltrim($str, '+-');
        $scaled   = bcadd($abs, '0', $maxDecimals);

        [$intPart, $decPart] = array_pad(explode('.', $scaled, 2), 2, '');
        $decPart = rtrim($decPart, '0');

        $formattedInt = number_format((float) $intPart, 0, '.', ',');
        $result       = $decPart !== '' ? "{$formattedInt}.{$decPart}" : $formattedInt;

        if ($result === '0') {
            return '0';
        }

        return $negative ? "-{$result}" : $result;
    }

}
