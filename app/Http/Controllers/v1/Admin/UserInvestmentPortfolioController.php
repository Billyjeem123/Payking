<?php

namespace App\Http\Controllers\v1\Admin;

use App\Http\Controllers\Controller;
use App\Models\InvestmentTransaction;
use App\Models\InvestmentWallet;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\UserInvestment;
use App\Models\Wallet;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class UserInvestmentPortfolioController extends Controller
{
    /**
     * Index page listing all investors with summary stats
     */
    public function index()
    {
        $title = "User Investment Portfolios";

        // Global Statistics across all investors
        $stats = [
            'total_investors'       => User::has('userInvestments')->count(),
            'total_locked_capital'  => InvestmentWallet::sum('locked_balance'),
            'total_unlocked_balance'=> InvestmentWallet::sum('balance'),
            'total_roi_paid_out'    => InvestmentWallet::sum('total_roi_earned'),
        ];

        return view('dashboard.portfolios.index', compact('title', 'stats'));
    }

    /**
     * Server-side DataTables AJAX response for user portfolios
     */
    public function data(Request $request)
    {
        // Query users who have at least one investment record
        $users = User::has('userInvestments')
            ->with(['investmentWallet', 'wallet'])
            ->withCount([
                'userInvestments as total_investments_count',
                'userInvestments as active_investments_count' => function ($q) {
                    $q->whereIn('status', ['active', 'ongoing']);
                }
            ])
            ->withSum(['userInvestments as total_invested_amount' => function ($q) {
                $q->whereIn('status', ['active', 'matured']);
            }], 'amount')
            ->select('users.*');

        return DataTables::of($users)
            ->addIndexColumn()
            ->editColumn('name', function ($user) {
                return "<div>
                            <strong class='text-dark'>{$user->name}</strong><br>
                            <small class='text-muted'>{$user->email}</small>
                        </div>";
            })
            ->addColumn('main_balance', function ($user) {
                $amt = $user->wallet ? $user->wallet->amount : 0;
                return "₦" . number_format($amt, 2);
            })
            ->addColumn('locked_capital', function ($user) {
                $amt = $user->investmentWallet ? $user->investmentWallet->locked_balance : 0;
                return "<span class='badge bg-warning text-dark'>₦" . number_format($amt, 2) . "</span>";
            })
            ->addColumn('available_yield', function ($user) {
                $amt = $user->investmentWallet ? $user->investmentWallet->balance : 0;
                return "<span class='badge bg-success'>₦" . number_format($amt, 2) . "</span>";
            })
            ->addColumn('total_roi', function ($user) {
                $amt = $user->investmentWallet ? $user->investmentWallet->total_roi_earned : 0;
                return "<strong class='text-primary'>₦" . number_format($amt, 2) . "</strong>";
            })
            ->addColumn('plans_summary', function ($user) {
                return "<small>Active: <strong>{$user->active_investments_count}</strong> | Total: {$user->total_investments_count}</small>";
            })
            ->addColumn('action', function ($user) {
                $showUrl = route('admin.users.portfolios.show', $user->id);
                return "<a href='{$showUrl}' class='btn btn-sm btn-outline-primary fw-bold'>
                            <i class='uil-eye me-1'></i> View Portfolio
                        </a>";
            })
            ->rawColumns(['name', 'locked_capital', 'available_yield', 'total_roi', 'plans_summary', 'action'])
            ->make(true);
    }

    /**
     * Show comprehensive 360-degree portfolio breakdown for a single user
     */
    public function show(int $id)
    {
        $user = User::findOrFail($id);
        $title = "Portfolio Breakdown: {$user->name}";

        // Wallets
        $mainWallet = Wallet::where('user_id', $user->id)->where('currency', 'NGN')->first();
        $invWallet  = InvestmentWallet::getForUser($user->id, 'NGN');

        // Subscriptions List
        $investments = UserInvestment::where('user_id', $user->id)
            ->with('plan')
            ->latest()
            ->get();

        // Investment Ledger Logs
        $investmentLogs = InvestmentTransaction::where('user_id', $user->id)
            ->latest()
            ->take(15)
            ->get();

        // Main Ledger Logs
        $mainLogs = TransactionLog::where('user_id', $user->id)
            ->whereIn('category', ['investment_subscription', 'investment_withdrawal', 'investment_refund'])
            ->latest()
            ->take(15)
            ->get();

        return view('dashboard.portfolios.show', compact(
            'title',
            'user',
            'mainWallet',
            'invWallet',
            'investments',
            'investmentLogs',
            'mainLogs'
        ));
    }
}
