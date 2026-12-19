<?php

namespace App\Http\Controllers\v1\Admin\Crypto;

use App\Helpers\CryptoToCash;
use App\Http\Controllers\Controller;
use App\Models\CryptoToCashDepositAddress;
use App\Models\TransactionLog;
use App\Models\UnallocatedCryptoDeposit;
use App\Services\BreetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class CryptoTransactionController extends Controller
{
    // --- VIEWS ---

    public function cryptoSetup(): View
    {
        return view('dashboard.transactions.crypto_setup');
    }

    public function allTransactions(): View
    {
        return $this->renderTransactionView('all', 'All Crypto Conversions');
    }

    public function pendingTransactions(): View
    {
        return $this->renderTransactionView('pending', 'Pending Crypto Conversions');
    }

    public function successfulTransactions(): View
    {
        return $this->renderTransactionView('successful', 'Successful Crypto Conversions');
    }

    public function failedTransactions(): View
    {
        return $this->renderTransactionView('failed', 'Failed Crypto Conversions');
    }

    public function flaggedTransactions(): View
    {
        return $this->renderTransactionView('flagged', 'Flagged Crypto Deposits (Below Min / Under Review)');
    }

    /**
     * Resolve a Breet below-minimum flagged deposit by paying the resolution fee
     * (verifies status=flagged & passAMLCheck=true per docs/Crypto/deposit.md).
     */
    public function resolveFlaggedDeposit(Request $request, int $id, BreetService $breetService): JsonResponse
    {
        $tx = TransactionLog::where('id', $id)
            ->where('service_type', 'crypto_deposit')
            ->where('provider', 'breet')
            ->first();

        if (!$tx) {
            return response()->json(['success' => false, 'message' => 'Breet transaction not found.'], 404);
        }

        if ($tx->status !== 'flagged') {
            return response()->json(['success' => false, 'message' => "Transaction is not flagged (current status: {$tx->status})."], 422);
        }

        $tradeId = (string) ($tx->vtpass_transaction_id ?: $tx->transaction_reference);
        $remote = $breetService->fetchTransactionById($tradeId);

        if (!$remote) {
            return response()->json(['success' => false, 'message' => 'Unable to fetch trade status from Breet right now.'], 502);
        }

        $remoteStatus = strtolower((string) ($remote['status'] ?? ''));
        $passAml      = (bool) ($remote['passAMLCheck'] ?? false);

        if ($remoteStatus !== 'flagged' || !$passAml) {
            return response()->json([
                'success' => false,
                'message' => 'This deposit is not eligible for fee resolution (must be flagged and pass AML check).',
            ], 422);
        }

        $result = $breetService->completeFlaggedDeposit($tradeId);

        if (!$result['success']) {
            CryptoToCash::error('Admin failed to resolve flagged Breet deposit', [
                'transaction_id' => $tx->id,
                'trade_id'       => $tradeId,
                'response'       => $result,
            ]);

            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Breet rejected the resolution request.',
            ], 400);
        }

        CryptoToCash::log('Admin triggered Breet resolution fee for flagged deposit', [
            'admin_email'    => auth()->guard('admin')->user()->email ?? 'unknown',
            'transaction_id' => $tx->id,
            'trade_id'       => $tradeId,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Resolution fee paid on Breet. The user will be credited automatically once Breet fires trade.completed.',
        ]);
    }

    public function depositAddresses(): View
    {
        $stats = [
            'total_addresses'  => CryptoToCashDepositAddress::count(),
            'active_addresses' => CryptoToCashDepositAddress::where('is_active', true)->count(),
        ];

        return view('dashboard.crypto.addresses', $stats);
    }

    private function renderTransactionView(string $status, string $title): View
    {
        $baseQuery = TransactionLog::where('service_type', 'crypto_deposit');

        // Successful query clone for financial aggregations
        $successfulQuery = (clone $baseQuery)->where('status', 'successful');

        $stats = [
            'total_conversions'    => $successfulQuery->count(),
            'total_net_payout'     => (float) $successfulQuery->sum('amount'),
            'total_charges_earned' => (float) $successfulQuery->sum('charges'),
            'total_external_bank'  => (float) (clone $successfulQuery)->where('category', 'crypto_offramp_bank')->sum('amount'),
            'total_inapp_wallet'   => (float) (clone $successfulQuery)->where('category', 'crypto_offramp')->sum('amount'),
            'pending_count'        => (clone $baseQuery)->where('status', 'pending')->count(),
            'flagged_count'        => (clone $baseQuery)->where('status', 'flagged')->count(),
            'failed_count'         => (clone $baseQuery)->whereIn('status', ['failed', 'refunded'])->count(),
            'current_status'       => $status,
            'page_title'           => $title,
        ];

        return view('dashboard.transactions.crypto-transactions', $stats);
    }

    // --- DATATABLES AJAX ENDPOINT ---

    public function getCryptoTransactionsData(Request $request): JsonResponse
    {
        $query = TransactionLog::where('service_type', 'crypto_deposit')
            ->with(['user', 'wallet'])
            ->select('transaction_logs.*');

        // Apply Status Filter
        if ($request->filled('status') && $request->status !== 'all') {
            if ($request->status === 'failed') {
                $query->whereIn('status', ['failed', 'refunded']);
            } else {
                $query->where('status', $request->status);
            }
        }

        // Apply Route Filter (External Bank vs In-App Wallet)
        if ($request->filled('route') && $request->route !== 'all') {
            $query->where('category', $request->route);
        }

        // Apply Provider Filter (Breet vs Sogo)
        if ($request->filled('provider') && $request->provider !== 'all') {
            $query->where('provider', strtolower($request->provider));
        }

        // Apply Date Filters
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        return DataTables::of($query)
            ->editColumn('id', fn($row) => "#TXN" . $row->id)
            ->addColumn('user', fn($row) => [
                'name'  => $row->user->name ?? 'N/A',
                'email' => $row->user->email ?? 'N/A',
            ])
            ->addColumn('amount_formatted', function ($row) {
                $payload = is_string($row->payload) ? json_decode($row->payload, true) : ($row->payload ?? []);
                $gross = (float) ($payload['gross_amount'] ?? $row->amount);
                $charges = (float) ($row->charges ?? $payload['platform_charge'] ?? 0);
                $net = (float) $row->amount;

                return [
                    'gross'   => number_format($gross, 2),
                    'charges' => number_format($charges, 2),
                    'net'     => number_format($net, 2),
                    'before'  => number_format((float) $row->amount_before, 2),
                    'after'   => number_format((float) $row->amount_after, 2),
                ];
            })
            ->addColumn('crypto_details', function ($row) {
                $payload = is_string($row->payload) ? json_decode($row->payload, true) : ($row->payload ?? []);
                $usdVal  = $payload['amount_usd'] ?? $payload['amountInUSD'] ?? null;

                return [
                    'asset'         => strtoupper($payload['asset'] ?? 'USDT'),
                    'crypto_amount' => \App\Helpers\Utility::formatCrypto($payload['crypto_amount'] ?? '0'),
                    'amount_usd'    => is_numeric($usdVal) ? number_format((float) $usdVal, 2) : null,
                    'network'       => strtoupper($payload['network'] ?? 'TRC20'),
                    'tx_hash'       => $payload['tx_hash'] ?? $row->transaction_reference,
                ];
            })
            ->addColumn('payout_route', function ($row) {
                $payload = is_string($row->payload) ? json_decode($row->payload, true) : ($row->payload ?? []);
                $fallback = $payload['fallback_triggered'] ?? false;

                if ($fallback) {
                    return [
                        'type' => 'In-App Wallet (Fallback)',
                        'badge' => 'bg-warning text-dark',
                        'icon'  => 'uil-exclamation-triangle',
                        'bank'  => $payload['bank_details']['account_number'] ?? null,
                    ];
                }

                if ($row->category === 'crypto_offramp_bank') {
                    return [
                        'type'      => 'External Bank',
                        'badge'     => 'bg-info',
                        'icon'      => 'uil-bank',
                        'bank'      => $payload['bank_details']['account_number'] ?? null,
                        'bank_name' => $payload['bank_details']['bank_name'] ?? null,
                    ];
                }

                return [
                    'type' => 'In-App Wallet',
                    'badge' => 'bg-primary',
                    'icon'  => 'uil-wallet',
                    'bank'  => null,
                ];
            })
            ->editColumn('status', function ($row) {
                $status = strtolower((string) $row->status);
                if ($status === 'flagged') {
                    $payload = is_string($row->payload) ? json_decode($row->payload, true) : ($row->payload ?? []);
                    $sub = strtolower((string) ($payload['sub_status'] ?? 'flagged'));
                    $label = $sub === 'under_review' ? 'Flagged (Review)' : 'Flagged (Below Min)';
                    return '<span class="badge bg-warning text-dark">' . e($label) . '</span>';
                }

                $badgeClass = match ($status) {
                    'successful', 'completed' => 'bg-success',
                    'pending'                 => 'bg-warning text-dark',
                    default                   => 'bg-danger',
                };
                return sprintf('<span class="badge %s">%s</span>', $badgeClass, ucfirst($row->status));
            })
            ->editColumn('created_at', fn($row) => $row->created_at->format('Y-m-d H:i:s'))
            ->addColumn('actions', function ($row) {
                $payload = is_string($row->payload) ? json_decode($row->payload, true) : ($row->payload ?? []);
                $providerResponse = is_array($row->provider_response)
                    ? json_encode($row->provider_response)
                    : ($row->provider_response ?? '');

                $gross = (float) ($payload['gross_amount'] ?? $row->amount);
                $charges = (float) ($row->charges ?? $payload['platform_charge'] ?? 0);

                $viewBtn = sprintf(
                    '<button type="button" class="btn btn-sm btn-info view-transaction"
                        data-id="%s"
                        data-reference="%s"
                        data-user="%s"
                        data-email="%s"
                        data-provider="%s"
                        data-channel="%s"
                        data-gross="%s"
                        data-charges="%s"
                        data-net="%s"
                        data-before="%s"
                        data-after="%s"
                        data-currency="%s"
                        data-status="%s"
                        data-service="%s"
                        data-description="%s"
                        data-asset="%s"
                        data-crypto-amount="%s"
                        data-network="%s"
                        data-tx-hash="%s"
                        data-fallback="%s"
                        data-category="%s"
                        data-created="%s"
                        data-updated="%s"
                        data-provider-response=\'%s\'>
                        <i class="uil-eye"></i> View
                    </button>',
                    $row->id,
                    e($row->transaction_reference),
                    e($row->user->name ?? 'N/A'),
                    e($row->user->email ?? 'N/A'),
                    e($row->provider ?? 'Sogo'),
                    e($row->channel ?? 'Crypto'),
                    number_format($gross, 2),
                    number_format($charges, 2),
                    number_format((float)$row->amount, 2),
                    number_format((float) $row->amount_before, 2),
                    number_format((float) $row->amount_after, 2),
                    e($row->currency ?? 'NGN'),
                    e($row->status),
                    e($row->service_type),
                    e($row->description),
                    e(strtoupper($payload['asset'] ?? 'USDT')),
                    e($payload['crypto_amount'] ?? '0.00'),
                    e(strtoupper($payload['network'] ?? 'TRC20')),
                    e($payload['tx_hash'] ?? $row->transaction_reference),
                    ($payload['fallback_triggered'] ?? false) ? 'yes' : 'no',
                    e($row->category),
                    $row->created_at->format('Y-m-d H:i:s'),
                    $row->updated_at->format('Y-m-d H:i:s'),
                    e($providerResponse)
                );

                $subStatus = strtolower((string) ($payload['sub_status'] ?? 'flagged'));
                if ($row->status === 'flagged' && strtolower((string) $row->provider) === 'breet' && $subStatus !== 'under_review') {
                    $resolveUrl = route('crypto.transactions.resolve-flagged', $row->id);
                    $viewBtn .= sprintf(
                        ' <button type="button" class="btn btn-sm btn-warning resolve-flagged-btn" data-url="%s" data-ref="%s"><i class="uil-check-circle"></i> Resolve w/ Fee</button>',
                        e($resolveUrl),
                        e($row->transaction_reference)
                    );
                }

                return $viewBtn;
            })
            ->rawColumns(['status', 'actions'])
            ->make(true);
    }

    public function getDepositAddressesData(Request $request): JsonResponse
    {
        $query = CryptoToCashDepositAddress::with('user')->select('crypto_to_cash_deposit_address.*');

        return DataTables::of($query)
            ->addColumn('user', fn($row) => [
                'name'  => $row->user ? trim(($row->user->first_name ?? '') . ' ' . ($row->user->last_name ?? '')) ?: ($row->user->name ?? 'N/A') : 'N/A',
                'email' => $row->user->email ?? 'N/A',
            ])
            ->editColumn('provider', fn($row) => '<span class="badge bg-dark">' . e(strtoupper($row->provider ?? 'SOGO')) . '</span>')
            ->editColumn('asset', fn($row) => strtoupper($row->asset))
            ->editColumn('network', fn($row) => strtoupper($row->network ?? 'N/A'))
            ->editColumn('is_active', function ($row) {
                return $row->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-secondary">Inactive</span>';
            })
            ->editColumn('created_at', fn($row) => $row->created_at->format('Y-m-d H:i:s'))
            ->addColumn('actions', function ($row) {
                $deleteUrl = route('crypto.deposit.addresses.delete', $row->id);
                return sprintf(
                    '<button type="button" class="btn btn-sm btn-outline-danger delete-address-btn" data-url="%s" data-address="%s"><i class="uil-trash-alt me-1"></i>Delete</button>',
                    e($deleteUrl),
                    e($row->address)
                );
            })
            ->rawColumns(['provider', 'is_active', 'actions'])
            ->make(true);
    }

    public function deleteDepositAddress(Request $request, int $id)
    {
        $address = CryptoToCashDepositAddress::find($id);

        if (!$address) {
            if ($request->expectsJson()) {
                return response()->json(['status' => false, 'message' => 'Deposit address not found.'], 404);
            }
            return back()->with('error', 'Deposit address not found.');
        }

        $deletedMeta = [
            'id'       => $address->id,
            'user_id'  => $address->user_id,
            'provider' => $address->provider,
            'asset'    => $address->asset,
            'network'  => $address->network,
            'address'  => $address->address,
        ];

        $address->delete();

        \App\Helpers\Web3Logger::log('Admin deleted crypto deposit address', $deletedMeta);

        if ($request->expectsJson()) {
            return response()->json([
                'status'  => true,
                'message' => 'Deposit address deleted successfully.',
            ], 200);
        }

        return back()->with('success', 'Deposit address deleted successfully.');
    }

    public function unallocatedDeposits(): View
    {
        $stats = [
            'total_unallocated' => UnallocatedCryptoDeposit::count(),
            'pending_review'    => UnallocatedCryptoDeposit::where('status', 'pending_review')->count(),
            'manually_resolved' => UnallocatedCryptoDeposit::where('status', 'manually_resolved')->count(),
            'total_ngn_value'   => (float) UnallocatedCryptoDeposit::where('status', 'pending_review')->sum('ngn_amount'),
            'page_title'        => 'Unallocated Crypto Deposits',
        ];

        return view('dashboard.crypto.unallocated', $stats);
    }


    public function getUnallocatedDepositsData(Request $request): JsonResponse
    {
        $query = UnallocatedCryptoDeposit::with('resolvedBy')->select('unallocated_crypto_deposits.*');

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        return DataTables::of($query)
            ->editColumn('id', fn($row) => "#UNC-" . $row->id)
            ->editColumn('event_id', fn($row) => '<code>' . e($row->event_id ?? 'N/A') . '</code>')
            ->editColumn('deposit_tx_hash', fn($row) => '<code>' . e($row->deposit_tx_hash ?? 'N/A') . '</code>')
            ->addColumn('crypto_info', function ($row) {
                return sprintf(
                    '<span class="fw-semibold text-dark font-monospace">%s</span> <span class="badge bg-dark">%s</span><br><small class="text-muted">Network: %s</small>',
                    \App\Helpers\Utility::formatCrypto($row->crypto_amount),
                    e(strtoupper($row->asset)),
                    e(strtoupper($row->network))
                );
            })
            ->editColumn('ngn_amount', fn($row) => '<strong>₦' . number_format((float) $row->ngn_amount, 2) . '</strong>')
            ->editColumn('reason', function ($row) {
                $badge = match ($row->reason) {
                    'NO_MATCHING_INTENT'       => 'bg-danger',
                    'MULTIPLE_INTENT_MATCHES' => 'bg-warning text-dark',
                    default                   => 'bg-secondary'
                };
                return sprintf('<span class="badge %s">%s</span>', $badge, e(str_replace('_', ' ', $row->reason)));
            })
            ->editColumn('status', function ($row) {
                $badge = match ($row->status) {
                    'pending_review'    => 'bg-danger text-white',
                    'manually_resolved' => 'bg-success text-white',
                    default             => 'bg-secondary'
                };
                return sprintf('<span class="badge %s">%s</span>', $badge, strtoupper(str_replace('_', ' ', $row->status)));
            })
            ->addColumn('resolved_by_name', fn($row) => $row->resolvedBy->name ?? 'N/A')
            ->editColumn('created_at', fn($row) => $row->created_at->format('Y-m-d H:i:s'))
            ->addColumn('actions', function ($row) {
                $rawPayload = is_array($row->raw_payload)
                    ? json_encode($row->raw_payload)
                    : ($row->raw_payload ?? '');

                return sprintf(
                    '<button type="button" class="btn btn-sm btn-info view-unallocated"
                        data-id="%s"
                        data-event-id="%s"
                        data-hash="%s"
                        data-asset="%s"
                        data-network="%s"
                        data-crypto-amount="%s"
                        data-ngn-amount="%s"
                        data-reason="%s"
                        data-status="%s"
                        data-resolver="%s"
                        data-created="%s"
                        data-payload=\'%s\'>
                        <i class="uil-eye"></i> View
                    </button>',
                    $row->id,
                    e($row->event_id ?? 'N/A'),
                    e($row->deposit_tx_hash ?? 'N/A'),
                    e(strtoupper($row->asset)),
                    e(strtoupper($row->network)),
                    \App\Helpers\Utility::formatCrypto($row->crypto_amount),
                    number_format((float) $row->ngn_amount, 2),
                    e($row->reason),
                    e($row->status),
                    e($row->resolvedBy->name ?? 'N/A'),
                    $row->created_at->format('Y-m-d H:i:s'),
                    e($rawPayload)
                );
            })
            ->rawColumns(['event_id', 'deposit_tx_hash', 'crypto_info', 'ngn_amount', 'reason', 'status', 'actions'])
            ->make(true);
    }


}
