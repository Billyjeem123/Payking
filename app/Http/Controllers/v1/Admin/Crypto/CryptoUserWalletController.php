<?php

namespace App\Http\Controllers\v1\Admin\Crypto;

use App\Helpers\Utility;
use App\Helpers\Web3Logger;
use App\Http\Controllers\Controller;
use App\Models\CryptoToCashDepositAddress;
use App\Models\QuidaxWallet;
use App\Models\TransactionLog;
use App\Models\User;
use App\Services\QuidaxFeeSweepService;
use App\Services\QuidaxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class CryptoUserWalletController extends Controller
{
    private const SCALE = 8;

    public function __construct(
        private QuidaxService $quidaxService,
        private QuidaxFeeSweepService $feeSweepService,
    ) {
    }

    /**
     * List all users with quick overview of NGN Wallet, Quidax Crypto Wallets, and Virtual Cards.
     */
    public function index(Request $request): View
    {
        $filter = (string) $request->query('filter', 'all');

        $stats = [
            'total_users'        => User::count(),
            'quidax_mapped'      => User::whereHas('quidaxAccount')->count(),
            'users_with_vcards'  => User::whereHas('virtual_cards')->count(),
            'wallets_with_drift' => QuidaxWallet::whereNotNull('provider_reported_balance')
                ->whereRaw('ABS((COALESCE(amount, 0) + COALESCE(unswept_platform_fees, 0)) - COALESCE(provider_reported_balance, 0)) > 0.00000001')
                ->count(),
        ];

        return view('dashboard.crypto.users_wallets', compact('stats', 'filter'));
    }

    /**
     * Server-side DataTables JSON endpoint for Crypto Users & Wallets.
     */
    public function data(Request $request): JsonResponse
    {
        $filter = (string) $request->query('filter', 'all');

        $query = User::query()
            ->select('users.*')
            ->with(['wallet', 'quidaxAccount', 'usdtWallet', 'cryptoSetting'])
            ->withCount(['quidaxWallet', 'virtual_cards']);

        if ($filter === 'quidax_only') {
            $query->whereHas('quidaxAccount');
        } elseif ($filter === 'with_drift') {
            $query->whereHas('quidaxWallet', function ($q) {
                $q->whereNotNull('provider_reported_balance')
                    ->whereRaw('ABS((COALESCE(amount, 0) + COALESCE(unswept_platform_fees, 0)) - COALESCE(provider_reported_balance, 0)) > 0.00000001');
            });
        }

        return DataTables::of($query)
            ->filter(function ($q) use ($request) {
                $search = trim((string) data_get($request->input('search'), 'value', ''));
                if ($search !== '') {
                    $q->where(function ($sub) use ($search) {
                        $sub->where('users.first_name', 'like', "%{$search}%")
                            ->orWhere('users.last_name', 'like', "%{$search}%")
                            ->orWhere('users.email', 'like', "%{$search}%")
                            ->orWhere('users.phone', 'like', "%{$search}%")
                            ->orWhereHas('quidaxAccount', function ($qa) use ($search) {
                                $qa->where('quidax_user_id', 'like', "%{$search}%");
                            });
                    });
                }
            })
            ->addColumn('user', function (User $u) {
                $fullName = trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) ?: ($u->name ?? 'User #' . $u->id);

                return '<strong>' . e($fullName) . '</strong>'
                    . '<small class="text-muted d-block">' . e($u->email ?? 'N/A') . '</small>';
            })
            ->addColumn('ngn_wallet', function (User $u) {
                return '<strong>₦' . number_format((float) ($u->wallet->amount ?? 0), 2) . '</strong>';
            })
            ->addColumn('quidax_account', function (User $u) {
                if ($u->quidaxAccount) {
                    return '<code>' . e($u->quidaxAccount->quidax_user_id) . '</code>';
                }

                return '<span class="text-muted">Not mapped</span>';
            })
            ->addColumn('quidax_wallets', function (User $u) {
                $count = (int) $u->quidax_wallet_count;
                $color = $count > 0 ? 'primary' : 'secondary';

                return '<span class="badge bg-' . $color . '">' . $count . ' ' . Str::plural('wallet', $count) . '</span>';
            })
            ->addColumn('virtual_cards', function (User $u) {
                $count = (int) $u->virtual_cards_count;
                $html = '<span class="badge bg-info text-dark">' . $count . ' ' . Str::plural('card', $count) . '</span>';

                if ($u->usdtWallet) {
                    $html .= '<small class="d-block text-muted">USDT: ' . number_format((float) ($u->usdtWallet->balance ?? 0), 4) . '</small>';
                }

                return $html;
            })
            ->addColumn('crypto_to_cash', function (User $u) {
                $dest  = $u->cryptoSetting->settlement_destination ?? 'in_app';
                $color = $dest === 'external_bank' ? 'info' : 'secondary';
                $label = $dest === 'external_bank' ? 'External Bank' : 'In-App Wallet';

                return '<span class="badge bg-' . $color . '">' . $label . '</span>';
            })
            ->addColumn('action', function (User $u) {
                $url = route('crypto.users.wallets.show', $u->id);

                return '<a href="' . e($url) . '" class="btn btn-sm btn-primary">'
                    . '<i class="ri-eye-line me-1"></i> View Details</a>';
            })
            ->rawColumns(['user', 'ngn_wallet', 'quidax_account', 'quidax_wallets', 'virtual_cards', 'crypto_to_cash', 'action'])
            ->make(true);
    }

    /**
     * Detailed wallet breakdown for a single user: NGN wallet, Quidax crypto wallets (local vs provider),
     * USD virtual cards / virtual wallet, and crypto-to-cash deposit addresses.
     */
    public function show(int $id): View
    {
        $user = User::with([
            'wallet',
            'quidaxAccount',
            'quidaxWallet' => fn ($q) => $q->orderBy('currency'),
            'virtual_cards',
            'usdtWallet',
            'cryptoSetting',
        ])->findOrFail($id);

        $depositAddresses = CryptoToCashDepositAddress::where('user_id', $user->id)
            ->latest('id')
            ->get();

        $openQuidaxCurrencies = TransactionLog::where('user_id', $user->id)
            ->where('provider', 'quidax')
            ->whereIn('status', ['pending', 'processing'])
            ->pluck('currency')
            ->map(fn ($c) => strtolower((string) $c))
            ->unique()
            ->values()
            ->all();

        $reconciliations = TransactionLog::where('user_id', $user->id)
            ->where('category', 'admin_balance_reconciliation')
            ->latest('id')
            ->limit(15)
            ->get();

        $feeSweepThresholds = (array) config('crypto.fee_sweep_thresholds', []);

        return view('dashboard.crypto.user_wallet_details', compact(
            'user',
            'depositAddresses',
            'openQuidaxCurrencies',
            'reconciliations',
            'feeSweepThresholds'
        ));
    }

    /**
     * Safe Live Snapshot Sync: pulls live Quidax sub-account balances and updates provider_reported_balance
     * & provider_synced_at WITHOUT modifying spendable local balances.
     */
    public function syncLiveBalances(int $id): RedirectResponse
    {
        $user = User::with('quidaxAccount')->findOrFail($id);
        $quidaxUserId = $user->quidaxAccount?->quidax_user_id;

        if (!$quidaxUserId) {
            return back()->with('error', 'This user does not have a Quidax sub-account mapped yet.');
        }

        $response = $this->quidaxService->fetchSubAccountBalances($quidaxUserId);
        if (!($response['success'] ?? false)) {
            return back()->with('error', 'Failed to fetch live balances from Quidax: ' . ($response['message'] ?? 'Provider error'));
        }

        $remoteWallets = $response['data']['data'] ?? ($response['data'] ?? []);
        if (!is_array($remoteWallets)) {
            return back()->with('error', 'Unexpected response format returned by Quidax.');
        }

        $supported = array_map('strtolower', array_column((array) config('crypto.wallets', []), 'serviceID'));
        $syncedCount = 0;

        foreach ($remoteWallets as $rw) {
            if (!is_array($rw) || empty($rw['currency'])) {
                continue;
            }

            $currency = strtolower((string) $rw['currency']);
            if (!empty($supported) && !in_array($currency, $supported, true)) {
                continue;
            }

            $liveBalance = $this->normalizeDecimal($rw['balance'] ?? '0');

            $localWallet = QuidaxWallet::where('user_id', $user->id)
                ->where('currency', $currency)
                ->first();

            // Create missing local wallet snapshot if provider holds a positive balance
            if (!$localWallet) {
                if (bccomp($liveBalance, '0', self::SCALE) <= 0) {
                    continue;
                }

                QuidaxWallet::create([
                    'user_id'                   => $user->id,
                    'currency'                  => $currency,
                    'amount'                    => '0.00000000',
                    'locked_amount'             => '0.00000000',
                    'status'                    => 'active',
                    'provider_reported_balance' => $liveBalance,
                    'provider_synced_at'        => now(),
                ]);
                $syncedCount++;
                continue;
            }

            $localWallet->forceFill([
                'provider_reported_balance' => $liveBalance,
                'provider_synced_at'        => now(),
            ])->save();
            $syncedCount++;
        }

        Web3Logger::log('Admin synced live Quidax wallet snapshots', [
            'admin_email'    => auth()->guard('admin')->user()->email ?? 'unknown',
            'user_id'        => $user->id,
            'quidax_user_id' => $quidaxUserId,
            'synced_count'   => $syncedCount,
        ]);

        return redirect()->route('crypto.users.wallets.show', $user->id)
            ->with('success', "Synced live Quidax balances for {$syncedCount} wallet(s). Review any drift below before reconciling.");
    }

    /**
     * Explicit Audited Reconciliation: updates local QuidaxWallet.amount to match live Quidax balance
     * after verifying no pending/processing Quidax transactions exist for that coin.
     */
    public function reconcileWallet(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'currency' => 'required|string|max:20',
            'reason'   => 'required|string|min:5|max:255',
        ]);

        $currency = strtolower(trim($validated['currency']));
        $reason   = trim($validated['reason']);
        $user     = User::with('quidaxAccount')->findOrFail($id);
        $quidaxUserId = $user->quidaxAccount?->quidax_user_id;

        if (!$quidaxUserId) {
            return back()->with('error', 'This user does not have a Quidax sub-account mapped.');
        }

        // 1. Fetch fresh live balance from Quidax BEFORE opening the DB transaction
        $response = $this->quidaxService->fetchSubAccountBalances($quidaxUserId);
        if (!($response['success'] ?? false)) {
            return back()->with('error', 'Unable to verify live balance on Quidax: ' . ($response['message'] ?? 'Provider error'));
        }

        $remoteWallets = $response['data']['data'] ?? ($response['data'] ?? []);
        $matchedRemote = collect(is_array($remoteWallets) ? $remoteWallets : [])
            ->first(fn ($rw) => is_array($rw) && strtolower((string) ($rw['currency'] ?? '')) === $currency);

        if (!$matchedRemote) {
            return back()->with('error', 'Wallet for ' . strtoupper($currency) . ' was not returned by Quidax.');
        }

        $liveBalance = $this->normalizeDecimal($matchedRemote['balance'] ?? '0');
        $adminEmail  = auth()->guard('admin')->user()->email ?? 'unknown';

        // 2. Atomic reconciliation under row lock with in-flight transaction guard
        $outcome = DB::transaction(function () use ($user, $currency, $liveBalance, $reason, $adminEmail) {
            $hasOpenTx = TransactionLog::where('user_id', $user->id)
                ->where('provider', 'quidax')
                ->whereRaw('LOWER(currency) = ?', [$currency])
                ->whereIn('status', ['pending', 'processing'])
                ->lockForUpdate()
                ->exists();

            if ($hasOpenTx) {
                return [
                    'ok'      => false,
                    'message' => 'Cannot reconcile ' . strtoupper($currency) . ' while a pending or processing Quidax transaction is in flight.',
                ];
            }

            $wallet = QuidaxWallet::where('user_id', $user->id)
                ->where('currency', $currency)
                ->lockForUpdate()
                ->first();

            if (!$wallet) {
                $wallet = QuidaxWallet::create([
                    'user_id'       => $user->id,
                    'currency'      => $currency,
                    'amount'        => '0.00000000',
                    'locked_amount' => '0.00000000',
                    'status'        => 'active',
                ]);
            }

            $before  = $this->normalizeDecimal($wallet->amount ?? '0');
            $unswept = $this->normalizeDecimal($wallet->unswept_platform_fees ?? '0');

            // Never refund ReonCash's unswept platform fees back to the user's spendable balance
            $targetSpendable = bccomp($liveBalance, $unswept, self::SCALE) >= 0
                ? bcsub($liveBalance, $unswept, self::SCALE)
                : '0.00000000';

            $diff = bcsub($targetSpendable, $before, self::SCALE);

            $wallet->forceFill([
                'amount'                    => $targetSpendable,
                'provider_reported_balance' => $liveBalance,
                'provider_synced_at'        => now(),
            ])->save();

            if (bccomp($diff, '0', self::SCALE) === 0) {
                return [
                    'ok'      => true,
                    'message' => strtoupper($currency) . ' local balance already matches Quidax (net of ' . $unswept . ' unswept platform fees).',
                ];
            }

            $isCredit  = bccomp($diff, '0', self::SCALE) > 0;
            $absAmount = $isCredit ? $diff : ltrim($diff, '-');

            TransactionLog::create([
                'user_id'               => $user->id,
                'wallet_id'             => null, // FK references fiat wallets.id, not quidax_wallets.id
                'type'                  => $isCredit ? 'credit' : 'debit',
                'category'              => 'admin_balance_reconciliation',
                'amount'                => $absAmount,
                'charges'               => 0,
                'amount_before'         => $before,
                'amount_after'          => $targetSpendable,
                'transaction_reference' => Utility::txRef('recon', 'admin'),
                'service_type'          => 'crypto_wallet',
                'status'                => 'successful',
                'provider'              => 'quidax',
                'channel'               => 'Admin Reconciliation',
                'currency'              => strtoupper($currency),
                'description'           => 'Admin Balance Sync (' . strtoupper($currency) . '): ' . $reason,
                'payload'               => [
                    'admin_email'           => $adminEmail,
                    'reason'                => $reason,
                    'quidax_wallet_id'      => $wallet->id,
                    'local_before'          => $before,
                    'provider_balance'      => $liveBalance,
                    'unswept_platform_fees' => $unswept,
                    'target_spendable'      => $targetSpendable,
                    'delta'                 => $diff,
                ],
            ]);

            return [
                'ok'      => true,
                'message' => strtoupper($currency) . " reconciled from {$before} to {$targetSpendable} (delta: {$diff}, unswept fees preserved: {$unswept}).",
            ];
        });

        if (!$outcome['ok']) {
            return back()->with('error', $outcome['message']);
        }

        Web3Logger::log('Admin reconciled Quidax wallet balance', [
            'admin_email'  => $adminEmail,
            'user_id'      => $user->id,
            'currency'     => $currency,
            'live_balance' => $liveBalance,
            'reason'       => $reason,
            'result'       => $outcome['message'],
        ]);

        return redirect()->route('crypto.users.wallets.show', $user->id)
            ->with('success', $outcome['message']);
    }

    /**
     * Manual Admin Trigger: sweep accumulated unswept_platform_fees for a user's coin to master wallet.
     */
    public function sweepFee(Request $request, int $id): RedirectResponse
    {
        $validated = $request->validate([
            'currency' => 'required|string|max:20',
        ]);

        $currency = strtolower(trim($validated['currency']));
        $wallet   = QuidaxWallet::where('user_id', $id)
            ->where('currency', $currency)
            ->first();

        if (!$wallet) {
            return back()->with('error', 'No ' . strtoupper($currency) . ' wallet found for this user.');
        }

        $adminEmail = auth()->guard('admin')->user()->email ?? 'unknown';
        $result     = $this->feeSweepService->sweepWallet($wallet, true, $adminEmail);

        if (!($result['success'] ?? false)) {
            return back()->with('error', $result['message'] ?? 'Failed to sweep platform fees.');
        }

        return redirect()->route('crypto.users.wallets.show', $id)
            ->with('success', $result['message']);
    }

    private function normalizeDecimal(mixed $value): string
    {
        if (is_float($value)) {
            $value = number_format($value, self::SCALE, '.', '');
        }
        $str = trim((string) $value);
        if ($str === '' || !is_numeric($str)) {
            return '0.00000000';
        }
        return bcadd($str, '0', self::SCALE);
    }
}
