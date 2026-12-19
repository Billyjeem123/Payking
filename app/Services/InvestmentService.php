<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\InvestmentPlan;
use App\Models\InvestmentTransaction;
use App\Models\InvestmentWallet;
use App\Models\User;
use App\Models\UserInvestment;
use App\Models\TransactionLog;
use App\Models\Wallet;
use App\Helpers\Utility;
use App\Notifications\FraudDetectionNotification;
use App\Notifications\NewInvestmentSubscriptionNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class InvestmentService
{

    /**
     * Get user portfolio summary, wallet balances, and active subscriptions (Optimized)
     */
    public function getUserPortfolioOverview(int $userId): array
    {
        $invWallet = InvestmentWallet::getForUser($userId, 'NGN');

        $activeInvestments = UserInvestment::where('user_id', $userId)
            ->whereIn('status', ['active', 'ongoing', 'processing'])
            ->with('plan:id,name') // Only select plan ID and name
            ->latest()
            ->get()
            ->map(function ($inv) {
                return [
                    'reference'             => $inv->reference,
                    'plan_name'             => $inv->plan->name ?? 'N/A',
                    'amount'                => (float) $inv->amount,
                    'roi_percentage'        => (float) $inv->roi_percentage,
                    'expected_roi_amount'   => (float) $inv->expected_roi_amount,
                    'expected_total_return' => (float) $inv->expected_total_return,
                    'maturity_date'         => $inv->maturity_date ? $inv->maturity_date->format('Y-m-d H:i') : null,
                    'status'                => $inv->status,
                ];
            });

        $recentActivities = InvestmentTransaction::where('user_id', $userId)
            ->where('investment_wallet_id', $invWallet->id)
            ->latest()
            ->take(5)
            ->get()
            ->map(function ($tx) {
                return [
                    'reference'   => $tx->transaction_reference,
                    'type'        => $tx->type,
                    'category'    => $tx->category,
                    'amount'      => (float) $tx->amount,
                    'description' => $tx->description,
                    'created_at'  => $tx->created_at ? $tx->created_at->format('Y-m-d H:i') : null,
                ];
            });

        $totalPortfolioBalance = (float) ($invWallet->balance + $invWallet->locked_balance);

        return [
            'portfolio_summary' => [
                'total_portfolio_balance'   => $totalPortfolioBalance,
                'available_wallet_balance'  => (float) $invWallet->balance,
                'locked_investment_capital' => (float) $invWallet->locked_balance,
                'total_roi_earned'          => (float) $invWallet->total_roi_earned,
                'total_invested'            => 0.00
            ],
            'active_investments' => $activeInvestments,
            'recent_activities'  => $recentActivities,
        ];
    }

    /**
     * Get active plans
     */
    public function getAvailablePlans()
    {
        return InvestmentPlan::where('status', 'active')->latest()->get();
    }

    /**
     * Get single plan details
     */
    public function getPlanById(int $planId)
    {
        return InvestmentPlan::where('status', 'active')->findOrFail($planId);
    }

    /**
     * Get user investment history with optional status filter
     */

    public function getUserInvestments(int $userId, ?string $status = null)
    {
        $query = UserInvestment::where('user_id', $userId)
            ->with('plan')
            ->latest();

      #  Include 'ongoing' and 'processing' in the filter options
        $validStatuses = ['pending', 'processing', 'active', 'ongoing', 'due', 'matured', 'cancelled', 'rejected'];

        if ($status && in_array($status, $validStatuses)) {
            $query->where('status', $status);
        }

        return $query->paginate(15);
    }

    /**
     * Get detailed single user investment record
     */
    public function getUserInvestmentDetails1(int $userId, int $investmentId)
    {
        return UserInvestment::where('user_id', $userId)->with('plan')->findOrFail($investmentId);
    }


    /**
     * Get detailed single user investment record with related wallet transactions
     */
    public function getUserInvestmentDetails(int $userId, int $investmentId)
    {
        return UserInvestment::where('user_id', $userId)
            ->where('id', $investmentId)
            ->with([
                'plan',
              #  Load transactions logged specifically for this investment contract
                'investmentTransactions' => function ($query) {
                    $query->latest();
                }
            ])
            ->firstOrFail();
    }

    /**
     * Process subscription using Wallet Lock and pessimistic DB Transaction
     * @throws \Throwable
     */


    public function processSubscription(object $user, int $planId, float $amount, string $correlationId): array
    {
        $plan = InvestmentPlan::where('status', 'active')->findOrFail($planId);
        $charges = 0.00;

        return Utility::executeWithWalletLock(
            function () use ($user, $plan, $amount, $charges, $correlationId) {
                return DB::transaction(function () use ($user, $plan, $amount, $charges, $correlationId) {

                    # 1. Check if user already has an active or pending subscription on this plan
                    $existingActiveInvestment = UserInvestment::where('user_id', $user->id)
                        ->where('investment_plan_id', $plan->id)
                        ->whereIn('status', ['pending', 'ongoing', 'active', 'processing'])
                        ->exists();

                    if ($existingActiveInvestment) {
                        return [
                            'success' => false,
                            'message' => "You already have an active or pending subscription on the {$plan->name} plan.",
                            'data'    => []
                        ];
                    }

                    # 2. Lock user's NGN Main Wallet
                    $wallet = Wallet::where('user_id', $user->id)
                        ->where('currency', 'NGN')
                        ->lockForUpdate()
                        ->first();

                    if (!$wallet) {
                        return [
                            'success' => false,
                            'message' => 'NGN Wallet not found for this account.',
                            'data'    => []
                        ];
                    }

                    if ($wallet->amount < $amount) {
                        return [
                            'success' => false,
                            'message' => 'Insufficient wallet balance to perform this investment.',
                            'data'    => []
                        ];
                    }

                    # 3. Lock user's Dedicated Investment Wallet
                    $invWallet = InvestmentWallet::getForUser($user->id, 'NGN');
                    $invWallet = InvestmentWallet::where('id', $invWallet->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $balanceBefore = (float) $wallet->amount;
                    $balanceAfter  = $balanceBefore - $amount;

                    # 4. Debit Main Wallet & Credit Investment Wallet's locked_balance
                    $wallet->amount = $balanceAfter;
                    $wallet->save();

                    $invWalletBefore = (float) $invWallet->locked_balance;
                    $invWallet->locked_balance += $amount;
                    $invWallet->save();

                    $reference   = 'INV-' . strtoupper(Str::random(10));
                    $roiAmount   = ($amount * $plan->roi_percentage) / 100;
                    $totalReturn = $amount + $roiAmount;

                    # 5. Create TransactionLog record (Main Ledger Debit)
                    TransactionLog::create([
                        'user_id'               => $user->id,
                        'wallet_id'             => $wallet->id,
                        'type'                  => 'debit',
                        'category'              => 'investment_subscription',
                        'amount'                => $amount,
                        'charges'               => $charges,
                        'transaction_reference' => $reference,
                        'service_type'          => 'investment-subscription',
                        'amount_before'         => $balanceBefore,
                        'amount_after'          => $balanceAfter,
                        'status'                => 'successful',
                        'provider'              => 'manual',
                        'channel'               => 'api',
                        'currency'              => 'NGN',
                        'idempotency_key'       => $correlationId,
                        'image'                 => url('assets/images/investment_icon.png'),
                        'description'           => "Investment subscription for {$plan->name}",
                        'provider_response'     => [],
                        'payload'               => [
                            'plan_id'               => $plan->id,
                            'plan_name'             => $plan->name,
                            'roi_percentage'        => $plan->roi_percentage,
                            'expected_roi'          => $roiAmount,
                            'expected_total_return' => $totalReturn,
                            'duration_days'         => $plan->max_duration_days,
                            'amount'                => $amount,
                            'reference'             => $reference,
                        ],
                    ]);

                    # 6. Create InvestmentTransaction record (Investment Ledger Capital Lock)
                    InvestmentTransaction::create([
                        'user_id'               => $user->id,
                        'investment_wallet_id' => $invWallet->id,
                        'user_investment_id'   => null,
                        'type'                  => 'credit',
                        'category'              => 'capital_lock',
                        'amount'                => $amount,
                        'amount_before'         => $invWalletBefore,
                        'amount_after'          => $invWallet->locked_balance,
                        'transaction_reference' => $reference . '-INV',
                        'description'           => "Capital locked for {$plan->name} subscription",
                        'payload'               => [
                            'plan_id'   => $plan->id,
                            'reference' => $reference,
                        ],
                    ]);

                    # 7. Create User Investment record
                    $investment = UserInvestment::create([
                        'reference'             => $reference,
                        'user_id'               => $user->id,
                        'investment_plan_id'    => $plan->id,
                        'amount'                => $amount,
                        'roi_percentage'        => $plan->roi_percentage,
                        'expected_roi_amount'   => $roiAmount,
                        'expected_total_return' => $totalReturn,
                        'duration_days'         => $plan->max_duration_days,
                        'subscribed_at'         => now(),
                        'status'                => 'pending',
                    ]);

                    # 8. Notify Admins
                    $this->notifyAdminsOnSubscription($user, $investment);

                    return [
                        'success' => true,
                        'message' => 'Investment request submitted successfully. Awaiting admin approval.',
                        'data'    => [
                            'reference'             => $reference,
                            'investment_id'         => $investment->id,
                            'plan_name'             => $plan->name,
                            'amount_invested'       => $amount,
                            'expected_roi_amount'   => $roiAmount,
                            'expected_total_return' => $totalReturn,
                            'status'                => 'pending',
                        ]
                    ];
                });
            },
            'investment-subscription',
            $correlationId
        );
    }


    /**
     * Send notifications to admins using Laravel Notification system
     */
    private function notifyAdminsOnSubscription(User $user, UserInvestment $investment): void
    {
        try {
         #  Get all active admins/super admins
            $admins = Admin::getSuperAdmin();

            if ($admins->count() > 0) {
                Notification::send($admins, new NewInvestmentSubscriptionNotification($user, $investment));
            } else {
                Log::warning("No active admins found to notify about new investment subscription for user: {$user->id}");
            }
        } catch (\Exception $e) {
            Log::error("Failed to send investment subscription notification: " . $e->getMessage());
        }
    }



    /**
     * Transfer unlocked funds from Investment Wallet to Main Wallet
     */
    public function withdrawToMainWallet(object $user, float $amount, string $correlationId): array
    {
        return Utility::executeWithWalletLock(function () use ($user, $amount, $correlationId) {
            return DB::transaction(function () use ($user, $amount, $correlationId) {

                # 1. Get and lock the dedicated Investment Wallet
                $invWallet = InvestmentWallet::getForUser($user->id, 'NGN');
                $invWallet = InvestmentWallet::where('id', $invWallet->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                # Check if user has sufficient UNLOCKED balance
                if ($invWallet->balance < $amount) {
                    return [
                        'success' => false,
                        'message' => 'Insufficient available investment balance for this withdrawal.',
                        'data'    => [
                            'available_balance' => (float) $invWallet->balance,
                            'requested_amount'  => $amount,
                        ]
                    ];
                }

                # 2. Lock user's NGN Main Wallet
                $mainWallet = Wallet::where('user_id', $user->id)
                    ->where('currency', 'NGN')
                    ->lockForUpdate()
                    ->firstOrFail();

                $invWalletBefore  = (float) $invWallet->balance;
                $mainWalletBefore = (float) $mainWallet->amount;

                # 3. Move Funds: Debit Investment Wallet -> Credit Main Wallet
                $invWallet->balance  -= $amount;
                $invWallet->save();

                $mainWallet->amount  += $amount;
                $mainWallet->save();

                $reference = 'WTR-' . strtoupper(Str::random(10));

                # 4. Log in INVESTMENT TRANSACTIONS (Investment Ledger Debit)
                InvestmentTransaction::create([
                    'user_id'               => $user->id,
                    'investment_wallet_id' => $invWallet->id,
                    'user_investment_id'   => null,
                    'type'                  => 'debit',
                    'category'              => 'withdrawal_to_main',
                    'amount'                => $amount,
                    'amount_before'         => $invWalletBefore,
                    'amount_after'          => $invWallet->balance,
                    'transaction_reference' => $reference . '-INV',
                    'description'           => "Withdrawal of unlocked yield/capital to Main Wallet",
                    'payload'               => [
                        'main_wallet_id' => $mainWallet->id,
                        'reference'      => $reference,
                    ],
                ]);

                # 5. Log in TRANSACTION LOGS (Main Ledger Credit)
                TransactionLog::create([
                    'user_id'               => $user->id,
                    'wallet_id'             => $mainWallet->id,
                    'type'                  => 'credit',
                    'category'              => 'investment_withdrawal',
                    'amount'                => $amount,
                    'charges'               => 0.00,
                    'transaction_reference' => $reference . '-MAIN',
                    'service_type'          => 'investment-wallet-withdrawal',
                    'amount_before'         => $mainWalletBefore,
                    'amount_after'          => $mainWallet->amount,
                    'status'                => 'successful',
                    'provider'              => 'manual',
                    'channel'               => 'api',
                    'currency'              => 'NGN',
                    'idempotency_key'       => $correlationId,
                    'image'                 => "🏦",
                    'description'           => "Payout transfer received from Investment Wallet",
                    'provider_response'     => [],
                    'payload'               => [
                        'investment_wallet_id' => $invWallet->id,
                        'reference'            => $reference,
                    ],
                ]);

                return [
                    'success' => true,
                    'message' => 'Successfully transferred ₦' . number_format($amount, 2) . ' to your Main Wallet.',
                    'data'    => [
                        'reference'                 => $reference,
                        'transferred_amount'        => $amount,
                        'investment_wallet_balance' => (float) $invWallet->balance,
                        'main_wallet_balance'       => (float) $mainWallet->amount,
                    ]
                ];
            });
        }, 'investment-wallet-withdrawal', $correlationId);
    }

    /**
     * Transfer unlocked funds from Investment Wallet to Main Wallet and mark contract as matured.
     */
    public function withdrawToMainWallet0(object $user, float $amount, string $correlationId, ?int $investmentId = null): array
    {
        return Utility::executeWithWalletLock(function () use ($user, $amount, $correlationId, $investmentId) {
            return DB::transaction(function () use ($user, $amount, $correlationId, $investmentId) {

                # 0. Optional: Validate and lock the specific User Investment contract if ID provided
                $investment = null;
                if ($investmentId) {
                    $investment = UserInvestment::where('user_id', $user->id)
                        ->where('id', $investmentId)
                        ->whereIn('status', ['active', 'ongoing', 'due'])
                        ->lockForUpdate()
                        ->first();

                    if (!$investment) {
                        return [
                            'success' => false,
                            'message' => 'Investment contract not found or not eligible for payout withdrawal.',
                            'data'    => []
                        ];
                    }
                }

                # 1. Get and lock the dedicated Investment Wallet
                $invWallet = InvestmentWallet::getForUser($user->id, 'NGN');
                $invWallet = InvestmentWallet::where('id', $invWallet->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                # Check if user has sufficient UNLOCKED balance
                if (bccomp((string)$invWallet->balance, (string)$amount, 2) < 0) {
                    return [
                        'success' => false,
                        'message' => 'Insufficient available investment balance for this withdrawal.',
                        'data'    => [
                            'available_balance' => (float) $invWallet->balance,
                            'requested_amount'  => $amount,
                        ]
                    ];
                }

                # 2. Lock user's NGN Main Wallet
                $mainWallet = Wallet::where('user_id', $user->id)
                    ->where('currency', 'NGN')
                    ->lockForUpdate()
                    ->firstOrFail();

                $invWalletBefore  = (float) $invWallet->balance;
                $mainWalletBefore = (float) $mainWallet->amount;

                # 3. Move Funds using BCMath precision: Debit Investment Wallet -> Credit Main Wallet
                $invWallet->balance = bcsub((string)$invWallet->balance, (string)$amount, 2);
                $invWallet->save();

                $mainWallet->amount = bcadd((string)$mainWallet->amount, (string)$amount, 2);
                $mainWallet->save();

                # 4. Mark the User Investment as matured if present
                if ($investment) {
                    $investment->update([
                        'status'      => 'matured',
                        'matured_at'  => now(),
                    ]);
                }

                $reference = 'WTR-' . strtoupper(Str::random(10));

                # 5. Log in INVESTMENT TRANSACTIONS (Investment Ledger Debit)
                InvestmentTransaction::create([
                    'user_id'               => $user->id,
                    'investment_wallet_id' => $invWallet->id,
                    'user_investment_id'   => $investment?->id,
                    'type'                  => 'debit',
                    'category'              => 'withdrawal_to_main',
                    'amount'                => $amount,
                    'amount_before'         => $invWalletBefore,
                    'amount_after'          => (float) $invWallet->balance,
                    'transaction_reference' => $reference . '-INV',
                    'description'           => "Withdrawal of unlocked yield/capital to Main Wallet",
                    'payload'               => [
                        'main_wallet_id' => $mainWallet->id,
                        'investment_id'  => $investment?->id,
                        'reference'      => $reference,
                    ],
                ]);

                # 6. Log in TRANSACTION LOGS (Main Ledger Credit)
                TransactionLog::create([
                    'user_id'               => $user->id,
                    'wallet_id'             => $mainWallet->id,
                    'type'                  => 'credit',
                    'category'              => 'investment_withdrawal',
                    'amount'                => $amount,
                    'charges'               => 0.00,
                    'transaction_reference' => $reference . '-MAIN',
                    'service_type'          => 'investment-wallet-withdrawal',
                    'amount_before'         => $mainWalletBefore,
                    'amount_after'          => (float) $mainWallet->amount,
                    'status'                => 'successful',
                    'provider'              => 'manual',
                    'channel'               => 'api',
                    'currency'              => 'NGN',
                    'idempotency_key'       => $correlationId,
                    'image'                 => url('assets/images/investment_icon.png'),
                    'description'           => "Payout transfer received from Investment Wallet",
                    'provider_response'     => [],
                    'payload'               => [
                        'investment_wallet_id' => $invWallet->id,
                        'investment_id'        => $investment?->id,
                        'reference'            => $reference,
                    ],
                ]);

                return [
                    'success' => true,
                    'message' => 'Successfully transferred ₦' . number_format($amount, 2) . ' to your Main Wallet.',
                    'data'    => [
                        'reference'                 => $reference,
                        'transferred_amount'        => $amount,
                        'investment_id'             => $investment?->id,
                        'investment_status'         => $investment?->status ?? 'N/A',
                        'investment_wallet_balance' => (float) $invWallet->balance,
                        'main_wallet_balance'       => (float) $mainWallet->amount,
                    ]
                ];
            });
        }, 'investment-wallet-withdrawal', $correlationId);
    }
}
