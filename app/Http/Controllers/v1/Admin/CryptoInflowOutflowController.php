<?php

namespace App\Http\Controllers\v1\Admin;

use App\Http\Controllers\Controller;
use App\Models\QuidaxTransaction;
use App\Models\TransactionLog;
use Carbon\Carbon;
use Illuminate\Http\Request;

class CryptoInflowOutflowController extends Controller
{
    public function cryptoTransactionDashboard()
    {
        $cryptoCategories = ['crypto_withdrawal', 'crypto_deposit'];

        // 1. Core Operational Counts (avoids summing incompatible multi-coin units into one scalar)
        $successfulWithdrawalsCount = TransactionLog::where('category', 'crypto_withdrawal')
            ->where('status', 'successful')
            ->count();

        $successfulDepositsCount = TransactionLog::where('category', 'crypto_deposit')
            ->where('status', 'successful')
            ->count();

        $pendingWithdrawalsCount = TransactionLog::where('category', 'crypto_withdrawal')
            ->whereIn('status', ['pending', 'processing'])
            ->count();

        $failedWithdrawalsCount = TransactionLog::where('category', 'crypto_withdrawal')
            ->whereIn('status', ['failed', 'reversed'])
            ->count();

        // 2. Per-Asset Flow Breakdown strictly scoped to deposits & withdrawals (never mixes buy/sell/swap)
        $assetMetrics = TransactionLog::whereIn('category', $cryptoCategories)
            ->where('status', 'successful')
            ->selectRaw("UPPER(currency) as asset,
                         category as direction,
                         SUM(amount) as total_volume,
                         SUM(charges) as total_charges,
                         COUNT(id) as transaction_count")
            ->groupByRaw('UPPER(currency), category')
            ->orderBy('asset')
            ->get();

        // 3. Month-Over-Month Platform Withdrawal Markup Split per Currency
        $monthlyEarnings = TransactionLog::where('category', 'crypto_withdrawal')
            ->where('status', 'successful')
            ->where('charges', '>', 0)
            ->where('created_at', '>=', Carbon::now()->subMonths(6))
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month, UPPER(currency) as currency, SUM(charges) as earnings")
            ->groupByRaw("DATE_FORMAT(created_at, '%Y-%m'), UPPER(currency)")
            ->orderBy('month', 'desc')
            ->orderBy('currency')
            ->get();

        $availableServices = config('crypto.wallets', []);

        return view('dashboard.revenues.crypto_inflow_outflow_transactions', compact(
            'successfulWithdrawalsCount',
            'successfulDepositsCount',
            'pendingWithdrawalsCount',
            'failedWithdrawalsCount',
            'assetMetrics',
            'monthlyEarnings',
            'availableServices'
        ));
    }

    public function cryptoTransactionData(Request $request)
    {
        if ($request->ajax()) {
            $query = TransactionLog::with(['user', 'quidaxTransaction'])
                ->whereIn('category', ['crypto_withdrawal', 'crypto_deposit']);

            if ($request->filled('status')) {
                $query->where('status', $request->status);
            }

            if ($request->filled('currency')) {
                $query->where('currency', strtoupper($request->currency));
            }

            // Optional filter: let admin filter by deposits vs withdrawals explicitly
            if ($request->filled('direction')) {
                $query->where('category', $request->direction);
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
                    $assetTicker = strtoupper((string) $log->currency);
                    $isDeposit = $log->category === 'crypto_deposit';
                    $grossVal = \App\Helpers\Utility::formatCrypto($log->amount) . ' ' . $assetTicker;

                    if ($isDeposit) {
                        return "<div><strong class='text-success'>+ {$grossVal}</strong></div>
                                <small class='text-muted d-block text-truncate' style='max-width: 180px;'>Hash: " . e($log->tx_hash ?? 'Internal') . "</small>";
                    }

                    if ($quidaxTx) {
                        $logPayload = is_array($log->payload)
                            ? $log->payload
                            : (json_decode((string) $log->payload, true) ?: []);
                        $txPayload = is_array($quidaxTx->payload)
                            ? $quidaxTx->payload
                            : (json_decode((string) $quidaxTx->payload, true) ?: []);

                        $netSentRaw = $logPayload['net_sent']
                            ?? ($txPayload['amount'] ?? ($txPayload['data']['amount'] ?? null));

                        if ($netSentRaw === null) {
                            $netSentRaw = max(0, (float) $log->amount - (float) $log->charges);
                        }

                        $netVal = \App\Helpers\Utility::formatCrypto($netSentRaw) . ' ' . $assetTicker;
                        $destination = e($quidaxTx->destination_address ?? 'External Wallet');

                        return "<div><strong class='text-danger'>- {$grossVal}</strong></div>
                                <small class='text-muted d-block'>Net Sent: {$netVal}</small>
                                <small class='text-info text-truncate d-block' style='max-width: 180px;'>To: {$destination}</small>";
                    }

                    return "<strong class='text-dark'>" . $grossVal . "</strong>";
                })
                ->editColumn('charges', function ($log) {
                    $chargeVal = (float)$log->charges;
                    if ($chargeVal <= 0) {
                        return '<span class="text-muted">—</span>';
                    }
                    return '<span class="text-success fw-bold">' . \App\Helpers\Utility::formatCrypto($log->charges) . ' ' . strtoupper($log->currency) . '</span>';
                })
                ->editColumn('category', function ($log) {
                    if ($log->category === 'crypto_deposit') {
                        return '<span class="badge bg-success text-white"><i class="mdi mdi-arrow-down-bold-circle"></i> INBOUND DEPOSIT</span>';
                    }
                    return '<span class="badge bg-secondary text-white"><i class="mdi mdi-arrow-up-bold-circle"></i> OUTBOUND PAYOUT</span>';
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
                        $rawPayload = json_encode(['message' => 'No active pipeline logs returned for this payload reference.']);
                    }

                    return '<button type="button" class="btn btn-sm btn-outline-dark view-payload-btn" data-payload="' . $this->resetHtmlAttributes($rawPayload) . '"><i class="mdi mdi-eye"></i> Payload</button>';
                })
                ->rawColumns(['user', 'amount', 'charges', 'category', 'status', 'action'])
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
