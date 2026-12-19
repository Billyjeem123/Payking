<?php

namespace App\Http\Controllers\v1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCryptoProviderRequest;
use App\Http\Requests\UpdateCryptoProviderRequest;
use App\Models\CryptoProvider;
use App\Models\CryptoTransaction;
use App\Models\TransactionLog;
use App\Models\User;
use App\Notifications\CryptoPayoutDeclinedNotification;
use App\Notifications\CryptoPayoutNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CryptoController extends Controller
{
    public function createProvider()
    {

        $providers = CryptoProvider::latest()->get();
        return view('dashboard.crypto.index', compact('providers'));
    }


    public function storeProvider(StoreCryptoProviderRequest $request)
    {
        $data = $request->validated();
        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('crypto_logos', 'public');
        }

        if ($request->hasFile('qr_code')) {
            $data['qr_code'] = $request->file('qr_code')->store('crypto_qrs', 'public');
        }
        CryptoProvider::create($data);

        return redirect()->back()->with('success', 'Crypto provider added successfully!');
    }

    public function destroyProvider($id)
    {
        $provider = CryptoProvider::findOrFail($id);

        if ($provider->image) {
            Storage::disk('public')->delete($provider->image);
        }
        if ($provider->qr_code) {
            Storage::disk('public')->delete($provider->qr_code);
        }

        $provider->delete();

        return redirect()->back()->with('success', 'Crypto provider deleted successfully!');
    }


    public function viewTransactions()
    {
        $stats = [
            'total_transactions' => CryptoTransaction::count(),
            'total_amount_usd'   => CryptoTransaction::sum('amount_usd'),
            'total_payout_ngn'   => CryptoTransaction::where('status', 'approved')->sum('expected_naira'),
            'pending_count'      => CryptoTransaction::where('status', 'pending')->count(),
            'declined_count'     => CryptoTransaction::where('status', 'declined')->count(),
        ];

        return view('dashboard.crypto.transactions', $stats);
    }

    public function allTransactionsData(Request $request)
    {
        $query = CryptoTransaction::with(['user:id,first_name,last_name,email', 'provider'])
            ->select('crypto_transactions.*'); // Explicit select to avoid column ambiguity

        return datatables()->eloquent($query)
            // 1. Transaction ID with Padding
            ->editColumn('id', fn($txn) => '#CRYP-' . str_pad($txn->id, 5, '0', STR_PAD_LEFT))

            // 2. User Details (Combined for easier JS rendering)
            ->addColumn('user_info', function ($txn) {
                $name = ($txn->user->first_name ?? 'N/A') . ' ' . ($txn->user->last_name ?? '');
                return "<strong>{$name}</strong><br><small class='text-muted'>{$txn->user->email}</small>";
            })

            // 3. Asset & Network Details
            ->addColumn('asset', function ($txn) {
                $name = $txn->provider->name ?? 'Unknown';
                $symbol = $txn->provider->symbol ?? '';
                return "<strong>{$name} ({$symbol})</strong><br><small>{$txn->provider->network}</small>";
            })

            // 4. Financial breakdown (Formatted as HTML for direct view)
            ->addColumn('amount_naira', fn($txn) => '₦' . number_format($txn->expected_naira, 2))
            ->addColumn('amount_usd', fn($txn) => '$' . number_format($txn->amount_usd, 2))

            // 5. Status Badge
            ->addColumn('status_formatted', function ($txn) {
                $class = match($txn->status) {
                    'approved' => 'success',
                    'pending'  => 'warning',
                    'declined' => 'danger',
                    default    => 'secondary'
                };
                return '<span class="badge bg-'.$class.'">'.ucfirst($txn->status).'</span>';
            })

            // 6. Actions (Blade Partial)
            ->addColumn('actions', function ($txn) {
                return view('dashboard.crypto.actions', compact('txn'))->render();
            })

            /* --- SEARCH LOGIC (Fixes the "Unknown Column" Error) --- */

            ->filterColumn('user_info', function($query, $keyword) {
                $query->whereHas('user', function($q) use ($keyword) {
                    $q->whereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$keyword}%"])
                        ->orWhere('email', 'like', "%{$keyword}%");
                });
            })

            ->filterColumn('asset', function($query, $keyword) {
                $query->whereHas('provider', function($q) use ($keyword) {
                    $q->where('name', 'like', "%{$keyword}%")
                        ->orWhere('symbol', 'like', "%{$keyword}%");
                });
            })

            ->filterColumn('id', function($query, $keyword) {
                $id = str_ireplace('#CRYP-', '', $keyword);
                $query->where('id', 'like', "%{$id}%");
            })

            ->rawColumns(['user_info', 'asset', 'status_formatted', 'actions'])
            ->make(true);
    }





    public function approveTransaction($id)
    {
        try {

            $transaction = DB::transaction(function () use ($id) {

                $transaction = CryptoTransaction::with('user.wallet', 'provider')
                    ->lockForUpdate()
                    ->findOrFail($id);

                if ($transaction->status !== 'pending') {
                    throw new \Exception('Transaction already processed.');
                }

                $this->createCryptoTransactionLog($transaction->user, $transaction);

                // Optional: credit wallet
                 $transaction->user->wallet->increment('amount', $transaction->expected_naira);

                $transaction->update([
                    'status'  => 'approved',
                    'processed_at' => now()
                ]);

                return $transaction;
            });

            $transaction->user->notify(new CryptoPayoutNotification($transaction));

            return redirect()->back()->with(
                'success',
                'Order Approved! ₦' . number_format($transaction->expected_naira, 2) .
                ' has been credited to ' . $transaction->user->first_name
            );

        } catch (\Exception $e) {
            return back()->with('error', 'Approval failed: ' . $e->getMessage());
        }
    }





    /**
     * Create transaction log for Crypto Payout
     */
    private function createCryptoTransactionLog(User $user, $transaction, string $status = 'completed')
    {
        $wallet = $user->wallet;
        $payoutAmount = $transaction->expected_naira;

        return TransactionLog::create([
            'user_id'               => $user->id,
            'wallet_id'             => $wallet->id,
            'type'                  => 'credit', // It's a payout to the user
            'category'              => 'crypto_exchange',
            'amount'                => $payoutAmount,
            'transaction_reference' => 'CRYP-' . $transaction->id,
            'service_type'          => 'crypto_sell',
            'amount_before'         => $wallet->amount, // Balance BEFORE increment
            'amount_after'          => $wallet->amount + $payoutAmount, // Balance AFTER increment
            'status'                => $status,
            'idempotency_key'       => 'crypto_' . $transaction->id, // Prevents double logging
            'provider'              => $transaction->provider->name, // e.g., Bitcoin or USDT
            'channel'               => 'crypto_wallet',
            'currency'              => 'NGN',
            'image'                 => $transaction->provider->image, // Uses the logo you uploaded earlier
            'description'           => 'Payout for ' . $transaction->amount_usd . ' USD ' . $transaction->provider->symbol . ' sell',
            'payload'               => [
                'provider_id' => $transaction->provider_id,
                'rate'        => $transaction->rate_at_time,
                'usd_amount'  => $transaction->amount_usd,
                'network'     => $transaction->provider->network,
                'hash'        => $transaction->transaction_hash
            ],
        ]);
    }


    public function update(UpdateCryptoProviderRequest $request, $id)
    {
        $provider = CryptoProvider::findOrFail($id);

        $validated = $request->validated();

        if ($request->hasFile('image')) {
            // delete old image safely
            if ($provider->image) {
                Storage::disk('public')->delete($provider->image);
            }

            $validated['image'] = $request->file('image')->store('crypto_logos', 'public');

        }

        $provider->update($validated);

        return back()->with('success', "{$provider->name} updated successfully!");
    }


    public function rejectTransaction(Request $request, $id)
    {
        $request->validate([
            'reason' => 'required|string|max:500'
        ]);

        $txn = CryptoTransaction::findOrFail($id);

        if ($txn->status !== 'pending') {
            return back()->with('error', 'Transaction already processed');
        }
        $txn->user->notify(new CryptoPayoutDeclinedNotification($txn));

        $txn->update([
            'status' => 'declined',
            'rejection_reason' => $request->reason
        ]);

        return back()->with('success', 'Transaction rejected successfully');
    }




    public function updateSettings(Request $request)
    {
        $request->validate([
            'service_id' => 'required|string',
            'transfer_fee' => 'required|numeric',
            'wallet_address' => 'required|string',
            'minimum_amount' => 'required',
            'withdrawal_fee' => 'required|numeric'
        ]);

        CryptoProvider::updateOrCreate(
            ['service_id' => $request->service_id],
            [
                'transfer_fee' => $request->transfer_fee,
                'wallet_address' => $request->wallet_address,
                'withdrawal_fee' => $request->withdrawal_fee,
                'minimum_amount' => $request->minimum_amount
            ]
        );

        return redirect()->back()->with('success', 'Provider configurations saved successfully.');
    }




}
