<?php

namespace App\Http\Controllers\v1\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformRevenue;
use App\Models\TransactionLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlatformRevenueController extends Controller
{
    public function index()
    {
        $stats = [
            'total_profit' => PlatformRevenue::sum('profit'),
            'total_revenue' => PlatformRevenue::sum('amount'),
            'total_transactions' => PlatformRevenue::count(),
            'successful_transactions' => PlatformRevenue::where('status', 'delivered')->count(),
        ];

        // Monthly profit and revenue chart data (last 12 months)
        $monthlyData = PlatformRevenue::select(
            DB::raw("DATE_FORMAT(transaction_date, '%b %Y') as month"),
            DB::raw("SUM(profit) as total_profit"),
            DB::raw("SUM(amount) as total_revenue")
        )
            ->whereNotNull('transaction_date')
            ->groupBy('month')
            ->orderBy(DB::raw("MIN(transaction_date)"))
            ->take(12)
            ->get();

        $chartMonths = $monthlyData->pluck('month');
        $chartProfits = $monthlyData->pluck('total_profit');
        $chartRevenues = $monthlyData->pluck('total_revenue');


        return view('dashboard.revenues.index', compact(
            'stats',
            'chartMonths',
            'chartProfits',
            'chartRevenues'
        ));
    }



    public function getRevenueData(Request $request)
    {
        if ($request->ajax()) {
            // Eager load the user relationship to show who made the transaction
            $query = PlatformRevenue::with('user')->select('platform_revenues.*');

            // Apply Date Filters
            if ($request->filled('start_date')) {
                $query->whereDate('transaction_date', '>=', $request->start_date);
            }

            if ($request->filled('end_date')) {
                $query->whereDate('transaction_date', '<=', $request->end_date);
            }

            return datatables()->of($query)
                ->addIndexColumn()
                ->editColumn('transaction_id', function ($rev) {
                    return '<span class="badge bg-dark font-monospace">' . $rev->transaction_id . '</span>';
                })
                ->editColumn('product_name', function ($rev) {
                    // Showing product name and the user who bought it
                    $userName = $rev->user ? $rev->user->first_name . ' ' . $rev->user->last_name : 'Guest';
                    return "<strong>{$rev->product_name}</strong><br><small class='text-muted'>By: {$userName}</small>";
                })
                ->editColumn('amount', function ($rev) {
                    return '₦' . number_format($rev->amount, 2);
                })
                ->editColumn('profit', function ($rev) {
                    $color = $rev->profit > 0 ? 'text-success' : 'text-danger';
                    return '<span class="' . $color . ' fw-bold">₦' . number_format($rev->profit, 2) . '</span>';
                })
                ->editColumn('status', function ($rev) {
                    $status = strtolower($rev->status);
                    // Matches your existing blade logic
                    $badge = in_array($status, ['delivered', 'completed', 'success']) ? 'bg-success' : 'bg-danger';
                    return '<span class="badge ' . $badge . ' px-2 py-1">' . ucfirst($status) . '</span>';
                })
                ->editColumn('transaction_date', function ($rev) {
                    return [
                        'display' => $rev->transaction_date->format('d M, Y h:i A'),
                        'timestamp' => $rev->transaction_date->timestamp
                    ];
                })
                ->rawColumns(['transaction_id', 'product_name', 'profit', 'status'])
                ->make(true);
        }
    }




    public function transactionRevenue()
    {
        $categories = ['external_bank_transfer', 'deposit', 'external_bank_deposit'];
        $successStatuses = ['success', 'successful'];

        // Base query for successful transactions only
        $successQuery = TransactionLog::whereIn('category', $categories)
            ->whereIn('status', $successStatuses);

        $stats = [
            // Only sum money from successful/completed transactions
            'total_charges' => (float) $successQuery->sum('charges'),
            'total_volume' => (float) $successQuery->sum('amount'),

            // Stats for the "Successful" vs "Total Attempts" cards
            'total_count' => TransactionLog::whereIn('category', $categories)->count(),
            'successful_count' => $successQuery->count(),
        ];

        // Monthly Trend (Only including finalized transactions)
        $monthlyData = TransactionLog::select(
            DB::raw("DATE_FORMAT(created_at, '%b %Y') as month"),
            DB::raw("SUM(charges) as total_charges"),
            DB::raw("SUM(amount) as total_volume")
        )
            ->whereIn('category', $categories)
            ->whereIn('status', $successStatuses) // Apply the multi-status filter here too
            ->groupBy('month')
            ->orderBy(DB::raw("MIN(created_at)"))
            ->take(12)
            ->get();

        return view('dashboard.revenues.transaction-revenue', [
            'stats' => $stats,
            'chartMonths' => $monthlyData->pluck('month'),
            'chartCharges' => $monthlyData->pluck('total_charges')->map(fn($v) => (float)$v),
            'chartVolume' => $monthlyData->pluck('total_volume')->map(fn($v) => (float)$v),
        ]);
    }

    public function TransactionRevenueData(Request $request)
    {
        $successStatuses = ['success', 'successful'];
        if ($request->ajax()) {
            $categories = ['external_bank_transfer', 'deposit', 'external_bank_deposit'];
            $query = TransactionLog::with('user')->whereIn('category', $categories)
                ->whereIn('status', $successStatuses);;

            if ($request->filled('start_date')) {
                $query->whereDate('created_at', '>=', $request->start_date);
            }
            if ($request->filled('end_date')) {
                $query->whereDate('created_at', '<=', $request->end_date);
            }

            return datatables()->of($query)
                ->addIndexColumn()
                ->editColumn('transaction_reference', function ($log) {
                    return '<span class="badge bg-dark font-monospace">' . $log->transaction_reference . '</span>';
                })
                ->editColumn('user', function ($log) {
                    $name = $log->user ? $log->user->first_name . ' ' . $log->user->last_name : 'N/A';
                    return "<strong>$name</strong><br><small class='text-muted'>ID: {$log->user_id}</small>";
                })
                ->editColumn('amount', function ($log) {
                    return '₦' . number_format($log->amount, 2);
                })
                ->editColumn('charges', function ($log) {
                    return '<span class="text-primary fw-bold">₦' . number_format($log->charges, 2) . '</span>';
                })
                ->editColumn('category', function ($log) {
                    return '<span class="badge bg-info text-capitalize">' . str_replace('_', ' ', $log->category) . '</span>';
                })
                ->editColumn('status', function ($log) {
                    $badge = $log->status === 'success' ? 'bg-success' : 'bg-warning';
                    return '<span class="badge ' . $badge . '">' . ucfirst($log->status) . '</span>';
                })
                ->editColumn('created_at', function ($log) {
                    return $log->created_at->format('d M, Y h:i A');
                })
                ->rawColumns(['transaction_reference', 'user', 'charges', 'category', 'status'])
                ->make(true);
        }
    }



    public function virtualCardRevenue()
    {
        $categories = ['virtual_card_funding', 'virtual_card_withdrawal'];
        $success = ['success', 'successful'];

        // Stats for NGN
        $statsNgn = [
            'earnings' => TransactionLog::whereIn('category', $categories)->whereIn('status', $success)->where('currency', 'NGN')->sum('charges'),
            'volume' => TransactionLog::whereIn('category', $categories)->whereIn('status', $success)->where('currency', 'NGN')->sum('amount'),
            'count' => TransactionLog::whereIn('category', $categories)->whereIn('status', $success)->where('currency', 'NGN')->count(),
        ];

        // Stats for USD
        $statsUsd = [
            'earnings' => TransactionLog::whereIn('category', $categories)->whereIn('status', $success)->where('currency', 'USD')->sum('charges'),
            'volume' => TransactionLog::whereIn('category', $categories)->whereIn('status', $success)->where('currency', 'USD')->sum('amount'),
            'count' => TransactionLog::whereIn('category', $categories)->whereIn('status', $success)->where('currency', 'USD')->count(),
        ];

        // Chart Data (Filtered for success)
        $monthlyData = TransactionLog::select(
            DB::raw("DATE_FORMAT(created_at, '%b %Y') as month"),
            DB::raw("SUM(CASE WHEN currency = 'NGN' THEN charges ELSE 0 END) as ngn_earnings"),
            DB::raw("SUM(CASE WHEN currency = 'USD' THEN charges ELSE 0 END) as usd_earnings")
        )
            ->whereIn('category', $categories)
            ->whereIn('status', $success)
            ->groupBy('month')
            ->orderBy(DB::raw("MIN(created_at)"))
            ->get();

        return view('dashboard.revenues.virtual-revenue', [
            'statsNgn' => $statsNgn,
            'statsUsd' => $statsUsd,
            'chartMonths' => $monthlyData->pluck('month'),
            'chartNgn' => $monthlyData->pluck('ngn_earnings'),
            'chartUsd' => $monthlyData->pluck('usd_earnings'),
        ]);
    }


    public function virtualCardData(Request $request)
    {
        if ($request->ajax()) {
            $categories = ['virtual_card_funding', 'virtual_card_withdrawal'];
            $query = TransactionLog::with('user')->whereIn('category', $categories);

            if ($request->filled('currency')) {
                $query->where('currency', $request->currency);
            }

            return datatables()->of($query)
                ->addIndexColumn()
                ->editColumn('user', function ($log) {
                    $name = $log->user ? $log->user->first_name : 'Guest';
                    return "<strong>$name</strong>";
                })
                ->editColumn('amount', function ($log) {
                    $symbol = $log->currency === 'USD' ? '$' : '₦';
                    return $symbol . number_format($log->amount, 2);
                })
                ->editColumn('charges', function ($log) {
                    $symbol = $log->currency === 'USD' ? '$' : '₦';
                    return '<span class="text-primary fw-bold">' . $symbol . number_format($log->charges, 2) . '</span>';
                })
                ->editColumn('status', function ($log) {
                    $badge = in_array(strtolower($log->status), ['success', 'successful']) ? 'bg-success' : 'bg-warning';
                    return '<span class="badge ' . $badge . '">' . ucfirst($log->status) . '</span>';
                })
                ->rawColumns(['user', 'charges', 'status'])
                ->make(true);
        }
    }


}
