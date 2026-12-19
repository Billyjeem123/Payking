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
use App\Notifications\InvestmentApprovedNotification;
use App\Notifications\InvestmentPayoutNotification;
use App\Notifications\InvestmentRejectedNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InvestmentController extends Controller
{
    public function dashboard()
    {
        $stats = [
            'total_investments' => UserInvestment::count(),
            'total_amount_invested' => UserInvestment::whereIn('status', ['active', 'matured'])->sum('amount'),
            'pending_count' => UserInvestment::where('status', 'pending')->count(),
            'active_count' => UserInvestment::where('status', 'active')->count(),
            'matured_count' => UserInvestment::where('status', 'matured')->count(),
            'cancelled_count' => UserInvestment::where('status', 'cancelled')->count(),
            'total_expected_roi' => UserInvestment::whereIn('status', ['active', 'matured'])->sum('expected_roi_amount'),
        ];

        return view('dashboard.investments.dashboard', compact('stats'));
    }

    public function index() { return view('dashboard.investments.history', ['filter' => 'all', 'title' => 'All Investments']); }
    public function pending() { return view('dashboard.investments.index', ['filter' => 'pending', 'title' => 'Pending Investment Approvals']); }
    public function active() { return view('dashboard.investments.index', ['filter' => 'active', 'title' => 'Active Investments']); }
    public function matured() { return view('dashboard.investments.index', ['filter' => 'matured', 'title' => 'Matured Investments']); }
    public function cancelled() { return view('dashboard.investments.index', ['filter' => 'cancelled', 'title' => 'Cancelled Investments']); }

    public function data(Request $request)
    {
        $query = UserInvestment::with(['user', 'plan'])->latest();

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        return datatables()->of($query)
            ->addIndexColumn()
            ->editColumn('user', fn($row) => $row->user ? $row->user->name . '<br><small class="text-muted">' . $row->user->email . '</small>' : 'N/A')
            ->editColumn('plan', fn($row) => $row->plan ? $row->plan->name : 'N/A')
            ->editColumn('amount', fn($row) => '₦' . number_format($row->amount, 2))
            ->editColumn('expected_total_return', fn($row) => '₦' . number_format($row->expected_total_return, 2))
            ->editColumn('status', function ($row) {
                $badges = [
                    'pending' => '<span class="badge bg-warning text-dark">Pending</span>',
                    'active' => '<span class="badge bg-info">Active</span>',
                    'matured' => '<span class="badge bg-success">Matured</span>',
                    'cancelled' => '<span class="badge bg-danger">Cancelled</span>',
                ];
                return $badges[$row->status] ?? $row->status;
            })
            ->editColumn('created_at', fn($row) => $row->created_at->format('Y-m-d H:i'))
            ->addColumn('action', function ($row) {
                return '<a href="' . route('admin.investments.show', $row->id) . '" class="btn btn-sm btn-dark">View Details</a>';
            })
            ->rawColumns(['user', 'status', 'action'])
            ->make(true);
    }

    public function show($id)
    {
        $investment = UserInvestment::with(['user', 'plan'])->findOrFail($id);
        return view('dashboard.investments.show', compact('investment'));
    }


    public function approve(Request $request, $id)
    {
        try {
            DB::transaction(function () use ($id, $request) {
                $investment = UserInvestment::where('id', $id)
                    ->where('status', 'pending')
                    ->lockForUpdate()
                    ->firstOrFail();

                $startDate = Carbon::now();
                $maturityDate = Carbon::now()->addDays($investment->duration_days);

               #  Update investment status to active
                $investment->update([
                    'status' => 'active',
                    'start_date' => $startDate,
                    'maturity_date' => $maturityDate,
                    'admin_notes' => $request->input('notes', 'Investment approved by dashboard.'),
                ]);

               #  Link existing subscription investment transaction to active investment
                InvestmentTransaction::where('transaction_reference', $investment->reference . '-INV')
                    ->update(['user_investment_id' => $investment->id]);

                $investment->load(['user', 'plan']);

                if ($investment->user) {
                    $investment->user->notify(new InvestmentApprovedNotification($investment));
                }
            });

            return redirect()->back()->with('success', 'Investment approved, activated, and user notified.');

        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Failed to approve investment: ' . $e->getMessage());
        }
    }


    public function reject(Request $request, $id)
    {
        $investment = UserInvestment::where('id', $id)
            ->where('status', 'pending')
            ->firstOrFail();

        $correlationId = 'REF-INV-' . $investment->id . '-' . Str::ulid();

        $response = Utility::executeWithWalletLock(function () use ($investment, $request) {
            return DB::transaction(function () use ($investment, $request) {

               #  1. Lock Main Wallet
                $wallet = Wallet::where('user_id', $investment->user_id)
                    ->where('currency', 'NGN')
                    ->lockForUpdate()
                    ->firstOrFail();

               #  2. Lock Investment Wallet
                $invWallet = InvestmentWallet::getForUser($investment->user_id, 'NGN');
                $invWallet = InvestmentWallet::where('id', $invWallet->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $balanceBefore = (float) $wallet->amount;
                $balanceAfter  = $balanceBefore + (float) $investment->amount;

               #  3. Refund Main Wallet & Remove from Investment Wallet locked_balance
                $wallet->amount = $balanceAfter;
                $wallet->save();

                $invWalletBefore = (float) $invWallet->locked_balance;
                $invWallet->locked_balance = max(0, $invWallet->locked_balance - $investment->amount);
                $invWallet->save();

                $reference = 'REF-' . strtoupper(Str::random(10));
                $rejectionReason = $request->input('notes', 'Investment rejected and capital refunded by admin.');

               #  4. Log in Main Ledger (Credit back Main Wallet)
                TransactionLog::create([
                    'user_id'               => $investment->user_id,
                    'wallet_id'             => $wallet->id,
                    'type'                  => 'credit',
                    'category'              => 'investment_refund',
                    'amount'                => $investment->amount,
                    'charges'               => 0.00,
                    'transaction_reference' => $reference,
                    'service_type'          => 'investment-refund',
                    'amount_before'         => $balanceBefore,
                    'amount_after'          => $balanceAfter,
                    'status'                => 'successful',
                    'provider'              => 'manual',
                    'channel'               => 'admin',
                    'currency'              => 'NGN',
                    'idempotency_key'       => 'REF-INV-' . $investment->id,
                    'image'                 => url('assets/images/investment_icon.png'),
                    'description'           => "Refund for rejected investment reference: {$investment->reference}",
                    'provider_response'     => [],
                    'payload'               => [
                        'investment_id'        => $investment->id,
                        'investment_reference' => $investment->reference,
                        'refund_amount'        => $investment->amount,
                        'admin_notes'          => $rejectionReason,
                    ],
                ]);

               #  5. Log in Investment Ledger (Debit/Release locked balance)
                InvestmentTransaction::create([
                    'user_id'               => $investment->user_id,
                    'investment_wallet_id' => $invWallet->id,
                    'user_investment_id'   => $investment->id,
                    'type'                  => 'debit',
                    'category'              => 'capital_refund',
                    'amount'                => $investment->amount,
                    'amount_before'         => $invWalletBefore,
                    'amount_after'          => $invWallet->locked_balance,
                    'transaction_reference' => $reference . '-INV',
                    'description'           => "Capital released due to rejected investment ref: {$investment->reference}",
                ]);

               #  6. Update status of original subscription log
                TransactionLog::where('transaction_reference', $investment->reference)->update([
                    'status' => 'failed'
                ]);

               #  7. Update Investment Record
                $investment->update([
                    'status'      => 'rejected',
                    'admin_notes' => $rejectionReason,
                ]);

               #  8. Notify User
                $investment->load(['user', 'plan']);
                if ($investment->user) {
                    $investment->user->notify(new InvestmentRejectedNotification($investment, $reference));
                }

                return [
                    'status'  => true,
                    'message' => 'Investment rejected and capital refunded to user Main Wallet.',
                    'data'    => []
                ];
            });
        }, 'investment-rejection', $correlationId);

        return redirect()->back()->with($response['status'] ? 'success' : 'error', $response['message']);
    }

    #  Admin Manually Processes Maturity Return (Capital + ROI)


    public function processPayout(Request $request, $id)
    {
        $investment = UserInvestment::where('id', $id)
            ->whereIn('status', ['active', 'due'])
            ->firstOrFail();

        try {
            DB::transaction(function () use ($investment, $request) {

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
                $invWallet->locked_balance   = max(0, $invWallet->locked_balance - $capital);
                $invWallet->balance          = $balanceAfter;
                $invWallet->total_roi_earned += $roi;
                $invWallet->save();

                $reference = 'MAT-' . strtoupper(Str::random(10));

                # 3. Log strictly in INVESTMENT TRANSACTIONS table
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
                    'description'           => "Maturity payout (Capital + ROI) credited for investment ref: {$investment->reference}",
                    'payload'               => [
                        'capital'     => $capital,
                        'roi'         => $roi,
                        'total_payout'=> $totalPayout,
                        'admin_notes' => $request->input('notes'),
                    ],
                ]);

                # 4. Mark Investment Matured
                $investment->update([
                    'status'       => 'matured',
                    'completed_at' => Carbon::now(),
                    'admin_notes'  => $request->input('notes', 'Maturity payout processed to Investment Wallet.'),
                ]);

                # 5. Send Notification
                $investment->load(['user', 'plan']);
                if ($investment->user) {
                    $investment->user->notify(new InvestmentPayoutNotification($investment, $reference));
                }
            });

            return redirect()->back()->with('success', 'Maturity payout successfully credited to Investment Wallet.');

        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Failed to process maturity payout: ' . $e->getMessage());
        }
    }


    public function due()
    {
        return view('dashboard.investments.index', [
            'filter' => 'due',
            'title'  => 'Investments Due for Payout'
        ]);
    }


    public function showFundProfitForm(){
        $stats = $this->getWalletFundingStatus();
        return view('dashboard.wallet.wallet-funding', compact('stats'));
    }

    private function getWalletFundingStatus()
    {
        $today = now()->startOfDay();

        # Get total internal deposit
        $walletFundingTotal = TransactionLog::where('category', 'deposit')
            ->sum('amount');

        # Get today's internal deposit
        $walletFundingToday = TransactionLog::where('category', 'deposit')
            ->where('created_at', '>=', $today)
            ->sum('amount');

        $externalFundingTotal = TransactionLog::where('category', 'external_bank_deposit')
            ->sum('amount');

        # Get today's external deposit
        $externalFundingToday = TransactionLog::where('category', 'external_bank_deposit')
            ->where('created_at', '>=', $today)
            ->sum('amount');

        # Count pending & failed
        $pendingCount = TransactionLog::where('status', 'pending')->count();
        $failedCount = TransactionLog::where('status', 'failed')->count();
        $users =  $this->loadUsersWithWallets();

        return [
            'wallet_funding_total' => $walletFundingTotal,
            'wallet_funding_today' => $walletFundingToday,
            'external_funding_total' => $externalFundingTotal,
            'external_funding_today' => $externalFundingToday,
            'pending_count' => $pendingCount,
            'failed_count' => $failedCount,
            'users' => $users,
        ];
    }
}
