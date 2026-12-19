<?php

namespace App\Http\Controllers\v1\Admin\GiftCards;

use App\Http\Controllers\Controller;
use App\Models\TransactionLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class SogoGiftCardTransactionController extends Controller
{
    /**
     * Render Main Admin Gift Card Index Page.
     */
    public function getGiftCards()
    {
        $total_trades = TransactionLog::where('category', 'giftcard_sell')->count();
        $total_payout = TransactionLog::where('category', 'giftcard_sell')
            ->where('status', 'completed')
            ->sum('amount');
        $pending_trades = TransactionLog::where('category', 'giftcard_sell')
            ->where('status', 'pending')
            ->count();
        $failed_trades = TransactionLog::where('category', 'giftcard_sell')
            ->whereIn('status', ['failed', 'cancelled', 'rejected'])
            ->count();

        return view('dashboard.giftCard.sugo.metrics', compact(
            'total_trades',
            'total_payout',
            'pending_trades',
            'failed_trades'
        ));
    }

    /**
     * Server-Side DataTables Feed for Gift Card Sell Transactions.
     */
    public function getGiftCardsData(Request $request): JsonResponse
    {
        $query = TransactionLog::with('user')
            ->where('category', 'giftcard_sell')
            ->latest();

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
            ->editColumn('transaction_reference', fn($row) => '<code>' . e($row->transaction_reference) . '</code>')
            ->addColumn('user', function ($row) {
                return [
                    'name'  => $row->user ? ($row->user->first_name . ' ' . $row->user->last_name) : 'N/A',
                    'email' => $row->user->email ?? 'N/A',
                ];
            })
            ->addColumn('card_info', function ($row) {
                $payload = is_array($row->payload) ? $row->payload : json_decode($row->payload, true);
                $response = is_array($row->provider_response) ? $row->provider_response : json_decode($row->provider_response, true);

                $tradeData = $response['data'] ?? [];
                return [
                    'name'     => $tradeData['card_name'] ?? ucfirst($payload['slug'] ?? $payload['type_id'] ?? 'Gift Card'),
                    'country'  => $tradeData['card_country'] ?? ($payload['country'] ?? 'N/A'),
                    'type'     => strtoupper($tradeData['card_type'] ?? ($payload['card_type'] ?? 'N/A')),
                    'sub_type' => ucwords(str_replace('_', ' ', $tradeData['sub_type'] ?? ($payload['sub_type'] ?? 'No Receipt'))),
                ];
            })
            ->addColumn('face_value', function ($row) {
                $payload = is_array($row->payload) ? $row->payload : json_decode($row->payload, true);
                $curr = $payload['currency'] ?? 'USD';
                $amount = $payload['amount'] ?? 0;
                return $curr . ' ' . number_format((float)$amount, 2);
            })
            ->editColumn('amount', fn($row) => '₦' . number_format($row->amount, 2))
            ->editColumn('status', function ($row) {
                $badgeClass = match ($row->status) {
                    'completed', 'approved' => 'bg-success',
                    'pending'              => 'bg-warning text-dark',
                    'failed', 'rejected', 'cancelled' => 'bg-danger',
                    default                => 'bg-secondary',
                };
                return sprintf('<span class="badge %s">%s</span>', $badgeClass, strtoupper($row->status));
            })
            ->editColumn('created_at', fn($row) => $row->created_at->format('Y-m-d H:i:s'))
            ->addColumn('actions', function ($row) {
                return sprintf(
                    '<button type="button" class="btn btn-sm btn-info view-gc-details"
                    data-id="%s"
                    data-ref="%s"
                    data-user-name="%s"
                    data-user-email="%s"
                    data-payout="₦%s"
                    data-status="%s"
                    data-created="%s"
                    data-image="%s"
                    data-payload=\'%s\'
                    data-provider-response=\'%s\'>
                    <i class="uil-eye"></i> Audit & Provider Log
                </button>',
                    $row->id,
                    e($row->transaction_reference),
                    e($row->user ? ($row->user->first_name . ' ' . $row->user->last_name) : 'N/A'),
                    e($row->user->email ?? 'N/A'),
                    number_format($row->amount, 2),
                    e($row->status),
                    $row->created_at->format('Y-m-d H:i:s'),
                    e($row->image ?? ''),
                    e(json_encode($row->payload)),
                    e(json_encode($row->provider_response))
                );
            })
            ->rawColumns(['transaction_reference', 'status', 'actions'])
            ->make(true);
    }
}
