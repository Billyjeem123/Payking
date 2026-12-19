<?php

namespace App\Http\Controllers\v1\Admin;

use App\Helpers\Utility;
use App\Http\Controllers\Controller;
use App\Models\InvestmentTransaction;
use App\Models\InvestmentWallet;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\UserInvestment;
use App\Models\Wallet;
use App\Notifications\InvestmentPayoutNotification;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvestmentPayoutController extends Controller
{
    public function payoutPage()
    {
        $today = Carbon::today();

        $stats = [
            'total_payout_today' => TransactionLog::where('category', 'investment_payout')
                ->where('created_at', '>=', $today)
                ->sum('amount'),
            'total_payout_all_time' => TransactionLog::where('category', 'investment_payout')
                ->sum('amount'),
            'pending_due_count' => UserInvestment::whereIn('status', ['due', 'active'])
                ->whereNotNull('maturity_date')
                ->where('maturity_date', '<=', now())
                ->count(),
            'active_investments_count' => UserInvestment::where('status', 'active')->count(),
            'users' => User::with(['wallet', 'investments' => function($q) {
                $q->whereIn('status', ['active', 'due'])->with('plan');
            }])->get(),
        ];

        return view('dashboard.investments.investment-payout', compact('stats'));
    }

    /**
     * @throws \Throwable
     */
    public function processPayout(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'investment_id' => 'required|exists:user_investments,id',
            'description' => 'nullable|string|max:255',
            'send_notification' => 'nullable|boolean',
        ]);

        $investment = UserInvestment::where('id', $validated['investment_id'])
            ->where('user_id', $validated['user_id'])
            ->whereIn('status', ['active', 'due'])
            ->firstOrFail();

        if ($investment->maturity_date && $investment->maturity_date->isFuture()) {
            return redirect()->back()->with(
                'error',
                'Cannot process payout yet. This investment matures on ' . $investment->maturity_date->format('Y-m-d H:i')
            );
        }

        try {
            DB::transaction(function () use ($investment, $validated, $request) {

                # 1. Lock User's Dedicated Investment Wallet
                $invWallet = InvestmentWallet::getForUser($investment->user_id, 'NGN');
                $invWallet = InvestmentWallet::where('id', $invWallet->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $totalPayout = (float) $investment->expected_total_return;
                $capital     = (float) $investment->amount;
                $roi         = (float) $investment->expected_roi_amount;

                $balanceBefore = (float) $invWallet->balance;
                $balanceAfter  = $balanceBefore + $totalPayout;

                # 2. Adjust Investment Wallet Balances
                # - Unlock capital from active running investments
                $invWallet->locked_balance   = max(0, $invWallet->locked_balance - $capital);
                # - Credit total return (Capital + ROI) into available balance
                $invWallet->balance          = $balanceAfter;
                # - Track total cumulative yield
                $invWallet->total_roi_earned += $roi;
                $invWallet->save();

                $reference = 'MAT-' . strtoupper(Str::random(10));

                # 3. Log Audit in Investment Transactions (Investment Ledger)
                InvestmentTransaction::create([
                    'user_id'               => $investment->user_id,
                    'investment_wallet_id' => $invWallet->id,
                    'user_investment_id'   => $investment->id,
                    'type'                  => 'credit',
                    'category'              => 'maturity_payout',
                    'amount'                => $totalPayout,
                    'amount_before'         => $balanceBefore,
                    'amount_after'          => $balanceAfter,
                    'transaction_reference' => $reference,
                    'description'           => $validated['description'] ?? "Maturity payout (Capital + ROI) credited for ref: {$investment->reference}",
                    'payload'               => [
                        'investment_id'        => $investment->id,
                        'investment_reference' => $investment->reference,
                        'capital'              => $capital,
                        'roi_amount'           => $roi,
                        'total_payout'         => $totalPayout,
                    ],
                ]);

                # 4. Mark Investment Matured
                $investment->update([
                    'status'       => 'matured',
                    'completed_at' => Carbon::now(),
                    'admin_notes'  => $validated['description'] ?? 'Maturity payout processed manually by admin to Investment Wallet.',
                ]);

                # 5. Notify User
                if ($request->has('send_notification') && $investment->user) {
                    $investment->load(['user', 'plan']);
                    $investment->user->notify(new InvestmentPayoutNotification($investment, $reference));
                }
            });

            return redirect()->back()->with(
                'success',
                "Payout of ₦" . number_format($investment->expected_total_return, 2) . " credited to user Investment Wallet successfully."
            );

        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Failed to process payout: ' . $e->getMessage());
        }
    }
}
