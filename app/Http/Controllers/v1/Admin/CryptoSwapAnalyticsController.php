<?php

namespace App\Http\Controllers\v1\Admin;

use App\Http\Controllers\Controller;
use App\Models\QuidaxTransaction;
use App\Models\TransactionLog;
use Illuminate\Http\Request;

class CryptoSwapAnalyticsController extends Controller
{
    public function swapDashboard()
    {
        // 1. Core Summary Metrics
        $totalSwapsCount = TransactionLog::where('category', 'crypto_swap')
            ->where('status', 'successful')
            ->count();

        // 2. Extract Top Performing Trade Conversion Pairs
        $popularPairs = QuidaxTransaction::where('type', 'swap')
            ->where('status', 'successful')
            ->selectRaw("CONCAT(UPPER(from_currency), ' ➔ ', UPPER(to_currency)) as trade_pair,
                         COUNT(id) as total_trades")
            ->groupBy('from_currency', 'to_currency')
            ->orderBy('total_trades', 'desc')
            ->take(5)
            ->get();

        // 3. Aggregate Total Dynamic Asset Inflows and Outflows
        $assetSwapMetrics = QuidaxTransaction::where('type', 'swap')
            ->where('status', 'successful')
            ->selectRaw('from_currency as asset,
                         SUM(amount) as total_swapped_out,
                         COUNT(id) as operational_count')
            ->groupBy('from_currency')
            ->get();

        // 4. Load crypto wallets + fiat (NGN) for source asset filter dropdown
        $availableServices = array_merge(
            config('crypto.fiat', []),
            config('crypto.wallets', [])
        );

        return view('dashboard.revenues.crypto_swap_dashboard', compact(
            'totalSwapsCount', 'popularPairs', 'assetSwapMetrics', 'availableServices'
        ));
    }

    public function swapDataLogs(Request $request)
    {
        if ($request->ajax()) {
            $query = TransactionLog::with(['user', 'quidaxTransaction'])->where('category', 'crypto_swap');

            // Apply Dynamic Filters
            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($request->filled('source_asset')) {
                $query->where('currency', strtoupper($request->source_asset));
            }

            return datatables()->of($query)
                ->addIndexColumn()
                ->editColumn('user', function ($log) {
                    if (!$log->user) {
                        return '<span class="text-muted">System Node</span>';
                    }
                    return '<strong>' . e($log->user->first_name) . ' ' . e($log->user->last_name) . '</strong>'
                        . '<small class="text-muted d-block">' . e($log->user->email ?? '') . '</small>';
                })
                ->editColumn('amount', function ($log) {
                    $quidaxTx = $log->quidaxTransaction;

                    if ($quidaxTx) {
                        $fromVolume = \App\Helpers\Utility::formatCrypto($quidaxTx->amount) . ' ' . strtoupper((string) $quidaxTx->from_currency);

                        $rawPayload = is_array($quidaxTx->payload)
                            ? $quidaxTx->payload
                            : (json_decode((string) $quidaxTx->payload, true) ?: []);

                        $toAmountValue = $rawPayload['received_amount']
                            ?? $rawPayload['data']['received_amount']
                            ?? $rawPayload['data']['data']['received_amount']
                            ?? ($log->payload['received_to'] ?? null);

                        if (is_numeric($toAmountValue)) {
                            $toVolume = \App\Helpers\Utility::formatCrypto($toAmountValue) . ' ' . strtoupper((string) $quidaxTx->to_currency);
                        } elseif (is_string($toAmountValue) && trim($toAmountValue) !== '') {
                            $toVolume = e($toAmountValue);
                        } else {
                            $toVolume = in_array(strtolower((string) $log->status), ['pending', 'processing'])
                                ? 'Pending settlement'
                                : '—';
                        }

                        return "<div><span class='badge bg-danger'>From</span> <strong>{$fromVolume}</strong></div>
                                <div class='mt-1'><span class='badge bg-success'>To</span> <strong>{$toVolume}</strong></div>";
                    }

                    return "<strong>" . \App\Helpers\Utility::formatCrypto($log->amount) . " " . strtoupper((string) $log->currency) . "</strong>";
                })
                ->editColumn('category', function ($log) {
                    return '<span class="badge bg-info text-dark"><i class="mdi mdi-swap-horizontal"></i> CRYPTO SWAP</span>';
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
                    $rawPayload = $log->provider_response;

                    if (is_array($rawPayload) || is_object($rawPayload)) {
                        $rawPayload = json_encode($rawPayload);
                    }

                    if (empty($rawPayload)) {
                        $rawPayload = json_encode(['message' => 'No response body saved for this swap transaction.']);
                    }

                    return '<button type="button" class="btn btn-sm btn-outline-dark view-payload-btn" data-payload="' . $this->resetHtmlAttributes($rawPayload) . '"><i class="mdi mdi-eye"></i> Payload</button>';
                })
                ->rawColumns(['user', 'amount', 'category', 'status', 'action'])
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
