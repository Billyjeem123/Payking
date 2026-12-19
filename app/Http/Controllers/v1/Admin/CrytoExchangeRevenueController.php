<?php

namespace App\Http\Controllers\v1\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\TransactionLog;
use App\Models\CryptoTransaction;
use Carbon\Carbon;

class CrytoExchangeRevenueController extends Controller
{
    public function cryptoExchangeDashboard()
    {
       # 1. Fetch overall operational summary metrics (Using fee_charged for true platform margins)
        $totalPlatformEarnings = CryptoTransaction::where('status', 'successful')->sum('fee_charged');

        $totalBuyVolume = CryptoTransaction::where('type', 'buy')->where('status', 'successful')->sum('total_naira');
        $totalSellVolume = CryptoTransaction::where('type', 'sell')->where('status', 'successful')->sum('total_naira');

       # 2. Aggregate Volume Profiles Grouped by Asset Tickers (e.g. TRX, BTC)
        $assetMetrics = CryptoTransaction::where('status', 'successful')
            ->selectRaw('service_id as asset,
                     SUM(CASE WHEN type = "buy" THEN crypto_amount ELSE 0 END) as total_bought,
                     SUM(CASE WHEN type = "sell" THEN crypto_amount ELSE 0 END) as total_sold,
                     SUM(fee_charged) as profit_generated')
            ->groupBy('service_id')
            ->get();

        # 3. Month-Over-Month Platform Fee Income Breakdown (True Platform Income via fee_charged)
        $monthlyEarnings = CryptoTransaction::where('status', 'successful')
            ->where('created_at', '>=', Carbon::now()->subMonths(6))
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month, SUM(fee_charged) as earnings")
            ->groupBy('month')
            ->orderBy('month', 'desc')
            ->get();

        return view('dashboard.revenues.crypto_revenue', compact(
            'totalPlatformEarnings', 'totalBuyVolume', 'totalSellVolume', 'assetMetrics', 'monthlyEarnings'
        ));
    }

    /**
     * Standalone Crypto-to-Cash Revenue Dashboard (Sogo Africa & Breet).
     */
    public function cryptoToCashRevenue(Request $request)
    {
        $providerFilter = strtolower(trim((string) $request->query('provider', '')));
        $dateFrom       = $request->query('from');
        $dateTo         = $request->query('to');

        $baseQuery = TransactionLog::whereIn('category', ['crypto_offramp', 'crypto_offramp_bank'])
            ->where('status', 'successful')
            ->when(in_array($providerFilter, ['sogo', 'breet'], true), fn ($q) => $q->where('provider', $providerFilter))
            ->when($dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('created_at', '<=', $dateTo));

        $totalRevenue = (float) (clone $baseQuery)->sum('charges');
        $totalVolume  = (float) (clone $baseQuery)->sum('amount');
        $totalTrades  = (int) (clone $baseQuery)->count();
        $todayRevenue = (float) TransactionLog::whereIn('category', ['crypto_offramp', 'crypto_offramp_bank'])
            ->where('status', 'successful')
            ->whereDate('created_at', Carbon::today())
            ->sum('charges');

        $byProvider = (clone $baseQuery)
            ->selectRaw("COALESCE(provider, 'unknown') as provider, COUNT(*) as tx_count, SUM(amount) as total_volume, SUM(charges) as total_profit")
            ->groupBy('provider')
            ->get();

        $monthlyRevenue = (clone $baseQuery)
            ->where('created_at', '>=', Carbon::now()->subMonths(6))
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as tx_count, SUM(charges) as earnings")
            ->groupBy('month')
            ->orderBy('month', 'desc')
            ->get();

        $transactions = (clone $baseQuery)
            ->with('user')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('dashboard.revenues.crypto_to_cash_revenue', compact(
            'totalRevenue',
            'totalVolume',
            'totalTrades',
            'todayRevenue',
            'byProvider',
            'monthlyRevenue',
            'transactions',
            'providerFilter',
            'dateFrom',
            'dateTo'
        ));
    }

    public function cryptoExchangeData(Request $request)
    {
        if ($request->ajax()) {
            $categories = ['crypto_purchase', 'crypto_sale'];

           # Eager load related CryptoTransaction using a single SQL query to prevent N+1 performance bottlenecks
            $query = TransactionLog::with(['user', 'cryptoTransaction'])
                ->whereIn('category', $categories);

           # Filter routing structures
            if ($request->filled('trade_type')) {
                $categoryMap = $request->trade_type === 'buy' ? 'crypto_purchase' : 'crypto_sale';
                $query->where('category', $categoryMap);
            }

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            return datatables()->of($query)
                ->addIndexColumn()
                ->editColumn('user', function ($log) {
                    return $log->user
                        ? '<strong>' . e($log->user->first_name) . ' ' . e($log->user->last_name) . '</strong>'
                            . '<small class="text-muted d-block">' . e($log->user->email ?? '') . '</small>'
                        : '<span class="text-muted">Guest Node</span>';
                })
                ->editColumn('amount', function ($log) {
                    $cryptoTx = $log->cryptoTransaction;

                    if ($log->category === 'crypto_sale') {
                        if ($cryptoTx) {
                            $fiatAmount = '₦' . number_format((float) $cryptoTx->total_naira, 2);
                            $cryptoVolume = \App\Helpers\Utility::formatCrypto($cryptoTx->crypto_amount) . ' ' . strtoupper($cryptoTx->service_id);
                            $impliedRate = ' @ ₦' . number_format((float) $cryptoTx->rate_at_time, 2);

                            return "<div><strong>{$fiatAmount}</strong></div><small class='text-muted'>Liquidated: {$cryptoVolume}{$impliedRate}</small>";
                        }

                        $ticker = strtoupper($log->currency ?? 'CRYPTO');
                        return "<strong>" . \App\Helpers\Utility::formatCrypto($log->amount) . " {$ticker}</strong>";
                    }

                    $fiatAmount = '₦' . number_format((float) $log->amount, 2);
                    if ($cryptoTx) {
                        $cryptoVolume = \App\Helpers\Utility::formatCrypto($cryptoTx->crypto_amount) . ' ' . strtoupper($cryptoTx->service_id);
                        $impliedRate = ' @ ₦' . number_format((float) $cryptoTx->rate_at_time, 2);

                        return "<div><strong>{$fiatAmount}</strong></div><small class='text-muted'>Received: {$cryptoVolume}{$impliedRate}</small>";
                    }

                    return "<strong>{$fiatAmount}</strong>";
                })
                ->addColumn('platform_profit', function ($log) {
                   # True platform markup margin completely isolated from gas fees
                    $cryptoTx = $log->cryptoTransaction;
                    $profit = $cryptoTx ? (float) $cryptoTx->fee_charged : 0.00;
                    return '<span class="text-success fw-bold">₦' . number_format($profit, 2) . '</span>';
                })
                ->addColumn('gas_fee', function ($log) {
                   # Extract network gas cost safely from cast arrays or raw JSON strings
                    $cryptoTx = $log->cryptoTransaction;
                    $gasNgn = 0.00;

                    if ($cryptoTx && !empty($cryptoTx->pricing_metadata)) {
                        $meta = $cryptoTx->pricing_metadata;
                        if (is_string($meta)) {
                            $meta = json_decode($meta, true);
                        }
                        if (is_array($meta)) {
                            $gasNgn = (float) ($meta['network_gas_fee_fiat'] ?? 0.00);
                        }
                    }

                    return $gasNgn > 0
                        ? '<span class="text-danger fw-bold">₦' . number_format($gasNgn, 2) . '</span>'
                        : '<span class="text-muted">-</span>';
                })
                ->editColumn('category', function ($log) {
                    $badge = $log->category === 'crypto_purchase' ? 'bg-info text-dark' : 'bg-purple text-white';
                    $label = $log->category === 'crypto_purchase' ? 'BUY (Fiat ➔ Crypto)' : 'SELL (Crypto ➔ Fiat)';
                    return '<span class="badge ' . $badge . '">' . $label . '</span>';
                })
                ->editColumn('status', function ($log) {
                    $status = strtolower((string) $log->status);
                    $badge = match ($status) {
                        'success', 'successful' => 'bg-success',
                        'processing'            => 'bg-info text-dark',
                        'pending'               => 'bg-warning text-dark',
                        'reversed', 'refunded'  => 'bg-secondary',
                        default                 => 'bg-danger',
                    };
                    return '<span class="badge ' . $badge . '">' . ucfirst($status) . '</span>';
                })
                ->editColumn('created_at', function ($log) {
                    return $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : 'N/A';
                })
                ->addColumn('action', function ($log) {
                   # Safely format the provider's base response logs
                    $rawPayload = $log->provider_response;
                    if (is_array($rawPayload) || is_object($rawPayload)) {
                        $rawPayload = json_encode($rawPayload);
                    }
                    $baseLogArray = !empty($rawPayload) ? json_decode($rawPayload, true) : ['message' => 'No raw payload metadata tracked.'];

                   # Handle pricing metadata safety checks
                    $cryptoTx = $log->cryptoTransaction;
                    $pricingMetaArray = [];
                    if ($cryptoTx && !empty($cryptoTx->pricing_metadata)) {
                        $meta = $cryptoTx->pricing_metadata;
                        if (is_array($meta)) {
                            $pricingMetaArray = $meta;
                        } elseif (is_string($meta)) {
                            $pricingMetaArray = json_decode($meta, true) ?? [];
                        }
                    }

                   # Base64 encode the final dataset payload to totally bypass standard HTML quote-escaping issues
                    $combinedPayload = base64_encode(json_encode([
                        'ledger_base_log' => $baseLogArray,
                        'audit_pricing_metadata' => $pricingMetaArray
                    ]));

                    return '<button type="button" class="btn btn-sm btn-outline-dark view-payload-btn" data-payload="' . $combinedPayload . '"><i class="mdi mdi-eye"></i> Audit Payload</button>';
                })
                ->rawColumns(['user', 'amount', 'platform_profit', 'gas_fee', 'category', 'status', 'action'])
                ->make(true);
        }
    }

    private function resetHtmlAttributes($value)
    {
        if (is_array($value)) {
            return array_map([$this, 'resetHtmlAttributes'], $value);
        }

        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
