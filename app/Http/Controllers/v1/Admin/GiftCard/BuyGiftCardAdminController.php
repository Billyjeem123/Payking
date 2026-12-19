<?php

namespace App\Http\Controllers\v1\Admin\GiftCard;

use App\Http\Controllers\Controller;
use App\Models\BuyGiftCardProfit;
use App\Models\Settings;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

class BuyGiftCardAdminController extends Controller
{
    /**
     * View Buy GiftCard Dashboard & DataTables Interface
     */
    public function viewTransactions(Request $request)
    {
        $activeTab = $request->get('status', 'all');

        $stats = [
            'total_transactions' => BuyGiftCardProfit::count(),
            'total_volume_ngn'   => BuyGiftCardProfit::where('status', 'completed')->sum('user_charged_ngn'),
            'total_profit_ngn'   => BuyGiftCardProfit::where('status', 'completed')->sum('profit_ngn'),
            'completed_count'    => BuyGiftCardProfit::where('status', 'completed')->count(),
            'processing_count'   => BuyGiftCardProfit::where('status', 'processing')->count(),
            'refunded_count'     => BuyGiftCardProfit::whereIn('status', ['failed', 'refunded'])->count(),
            'page_title'         => 'Buy GiftCard Purchase Records',
            'active_tab'         => $activeTab,
        ];

        return view('dashboard.buy_giftcards.transactions', $stats);
    }

    /**
     * DataTables AJAX Endpoint for Buy GiftCard Purchases
     */
    public function allTransactionsData(Request $request)
    {
        $status = $request->get('status', 'all');

        $query = BuyGiftCardProfit::with(['user:id,first_name,last_name,email', 'transactionLog'])
            ->select('buy_gift_card_profits.*');

        // Apply Tab Filter
        if ($status === 'completed') {
            $query->where('buy_gift_card_profits.status', 'completed');
        } elseif ($status === 'processing') {
            $query->where('buy_gift_card_profits.status', 'processing');
        } elseif ($status === 'refunded') {
            $query->whereIn('buy_gift_card_profits.status', ['failed', 'refunded']);
        }

        return DataTables::eloquent($query)
            // 1. Transaction Reference Formatting
            ->editColumn('transaction_reference', function ($txn) {
                $provRef = e($txn->provider_reference ?? 'Pending');
                return "<code>{$txn->transaction_reference}</code><br><small class='text-muted'>Sogo: {$provRef}</small>";
            })

            // 2. User Details Column
            ->addColumn('user_info', function ($txn) {
                $name = e(($txn->user->first_name ?? 'N/A') . ' ' . ($txn->user->last_name ?? ''));
                $email = e($txn->user->email ?? 'N/A');
                return "<strong>{$name}</strong><br><small class='text-muted'>{$email}</small>";
            })

            // 3. Product & Card Details
            ->addColumn('product_details', function ($txn) {
                $pName = e($txn->product_name ?? 'Gift Card');
                $face  = number_format($txn->face_value, 2);
                return "<strong>{$pName}</strong><br><small class='text-muted'>{$txn->currency_code} {$face} (Qty: {$txn->quantity})</small>";
            })

            // 4. Financial Breakdown
            ->addColumn('provider_cost', fn($txn) => '₦' . number_format($txn->provider_cost_ngn, 2))
            ->addColumn('user_charged', fn($txn) => '₦' . number_format($txn->user_charged_ngn, 2))
            ->addColumn('profit_ngn_formatted', fn($txn) => '<strong class="text-success">₦' . number_format($txn->profit_ngn, 2) . '</strong>')

            // 5. Status Badge Formatting (Directly edit 'status')
            ->editColumn('status', function ($txn) {
                $class = match($txn->status) {
                    'completed'  => 'success',
                    'processing' => 'warning',
                    'failed', 'refunded' => 'danger',
                    default      => 'secondary'
                };
                return '<span class="badge bg-'.$class.'">'.strtoupper($txn->status).'</span>';
            })

            // 6. Purchased Date
            ->editColumn('created_at', fn($txn) => $txn->created_at ? $txn->created_at->format('Y-m-d H:i') : 'N/A')

            // 7. Actions Modal Trigger Payload
            ->addColumn('actions', function ($txn) {
                $payload = json_encode([
                    'ref'           => $txn->transaction_reference,
                    'prov_ref'      => $txn->provider_reference ?? 'N/A',
                    'user'          => ($txn->user->first_name ?? '') . ' ' . ($txn->user->last_name ?? '') . ' (' . ($txn->user->email ?? '') . ')',
                    'product'       => $txn->product_name,
                    'face_value'    => $txn->currency_code . ' ' . number_format($txn->face_value, 2) . ' (Qty: ' . $txn->quantity . ')',
                    'cost'          => '₦' . number_format($txn->provider_cost_ngn, 2),
                    'charged'       => '₦' . number_format($txn->user_charged_ngn, 2),
                    'profit'        => '₦' . number_format($txn->profit_ngn, 2),
                    'markup'        => $txn->markup_percentage . '%',
                    'status'        => strtoupper($txn->status),
                    'date'          => $txn->created_at ? $txn->created_at->format('F d, Y h:i A') : 'N/A',
                    'provider_resp' => $txn->transactionLog->provider_response ?? null,
                ]);

                return '
                <button type="button" class="btn btn-sm btn-outline-info view-buy-details-btn" data-payload=\'' . e($payload) . '\'>
                    <i class="uil-eye me-1"></i> Details
                </button>';
            })

            /* --- SEARCH LOGIC FILTER COLUMNS --- */

            ->filterColumn('user_info', function($query, $keyword) {
                $query->whereHas('user', function($q) use ($keyword) {
                    $q->whereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$keyword}%"])
                        ->orWhere('email', 'like', "%{$keyword}%");
                });
            })

            ->filterColumn('product_details', function($query, $keyword) {
                $query->where('buy_gift_card_profits.product_name', 'like', "%{$keyword}%")
                    ->orWhere('buy_gift_card_profits.currency_code', 'like', "%{$keyword}%");
            })

            ->filterColumn('transaction_reference', function($query, $keyword) {
                $query->where('buy_gift_card_profits.transaction_reference', 'like', "%{$keyword}%")
                    ->orWhere('buy_gift_card_profits.provider_reference', 'like', "%{$keyword}%");
            })

            ->rawColumns(['transaction_reference', 'user_info', 'product_details', 'profit_ngn_formatted', 'status', 'actions'])
            ->make(true);
    }

    /**
     * Save / Update Global Buy GiftCard Markup Percentage
     */
    public function saveBuyGiftCardMarkupPrice(Request $request)
    {
        try {
            $validated = $request->validate([
                'buy_giftcard_markup_price' => 'required|numeric|min:0|max:100'
            ]);

            $percentage = number_format((float)$validated['buy_giftcard_markup_price'], 2, '.', '');

            // Save setting with key 'buy_giftcard_markup_price'
            Settings::set('buy_giftcard_markup_price', $percentage);

            $message = "Buy GiftCard markup percentage updated successfully to " . $percentage . "%.";

            return redirect()->back()->with('success', $message);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'An error occurred while updating the markup rate: ' . $e->getMessage());
        }
    }
}
