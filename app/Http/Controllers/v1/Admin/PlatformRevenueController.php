<?php

namespace App\Http\Controllers\v1\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformRevenue;
use App\Models\TransactionLog;
use Illuminate\Database\Eloquent\Builder;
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

        $monthExpr = $this->monthExpression('transaction_date');

        $monthlyData = PlatformRevenue::select(
            DB::raw("{$monthExpr} as month"),
            DB::raw('SUM(profit) as total_profit'),
            DB::raw('SUM(amount) as total_revenue')
        )
            ->whereNotNull('transaction_date')
            ->groupBy('month')
            ->orderBy(DB::raw('MIN(transaction_date)'))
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
        if ($request->ajax() || $request->wantsJson() || $request->has('draw')) {
            $query = PlatformRevenue::with('user')->select('platform_revenues.*');

            if ($request->filled('start_date')) {
                $query->whereDate('transaction_date', '>=', $request->start_date);
            }

            if ($request->filled('end_date')) {
                $query->whereDate('transaction_date', '<=', $request->end_date);
            }

            return datatables()->of($query)
                ->addIndexColumn()
                ->editColumn('transaction_id', function ($rev) {
                    return '<span class="badge bg-dark font-monospace">' . e($rev->transaction_id) . '</span>';
                })
                ->editColumn('product_name', function ($rev) {
                    $userName = $rev->user ? e($rev->user->first_name . ' ' . $rev->user->last_name) : 'Guest';
                    return '<strong>' . e($rev->product_name) . "</strong><br><small class='text-muted'>By: {$userName}</small>";
                })
                ->editColumn('amount', function ($rev) {
                    return '₦' . number_format((float) $rev->amount, 2);
                })
                ->editColumn('profit', function ($rev) {
                    $color = $rev->profit > 0 ? 'text-success' : 'text-danger';
                    return '<span class="' . $color . ' fw-bold">₦' . number_format((float) $rev->profit, 2) . '</span>';
                })
                ->editColumn('status', function ($rev) {
                    $status = strtolower((string) $rev->status);
                    $badge = in_array($status, ['delivered', 'completed', 'success', 'successful'], true) ? 'bg-success' : 'bg-danger';
                    return '<span class="badge ' . $badge . ' px-2 py-1">' . e(ucfirst($status)) . '</span>';
                })
                ->editColumn('transaction_date', function ($rev) {
                    return [
                        'display' => $rev->transaction_date->format('d M, Y h:i A'),
                        'timestamp' => $rev->transaction_date->timestamp,
                    ];
                })
                ->rawColumns(['transaction_id', 'product_name', 'profit', 'status'])
                ->make(true);
        }
    }

    public function transactionRevenue()
    {
        $settledQuery = $this->feeBearingNgnQuery(true);

        $aggregates = (clone $settledQuery)
            ->selectRaw("COALESCE(SUM(CASE WHEN LOWER(COALESCE(category, '')) = 'charges' THEN amount ELSE COALESCE(charges, 0) END), 0) as total_charges")
            ->selectRaw("COALESCE(SUM(CASE WHEN LOWER(COALESCE(category, '')) = 'charges' THEN 0 ELSE amount END), 0) as total_volume")
            ->selectRaw('COUNT(*) as successful_count')
            ->first();

        $stats = [
            'total_charges' => (float) bcadd((string) ($aggregates->total_charges ?? '0'), '0', 2),
            'total_volume' => (float) bcadd((string) ($aggregates->total_volume ?? '0'), '0', 2),
            'total_count' => $this->feeBearingNgnQuery(false)->count(),
            'successful_count' => (int) ($aggregates->successful_count ?? 0),
        ];

        $monthExpr = $this->monthExpression('created_at');

        $monthlyData = $this->feeBearingNgnQuery(true)
            ->select(
                DB::raw("{$monthExpr} as month"),
                DB::raw("COALESCE(SUM(CASE WHEN LOWER(COALESCE(category, '')) = 'charges' THEN amount ELSE COALESCE(charges, 0) END), 0) as total_charges"),
                DB::raw("COALESCE(SUM(CASE WHEN LOWER(COALESCE(category, '')) = 'charges' THEN 0 ELSE amount END), 0) as total_volume")
            )
            ->groupBy('month')
            ->orderBy(DB::raw('MIN(created_at)'))
            ->take(12)
            ->get();

        return view('dashboard.revenues.transaction-revenue', [
            'stats' => $stats,
            'chartMonths' => $monthlyData->pluck('month'),
            'chartCharges' => $monthlyData->pluck('total_charges')->map(fn ($v) => (float) $v),
            'chartVolume' => $monthlyData->pluck('total_volume')->map(fn ($v) => (float) $v),
        ]);
    }

    public function TransactionRevenueData(Request $request)
    {
        if ($request->ajax() || $request->wantsJson() || $request->has('draw')) {
            $query = $this->feeBearingNgnQuery(true)
                ->with('user')
                ->select('transaction_logs.*');

            if ($request->filled('start_date')) {
                $query->whereDate('created_at', '>=', $request->start_date);
            }
            if ($request->filled('end_date')) {
                $query->whereDate('created_at', '<=', $request->end_date);
            }

            return datatables()->of($query)
                ->addIndexColumn()
                ->editColumn('transaction_reference', function ($log) {
                    return '<span class="badge bg-dark font-monospace">' . e($log->transaction_reference) . '</span>';
                })
                ->editColumn('user', function ($log) {
                    $name = $log->user ? e(trim($log->user->first_name . ' ' . $log->user->last_name)) : 'N/A';
                    return "<strong>{$name}</strong><br><small class='text-muted'>ID: {$log->user_id}</small>";
                })
                ->editColumn('amount', function ($log) {
                    if (strtolower((string) $log->category) === 'charges') {
                        return '<span class="text-muted fst-italic">Fee Ledger Entry</span>';
                    }

                    return '₦' . number_format((float) $log->amount, 2);
                })
                ->editColumn('charges', function ($log) {
                    $effectiveCharge = strtolower((string) $log->category) === 'charges'
                        ? $log->amount
                        : $log->charges;

                    return '<span class="text-primary fw-bold">₦' . number_format((float) $effectiveCharge, 2) . '</span>';
                })
                ->editColumn('category', function ($log) {
                    if (strtolower((string) $log->category) === 'charges') {
                        $provider = strtoupper((string) ($log->provider ?: 'SYSTEM'));
                        return '<span class="badge bg-info">Charges (' . e($provider) . ')</span>';
                    }

                    $label = ucwords(str_replace('_', ' ', (string) $log->category));
                    return '<span class="badge bg-info">' . e($label) . '</span>';
                })
                ->editColumn('status', function ($log) {
                    $status = strtolower((string) $log->status);
                    $badge = in_array($status, TransactionLog::SETTLED_STATUSES, true) ? 'bg-success' : 'bg-warning';
                    return '<span class="badge ' . $badge . '">' . e(ucfirst($status)) . '</span>';
                })
                ->editColumn('created_at', function ($log) {
                    return optional($log->created_at)->format('d M, Y h:i A') ?? '';
                })
                ->rawColumns(['transaction_reference', 'user', 'amount', 'charges', 'category', 'status'])
                ->make(true);
        }
    }

    /**
     * Base query for fee-bearing NGN transaction log rows:
     * - Currency is NGN (or legacy NULL)
     * - Either a separate fee ledger entry (`category = 'charges'`) OR inline `charges > 0`
     */
    private function feeBearingNgnQuery(bool $settledOnly = true): Builder
    {
        $query = TransactionLog::query()
            ->ngnCurrency()
            ->where(function (Builder $q) {
                $q->whereRaw("LOWER(COALESCE(category, '')) = 'charges'")
                    ->orWhere('charges', '>', 0);
            });

        if ($settledOnly) {
            $query->whereIn('status', TransactionLog::SETTLED_STATUSES);
        }

        return $query;
    }

    private function monthExpression(string $column): string
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return "strftime('%Y-%m', {$column})";
        }

        return "DATE_FORMAT({$column}, '%b %Y')";
    }
}
