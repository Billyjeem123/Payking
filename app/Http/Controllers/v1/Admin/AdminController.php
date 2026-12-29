<?php

namespace App\Http\Controllers\v1\Admin;

use App\Helpers\FraudLogger;
use App\Http\Controllers\Controller;
use App\Http\Requests\createUserAdmin;
use App\Http\Requests\GlobalRequest;
use App\Http\Requests\PreferredProviderRequest;
use App\Models\Admin;
use App\Models\AdminActivityLog;
use App\Models\AdminRole;
use App\Models\Announcement;
use App\Models\DeliveryFee;
use App\Models\FraudCheck;
use App\Models\GiftCard;
use App\Models\GiftCardCategory;
use App\Models\GiftCardList;
use App\Models\PaymentServiceCharges;
use App\Models\Settings;
use App\Models\Tier;
use App\Models\TransactionFee;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Models\Wallet;
use App\Notifications\AccountBannedNotification;
use App\Notifications\AccountRestrictedNotification;
use App\Notifications\AdminAccountCreatedNotification;
use App\Services\VirtualAccountManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use function Ramsey\Uuid\v1;

class AdminController extends Controller
{

    private const DEBIT_TYPES = [
        'airtime', 'data', 'electricity', 'cable', 'betting_fund',
        'virtual_card_funding', 'international_airtime', 'flight_payment',
        'epin_payment', 'charges', 'transaction_fee', 'tv', 'jamb', 'waec',
        'wallet_transfer_out', 'external_bank_transfer', 'admin_reversal_debit',
        'sms', 'broadband', 'virtual_card_topup_fee', 'in_app_transfer_debit', 'pending'

    ];

    private const CREDIT_TYPES = [
        'deposit', 'gift_card', 'wallet_transfer_in', 'virtual_card_withdrawal',
        'referral', 'external_bank_deposit', 'refund', 'top_up',
        'admin_reversal_credit', 'in_app_transfer_credit', 'giftcard', 'crypto_exchange', 'crypto_sell'
    ];

   #   If admin_reversal can be both, handle it separately
    private const REVERSAL_TYPES = [
        'admin_reversal',
        'refund',
    ];

    public function index()
    {
        $totalUsers = User::count();

        $cashInFlow = TransactionLog::totalCashInflow();
        $totalDebit = TransactionLog::totalCashOutflow();
        $referralSpent = TransactionLog::totalReferralCredits();
        $netBalance = bcsub($cashInFlow, $totalDebit, 2);

        $walletAggregates = Wallet::query()
            ->selectRaw('COALESCE(SUM(amount), 0) as total_liability')
            ->selectRaw('COALESCE(SUM(locked_amount), 0) as locked_liability')
            ->first();

        $totalWalletLiability = bcadd((string) ($walletAggregates->total_liability ?? '0'), '0', 2);
        $lockedWalletLiability = bcadd((string) ($walletAggregates->locked_liability ?? '0'), '0', 2);
        $availableWalletLiability = bcsub($totalWalletLiability, $lockedWalletLiability, 2);

        $successfulTransfers = TransactionLog::countSuccessfulBankTransfersToday();
        $failedTransfers = TransactionLog::countFailedBankTransfersToday();
        $failedTransferRefunds = TransactionLog::countFailedTransferRefundsToday();
        $todaySuccessfulBillTransaction = TransactionLog::countSuccessfulBillTransactionsToday();
        $usersRegisteredToday = User::registeredTodayCount();
        $productVerticals = TransactionLog::productVerticalsBreakdown();

        #  Fraud Stats
        $fraudToday = true; #  toggle for Today or All-Time
        $fraudStats = [
            'date_scope'    => $fraudToday ? 'Today (' . now()->format('jS M Y') . ')' : 'All Time',
            'total_checks'  => FraudCheck::totalChecks($fraudToday),
            'action_stats'  => FraudCheck::actionStats($fraudToday),
            'top_txn_types' => FraudCheck::topFlaggedTransactionTypes($fraudToday),
        ];

        return view('dashboard.index', compact(
            'totalUsers',
            'cashInFlow',
            'totalDebit',
            'referralSpent',
            'netBalance',
            'totalWalletLiability',
            'lockedWalletLiability',
            'availableWalletLiability',
            'successfulTransfers',
            'failedTransfers',
            'failedTransferRefunds',
            'todaySuccessfulBillTransaction',
            'productVerticals',
            'fraudStats',
            'usersRegisteredToday'
        ));
    }

    public function checkWakanowBalance()
    {
        try {
            $flightService = new \App\Services\FlightService();

            $cachedBalance = Cache::get('wakanow_wallet_balance');

            if ($cachedBalance) {
                return response()->json([
                    'success' => true,
                    'message' => 'Wakanow wallet balance (cached)',
                    'balance' => $cachedBalance,
                    'cached' => true,
                ]);
            }

            $response = $flightService->walletBalance();

            if ($response['success']) {
                $balance = $response['data']['Result']['Balance'] ?? $response['data']['Balance'] ?? $response['data']['balance'] ?? 0;

                Cache::put('wakanow_wallet_balance', $balance, 1800);

                return response()->json([
                    'success' => true,
                    'message' => 'Wakanow wallet balance retrieved successfully',
                    'balance' => $balance,
                    'cached' => false,
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => $response['message'] ?? 'Failed to fetch wallet balance',
                'balance' => 0,
            ], 400);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
                'balance' => 0,
            ], 500);
        }
    }


    public function userManagement()
    {
        $totalUsers     = User::count();
        $activeUsers    = User::where('is_account_restricted', false)->where('is_ban', false)->count();
        $blockedUsers   = User::banned()->count();
        $recentSignups  = User::recentSignups()->count();
        $restrictedUsers = User::restricted()->count();

        AdminActivityLog::track("User Management", "View all user management");
        return view('dashboard.user.index', compact(
            'totalUsers',
            'activeUsers',
            'blockedUsers',
            'recentSignups',
            'restrictedUsers',
        ));


    }


    public function getAllActiveUsers(Request $request)
    {
        if ($request->ajax()) {
            $query = User::select([
                'id',
                'first_name',
                'last_name',
                'email',
                'phone',
                'is_ban',
                'is_account_restricted',
                'created_at'
            ])->where('is_account_restricted', false)
                ->where('is_ban', false);


            // 2. Apply Date Filters (Ensure these match the keys in your JS 'd.start_date')
            if ($request->filled('start_date')) {
                $query->whereDate('created_at', '>=', $request->start_date);
            }

            if ($request->filled('end_date')) {
                $query->whereDate('created_at', '<=', $request->end_date);
            }





            return datatables()->of($query)
                ->addColumn('user_id', function ($user) {
                    return '#USR' . str_pad($user->id, 3, '0', STR_PAD_LEFT);
                })
                ->addColumn('name', function ($user) {
                    return [
                        'full_name' => $user->first_name . ' ' . $user->last_name,
                        'id' => $user->id
                    ];
                })
                ->addColumn('status', function ($user) {
                    if ($user->is_ban) {
                        return 'banned';
                    } elseif ($user->is_account_restricted) {
                        return 'restricted';
                    }
                    return 'active';
                })
                ->addColumn('registered', function ($user) {
                    return [
                        'formatted' => $user->created_at->format('d/m/Y'),
                        'human' => $user->created_at->diffForHumans()
                    ];
                })
                ->addColumn('actions', function ($user) {
                    return route('user.info', $user->id);
                })
                ->filterColumn('name', function($query, $keyword) {
                    $query->whereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$keyword}%"]);
                })
                ->orderColumn('name', function ($query, $order) {
                    $query->orderBy('first_name', $order)->orderBy('last_name', $order);
                })
                ->rawColumns(['user_id', 'name', 'status', 'registered', 'actions'])
                ->make(true);
        }
    }





    public function getAllInActiveUsers(Request $request)
    {
        if ($request->ajax()) {
            $query = User::select([
                'id',
                'first_name',
                'last_name',
                'email',
                'phone',
                'is_ban',
                'is_account_restricted',
                'created_at'
            ])->where('is_account_restricted', true)
                ->Orwhere('is_ban', true);


            return datatables()->of($query)
                ->addColumn('user_id', function ($user) {
                    return '#USR' . str_pad($user->id, 3, '0', STR_PAD_LEFT);
                })
                ->addColumn('name', function ($user) {
                    return [
                        'full_name' => $user->first_name . ' ' . $user->last_name,
                        'id' => $user->id
                    ];
                })
                ->addColumn('status', function ($user) {
                    if ($user->is_ban) {
                        return 'banned';
                    } elseif ($user->is_account_restricted) {
                        return 'restricted';
                    }
                    return 'active';
                })
                ->addColumn('registered', function ($user) {
                    return [
                        'formatted' => $user->created_at->format('d/m/Y'),
                        'human' => $user->created_at->diffForHumans()
                    ];
                })
                ->addColumn('actions', function ($user) {
                    return route('user.info', $user->id);
                })
                ->filterColumn('name', function($query, $keyword) {
                    $query->whereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$keyword}%"]);
                })
                ->orderColumn('name', function ($query, $order) {
                    $query->orderBy('first_name', $order)->orderBy('last_name', $order);
                })
                ->rawColumns(['user_id', 'name', 'status', 'registered', 'actions'])
                ->make(true);
        }
    }


    public function getUsersData(Request $request)
    {
        if ($request->ajax()) {
            $query = User::select([
                'id',
                'first_name',
                'last_name',
                'email',
                'phone',
                'is_ban',
                'is_account_restricted',
                'created_at'
            ]);#   Only select needed columns


            // Apply Date Filters
            if ($request->filled('start_date')) {
                $query->whereDate('created_at', '>=', $request->start_date);
            }

            if ($request->filled('end_date')) {
                $query->whereDate('created_at', '<=', $request->end_date);
            }

            return datatables()->of($query)
                ->addColumn('user_id', function ($user) {
                    return '#USR' . str_pad($user->id, 3, '0', STR_PAD_LEFT);
                })
                ->addColumn('name', function ($user) {
                    return [
                        'full_name' => $user->first_name . ' ' . $user->last_name,
                        'id' => $user->id
                    ];
                })
                ->addColumn('status', function ($user) {
                    if ($user->is_ban) {
                        return 'banned';
                    } elseif ($user->is_account_restricted) {
                        return 'restricted';
                    }
                    return 'active';
                })
                ->addColumn('registered', function ($user) {
                    return [
                        'formatted' => $user->created_at->format('d/m/Y'),
                        'human' => $user->created_at->diffForHumans()
                    ];
                })
                ->addColumn('actions', function ($user) {
                    return route('user.info', $user->id);
                })
                ->filterColumn('name', function($query, $keyword) {
                    $query->whereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$keyword}%"]);
                })
                ->orderColumn('name', function ($query, $order) {
                    $query->orderBy('first_name', $order)->orderBy('last_name', $order);
                })
                ->rawColumns(['user_id', 'name', 'status', 'registered', 'actions'])
                ->make(true);
        }
    }




    public function getUsersActivityLogs(Request $request)
    {
        if ($request->ajax()) {
            $query = User::select([
                'id',
                'first_name',
                'last_name',
                'email',
                'phone',
                'is_ban',
                'is_account_restricted',
                'created_at'
            ]);#   Only select needed columns

            return datatables()->of($query)
                ->addColumn('user_id', function ($user) {
                    return '#USR' . str_pad($user->id, 3, '0', STR_PAD_LEFT);
                })
                ->addColumn('name', function ($user) {
                    return [
                        'full_name' => $user->first_name . ' ' . $user->last_name,
                        'id' => $user->id
                    ];
                })
                ->addColumn('status', function ($user) {
                    if ($user->is_ban) {
                        return 'banned';
                    } elseif ($user->is_account_restricted) {
                        return 'restricted';
                    }
                    return 'active';
                })
                ->addColumn('registered', function ($user) {
                    return [
                        'formatted' => $user->created_at->format('d/m/Y'),
                        'human' => $user->created_at->diffForHumans()
                    ];
                })
                ->addColumn('actions', function ($user) {
                    return route('users.log-details', $user->id);
                })
                ->filterColumn('name', function($query, $keyword) {
                    $query->whereRaw("CONCAT(first_name, ' ', last_name) like ?", ["%{$keyword}%"]);
                })
                ->orderColumn('name', function ($query, $order) {
                    $query->orderBy('first_name', $order)->orderBy('last_name', $order);
                })
                ->rawColumns(['user_id', 'name', 'status', 'registered', 'actions'])
                ->make(true);
        }
    }



    public function getWalletsData(Request $request)
    {
        if ($request->ajax()) {
            $query = User::select('id', 'first_name', 'last_name', 'email')
                ->with(['wallet' => function($query) {
                    $query->select('user_id', 'amount', 'locked_amount', 'status');
                }])
                ->whereHas('wallet');#   Only users with wallets

            return datatables()->of($query)
                ->addColumn('user_info', function ($user) {
                    return [
                        'name' => $user->first_name . ' ' . $user->last_name,
                        'email' => $user->email
                    ];
                })
                ->addColumn('balance', function ($user) {
                    return $user->wallet ? $user->wallet->amount : 0;
                })
                ->addColumn('locked_amount', function ($user) {
                    return $user->wallet ? $user->wallet->locked_amount : 0;
                })
                ->addColumn('available_balance', function ($user) {
                    if ($user->wallet) {
                        return $user->wallet->amount - $user->wallet->locked_amount;
                    }
                    return 0;
                })
                ->addColumn('status', function ($user) {
                    return $user->wallet ? $user->wallet->status : 'inactive';
                })
                ->addColumn('actions', function ($user) {
                    return route('wallet-transactions', $user->id);
                })
                ->filterColumn('user_info', function($query, $keyword) {
                    $query->whereRaw("CONCAT(first_name, ' ', last_name, ' ', email) like ?", ["%{$keyword}%"]);
                })
                ->make(true);
        }
    }



    public function allTransactionsData(Request $request)
    {
        $query = TransactionLog::with('user:id,first_name,email')
            ->where('provider', '!=', 'quidax')
            ->latest();

        // 2. Apply Date Filters (Ensure these match the keys in your JS 'd.start_date')
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        return datatables()->eloquent($query)
            ->addColumn('transaction_id', function ($txn) {
                return '#TXN' . str_pad($txn->id, 3, '0', STR_PAD_LEFT);
            })
            ->addColumn('user', function ($txn) {
                return [
                    'name' => $txn->user->first_name ?? 'N/A',
                    'email' => $txn->user->email ?? 'N/A',
                ];
            })
            ->addColumn('amount_formatted', function ($txn) {
                return [
                    'amount' => number_format($txn->amount, 2),
                    'before' => number_format($txn->amount_before, 2),
                    'after'  => number_format($txn->amount_after, 2),
                ];
            })
            ->addColumn('actions', function ($txn) {
                return view('dashboard.transactions.partials.actions', compact('txn'))->render();
            })
            ->rawColumns(['actions'])
            ->toJson();
    }



    public function allPendingTransactions(Request $request)
    {
        $query = TransactionLog::with('user:id,first_name,email')->where('status', 'pending')
            ->where('provider', '!=', 'quidax')->latest();

        return datatables()->eloquent($query)
            ->addColumn('transaction_id', function ($txn) {
                return '#TXN' . str_pad($txn->id, 3, '0', STR_PAD_LEFT);
            })
            ->addColumn('user', function ($txn) {
                return [
                    'name' => $txn->user->first_name ?? 'N/A',
                    'email' => $txn->user->email ?? 'N/A',
                ];
            })
            ->addColumn('amount_formatted', function ($txn) {
                return [
                    'amount' => number_format($txn->amount, 2),
                    'before' => number_format($txn->amount_before, 2),
                    'after'  => number_format($txn->amount_after, 2),
                ];
            })
            ->addColumn('actions', function ($txn) {
                return view('dashboard.transactions.partials.actions', compact('txn'))->render();
            })
            ->rawColumns(['actions'])
            ->toJson();
    }




    public function allFailedTransactions(Request $request)
    {
        $query = TransactionLog::with('user:id,first_name,email')->where('status', 'failed')
            ->where('provider', '!=', 'quidax')->latest();

        return datatables()->eloquent($query)
            ->addColumn('transaction_id', function ($txn) {
                return '#TXN' . str_pad($txn->id, 3, '0', STR_PAD_LEFT);
            })
            ->addColumn('user', function ($txn) {
                return [
                    'name' => $txn->user->first_name ?? 'N/A',
                    'email' => $txn->user->email ?? 'N/A',
                ];
            })
            ->addColumn('amount_formatted', function ($txn) {
                return [
                    'amount' => number_format($txn->amount, 2),
                    'before' => number_format($txn->amount_before, 2),
                    'after'  => number_format($txn->amount_after, 2),
                ];
            })
            ->addColumn('actions', function ($txn) {
                return view('dashboard.transactions.partials.actions', compact('txn'))->render();
            })
            ->rawColumns(['actions'])
            ->toJson();
    }



    public function allSuccessfulTransactions(Request $request)
    {
        $query = TransactionLog::with('user:id,first_name,email')->whereIn('status', ['success', 'successful'])
            ->where('provider', '!=', 'quidax')->latest();

        return datatables()->eloquent($query)
            ->addColumn('transaction_id', function ($txn) {
                return '#TXN' . str_pad($txn->id, 3, '0', STR_PAD_LEFT);
            })
            ->addColumn('user', function ($txn) {
                return [
                    'name' => $txn->user->first_name ?? 'N/A',
                    'email' => $txn->user->email ?? 'N/A',
                ];
            })
            ->addColumn('amount_formatted', function ($txn) {
                return [
                    'amount' => number_format($txn->amount, 2),
                    'before' => number_format($txn->amount_before, 2),
                    'after'  => number_format($txn->amount_after, 2),
                ];
            })
            ->addColumn('actions', function ($txn) {
                return view('dashboard.transactions.partials.actions', compact('txn'))->render();
            })
            ->rawColumns(['actions'])
            ->toJson();
    }




    public function allUsersTransactions(Request $request)
    {
        $query = TransactionLog::with('user:id,first_name,email')->
            where('user_id', $request->user_id)->latest();

        return datatables()->eloquent($query)
            ->addColumn('transaction_id', function ($txn) {
                return '#TXN' . str_pad($txn->id, 3, '0', STR_PAD_LEFT);
            })
            ->addColumn('user', function ($txn) {
                return [
                    'name' => $txn->user->first_name ?? 'N/A',
                    'email' => $txn->user->email ?? 'N/A',
                ];
            })
            ->addColumn('amount_formatted', function ($txn) {
                return [
                    'amount' => number_format($txn->amount, 2),
                    'before' => number_format($txn->amount_before, 2),
                    'after'  => number_format($txn->amount_after, 2),
                ];
            })
            ->addColumn('actions', function ($txn) {
                return view('dashboard.transactions.partials.actions', compact('txn'))->render();
            })
            ->rawColumns(['actions'])
            ->toJson();
    }

    /**
     * Return complete, unwrapped raw JSON details (provider_response, payload, vtpass_webhook_data)
     * for any TransactionLog so Finance & Wallets modals always show full raw provider data.
     */
    public function getTransactionRawDetails(int $id): \Illuminate\Http\JsonResponse
    {
        $txn = TransactionLog::with('user:id,first_name,last_name,email')->findOrFail($id);

        $unwrapJson = static function (mixed $value): mixed {
            $current = $value;
            for ($i = 0; $i < 3; $i++) {
                if (!is_string($current)) {
                    break;
                }
                $trimmed = trim($current);
                if ($trimmed === '' || strtolower($trimmed) === 'null') {
                    return null;
                }
                $decoded = json_decode($trimmed, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    break;
                }
                $current = $decoded;
            }

            if (is_array($current) && empty($current)) {
                return null;
            }

            return $current;
        };

        $providerResponse  = $unwrapJson($txn->getRawOriginal('provider_response') ?? $txn->provider_response);
        $payload           = TransactionLog::stripSensitiveData($unwrapJson($txn->getRawOriginal('payload') ?? $txn->payload));
        $vtpassWebhookData = $unwrapJson($txn->getRawOriginal('vtpass_webhook_data') ?? $txn->vtpass_webhook_data);

        // If provider_response wasn't populated separately, fall back to webhook data or payload
        $resolvedProviderResponse = $providerResponse ?? $vtpassWebhookData ?? $payload;

        return response()->json([
            'status'                     => true,
            'id'                         => $txn->id,
            'transaction_reference'      => $txn->transaction_reference,
            'category'                   => $txn->category,
            'service_type'               => $txn->service_type,
            'provider'                   => $txn->provider,
            'channel'                    => $txn->channel,
            'charges'                    => $txn->charges,
            'tx_hash'                    => $txn->tx_hash,
            'network'                    => $txn->network,
            'provider_response'          => $providerResponse,
            'resolved_provider_response' => $resolvedProviderResponse,
            'payload'                    => $payload,
            'vtpass_webhook_data'        => $vtpassWebhookData,
        ]);
    }


    public function UserFullInformation($user_id)
    {
        $user = User::with('kyc', 'activity_logs', 'virtual_accounts', 'virtual_cards', 'wallet','usdtWallet')->find($user_id);

        if (!$user) {
            abort(404, 'User not found');
        }

        return view('dashboard.user.full-information', compact('user'));
    }





    private function getTierCounts(): array
    {
        return [
            'tier_1' => User::where('account_level', 'tier_1')->count(),
            'tier_2' => User::where('account_level', 'tier_2')->count(),
            'tier_3' => User::where('account_level', 'tier_3')->count(),
            'all_users' =>   $totalUsers = User::count()
        ];
    }




    public function activeUsers(){


        AdminActivityLog::track("User Management", "Viewed all active management");
        return view('dashboard.user.active-users');
    }
    public function suspendedUsers(){

        AdminActivityLog::track("User Management", "Viewed all suspended management");
        return view('dashboard.user.suspended-users');
    }

    public function deletedUsers()
    {
        $count = User::onlyTrashed()->count();
        AdminActivityLog::track("User Management", "Viewed deleted users");

        return view('dashboard.user.deleted-users', compact('count'));
    }

    public function getDeletedUsersData(Request $request)
    {
        $query = User::onlyTrashed()
            ->with('wallet:id,user_id,amount')
            ->select([
                'id',
                'first_name',
                'last_name',
                'email',
                'phone',
                'is_ban',
                'is_account_restricted',
                'reason_restriction',
                'deleted_at',
                'created_at',
            ])
            ->latest('deleted_at');

        return datatables()->of($query)
            ->addColumn('user_id', fn ($user) => '#USR' . str_pad($user->id, 3, '0', STR_PAD_LEFT))
            ->addColumn('name', fn ($user) => trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: 'N/A')
            ->addColumn('wallet_balance', fn ($user) => '₦' . number_format((float) ($user->wallet->amount ?? 0), 2))
            ->addColumn('deleted_at_formatted', function ($user) {
                return [
                    'formatted' => $user->deleted_at ? $user->deleted_at->format('d/m/Y h:i A') : 'N/A',
                    'human'     => $user->deleted_at ? $user->deleted_at->diffForHumans() : '',
                ];
            })
            ->addColumn('actions', function ($user) {
                $restoreUrl = route('admin.users.restore', $user->id);

                return sprintf(
                    '<form action="%s" method="POST" class="d-inline" onsubmit="return confirm(\'Restore user %s? They will be able to log in again if not banned or suspended.\');">'
                    . '<input type="hidden" name="_token" value="%s">'
                    . '<button type="submit" class="btn btn-sm btn-success"><i class="uil-redo me-1"></i>Restore</button>'
                    . '</form>',
                    e($restoreUrl),
                    e($user->email ?? ('#' . $user->id)),
                    csrf_token()
                );
            })
            ->filterColumn('name', function ($query, $keyword) {
                $query->whereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) like ?", ["%{$keyword}%"]);
            })
            ->rawColumns(['actions'])
            ->make(true);
    }

    public function pendingVerificationUsers(){
        return view('dashboard.user.pending-verification-users');
    }

    public function userKyc()
    {
        $tierCounts = $this->getTierCounts();

        #  Get users that have submitted KYC with their KYC data
        $usersWithKyc = User::with('kyc')
            ->whereHas('kyc') #  ensures only users with kyc records
            ->get();

#   return response()->json($usersWithKyc);

        return view('dashboard.kyc.index', compact('tierCounts', 'usersWithKyc'));
    }


    public function usersInTier1()
    {
        $usersWithKyc = User::where('account_level', 'tier_1')
            ->with(['kyc' => function($query) {
                $query->where('bv_is_available', 1);
            }])
            ->get();

        AdminActivityLog::track('KYC', 'Viewed all users in Tier 1');

        return view('dashboard.kyc.tier_1', compact('usersWithKyc'));
    }



    public function usersInTier2()
    {
        $usersWithKyc = User::with('kyc')
            ->select('id', 'first_name', 'last_name', 'account_level')
            ->where('account_level', 'tier_2')
            ->whereHas('kyc')#   ensures only users with kyc
            ->get();

        AdminActivityLog::track(
            'KYC',
            'Viewed all users in Tier 2'
        );

        return view('dashboard.kyc.tier_2', compact('usersWithKyc'));
    }




    public function usersInTier3()
    {
        $usersWithKyc = User::with('kyc')
            ->select('id', 'first_name', 'last_name', 'account_level')
            ->where('account_level', 'tier_3')
            ->whereHas('kyc')#   ensures only users with kyc
            ->get();

        AdminActivityLog::track(
            'KYC',
            'Viewed all users in Tier 3'
        );


        return view('dashboard.kyc.tier_3', compact( 'usersWithKyc'));
    }

    public function userRoles(){

        $roles = Role::all();
        return view('dashboard.user.roles', compact('roles'));
    }



    public function saverole(Request $request)
    {
        $request->validate([
            'name' => 'required|string|unique:roles,name',
        ]);

        $role = AdminRole::create([
            'name' => $request->name,
           #   'guard_name' is already set to 'admin' in model
        ]);

        return redirect()
            ->back()
            ->with('success', "Role '{$role->name}' created successfully!");
    }




    public function permissions($id)
    {
        $admin = Admin::findOrFail($id);

        return response()->json([
            'permissions' => $admin->permissions
                ? json_decode($admin->permissions, true)
                : []
        ]);
    }


    public function userPermission(){
        #  Fetch all admin users with their relationships
        $admins = Admin::orderBy('created_at', 'desc')->get();


        $roles = Role::all();

        #  Fetch all available permissions (you'll need to create a Permission model or use a simple array)
        $permissions = Permission::all();
        #  Calculate statistics
        $totalUsers = $admins->count();
        $activeUsers = $admins->where('status', 'active')->count();
        $pendingUsers = $admins->where('status', 'pending')->count();
        $totalRoles = count($roles);

        return view('dashboard.user.assign-permission', compact(
            'admins',
            'roles',
            'permissions',
            'totalUsers',
            'activeUsers',
            'pendingUsers',
            'totalRoles'
        ));
    }


    public function ActivityLogs()
    {
        $metrics = UserActivityLog::metrics();
        $stats = $this->buildActivityStats($metrics);
        return view('dashboard.user.activity-logs', [
            ...$metrics,
            'stats' => $stats,
        ]);
    }

    public function adminActivityLogs($id)
    {

        $metrics = AdminActivityLog::where('user_id', $id)
            ->latest()
            ->get();


        return view('dashboard.user.admin-activity-logs', [
            'metrics' => $metrics,
        ]);
    }



    public function deleteUser($id)
    {
        $authAdmin = auth('admin')->user();
        $admin = Admin::findOrFail($id);

       #   Prevent deleting self
        if ($authAdmin->id === $admin->id) {
            return back()->with('error', 'You cannot delete your own account');
        }

//       #   Prevent deleting super-admin
//        if ($admin->role === 'super-admin') {
//            return back()->with('error', 'You cannot delete a Super Admin user');
//        }

        $admin->delete();

        return back()->with('success', 'Admin deleted successfully');
    }




    public function ActivityLogsDetails($id){

        $activityLogs = $this->getUserActivityLogs($id);
        return view('dashboard.user.activity-details', compact('activityLogs'));
    }

    private function getUserActivityLogs($userId) {
        return UserActivityLog::where('user_id', $userId)
            ->with('user')
            ->orderBy('created_at', 'desc')
            ->get();
    }



    public function allTransactions()
    {
        $stats = [
            'total_transactions' => TransactionLog::count(),
            'total_amount' => TransactionLog::sum('amount'),
            'pending_count' => TransactionLog::where('status', 'pending')->count(),
            'failed_count' => TransactionLog::where('status', 'failed')->count(),
        ];



        return view('dashboard.transactions.all-transaction', $stats);
    }


    private function getAllTransactionStats() {
       #   Check if this is a DataTables AJAX request
        if (request()->ajax() && request()->has('draw')) {
            return $this->getDataTablesData();
        }

       #   For initial page load, just return stats (no transactions yet)
        return [
            'transactions' => [],#   Empty - DataTables will fetch via AJAX
            'total_transactions' => TransactionLog::count(),
            'total_amount' => TransactionLog::sum('amount'),
            'pending_count' => TransactionLog::where('status', 'pending')->count(),
            'failed_count' => TransactionLog::where('status', 'failed')->count(),
        ];
    }

    private function getDataTablesData() {
        $draw = request()->get('draw');
        $start = request()->get('start', 0);
        $length = request()->get('length', 10);
        $searchValue = request()->get('search')['value'] ?? '';
        $orderColumn = request()->get('order')[0]['column'] ?? 0;
        $orderDir = request()->get('order')[0]['dir'] ?? 'desc';

       #   Column mapping for sorting
        $columns = ['id', 'user_id', 'provider', 'category', 'amount', 'type', 'status', 'created_at'];
        $orderBy = $columns[$orderColumn] ?? 'created_at';

       #   Base query
        $query = TransactionLog::select([
            'id', 'user_id', 'provider', 'category', 'amount',
            'amount_before', 'amount_after', 'type', 'status',
            'created_at', 'updated_at', 'transaction_reference',
            'channel', 'currency', 'service_type', 'description',
            'provider_response'
        ])->with(['user:id,first_name,email']);

       #   Search functionality
        if (!empty($searchValue)) {
            $query->where(function($q) use ($searchValue) {
                $q->where('transaction_reference', 'like', "%{$searchValue}%")
                    ->orWhere('provider', 'like', "%{$searchValue}%")
                    ->orWhere('category', 'like', "%{$searchValue}%")
                    ->orWhere('status', 'like', "%{$searchValue}%")
                    ->orWhereHas('user', function($q) use ($searchValue) {
                        $q->where('first_name', 'like', "%{$searchValue}%")
                            ->orWhere('email', 'like', "%{$searchValue}%");
                    });
            });
        }

       #   Get total records (before pagination)
        $totalRecords = TransactionLog::count();
        $filteredRecords = $query->count();

       #   Apply sorting and pagination
        $transactions = $query->orderBy($orderBy, $orderDir)
            ->skip($start)
            ->take($length)
            ->get();

       #   Format data for DataTables
        $data = $transactions->map(function($txn) {
            return [
                'id' => $txn->id,
                'user' => [
                    'name' => $txn->user->first_name ?? 'N/A',
                    'email' => $txn->user->email ?? 'N/A'
                ],
                'provider' => ucfirst($txn->provider ?? 'N/A'),
                'category' => ucfirst($txn->category ?? 'N/A'),
                'amount' => number_format($txn->amount, 2),
                'amount_before' => number_format($txn->amount_before, 2),
                'amount_after' => number_format($txn->amount_after, 2),
                'type' => $txn->type ?? 'N/A',
                'status' => ucfirst($txn->status),
                'created_at' => \Carbon\Carbon::parse($txn->created_at)->format('d/m/Y h:i A'),
                'updated_at' => \Carbon\Carbon::parse($txn->updated_at)->format('d/m/Y h:i A'),
                'transaction_reference' => $txn->transaction_reference,
                'channel' => $txn->channel ?? 'N/A',
                'currency' => $txn->currency,
                'service_type' => $txn->service_type ?? 'N/A',
                'description' => $txn->description ?? 'N/A',
                'provider_response' => $txn->provider_response
            ];
        });

        return response()->json([
            'draw' => intval($draw),
            'recordsTotal' => $totalRecords,
            'recordsFiltered' => $filteredRecords,
            'data' => $data
        ]);
    }


    public function getTransactionFees()
    {
        $fees = TransactionFee::orderBy('provider')
            ->orderBy('type')
            ->paginate(15);
        return view('dashboard.transactions.transaction-fee', compact('fees'));
    }

    public function getDeliveryFees()
    {
        $fees = DeliveryFee::orderBy('state', 'asc')->get();

        return view('dashboard.transactions.delivery-fee', compact('fees'));
    }


    public function getGiftCardListing()
    {
        $listing = GiftCardList::with('category')->get();
        $categories = GiftCardCategory::all();
        return view('dashboard.giftCard.giftcard-list', compact('listing', 'categories'));
    }

    public function getGiftCards()
    {
        $giftCards = GiftCard::with(['user', 'type'])
            ->when(request('status'), fn($q) => $q->where('status', request('status')))
            ->when(request('type_id'), fn($q) => $q->where('type_id', request('type_id')))
            ->when(request('country'), fn($q) => $q->where('country', 'like', '%' . request('country') . '%'))
            ->latest()
            ->paginate(20);

        return view('dashboard.giftCard.index', compact('giftCards'));
    }
    public function show($id)
    {
        $giftCard = GiftCard::with(['user', 'type'])->findOrFail($id);
        return view('dashboard.giftCard.show', compact('giftCard'));
    }





    private function getAllSuccessfulTransactions()
    {
        $baseQuery = TransactionLog::whereIn('status', ['success', 'successful']);

        return [


            'total_successful_count' => (clone $baseQuery)->count(),

            'today_successful_count' => (clone $baseQuery)
                ->whereDate('created_at', now()->toDateString())
                ->count(),

            'today_successful_amount' => (clone $baseQuery)
                ->whereDate('created_at', now()->toDateString())
                ->sum('amount'),

            'total_successful_amount' => (clone $baseQuery)->sum('amount'),
        ];
    }




    private function getAllPendingStats()
    {
        $transactions = TransactionLog::with('wallet', 'user')
            ->where('status', 'pending')
            ->latest()
            ->get();

        return [
            'transactions' => $transactions,
            'total_transactions' => $transactions->count(),
        ];
    }

    public function pendingTransactions()
    {
        $total_transactions = 0; # Or fetch from DB

        return view('dashboard.transactions.pending-transactions', [
            'total_transactions' => $total_transactions
        ]);
    }



    public function reportTransactions(){
        return view('dashboard.transactions.transactions-report');
    }

    public function walletOverview()
    {
        $total_amount_in_wallet = $this->moneyInWallet();
        $total_money_locked_in_wallet = Wallet::moneyInsideLockedWallet();
        $total_locked_amount = Wallet::totalLockedWallet();
        $usersWithWallets = $this->loadUsersWithWallets();

        return view('dashboard.wallet.wallet-report', compact(
            'total_amount_in_wallet',
            'total_money_locked_in_wallet',
            'total_locked_amount',
            'usersWithWallets',
        ));
    }

    private function loadUsersWithWallets()
    {
        return User::select('id', 'first_name', 'last_name', 'email', 'phone')
            ->with('wallet')
            ->latest()
            ->get();
    }

    public  function moneyInWallet()
    {
        return Wallet::MoneyInsideWallet();
    }







    public function walletFund(){
        $stats = $this->getWalletFundingStatus();
        return view('dashboard.wallet.wallet-funding', compact('stats'));
    }



    private function getWalletFundingStatus()
    {
        $today = now()->startOfDay();

        # Get total internal deposit (settled NGN deposits & manual admin top-ups)
        $walletFundingTotal = TransactionLog::ngnCurrency()
            ->whereIn('status', TransactionLog::SETTLED_STATUSES)
            ->whereIn('category', ['deposit', 'top_up', 'admin_credit'])
            ->sum('amount');

        # Get today's internal deposit
        $walletFundingToday = TransactionLog::ngnCurrency()
            ->whereIn('status', TransactionLog::SETTLED_STATUSES)
            ->whereIn('category', ['deposit', 'top_up', 'admin_credit'])
            ->where('created_at', '>=', $today)
            ->sum('amount');

        $externalFundingTotal = TransactionLog::ngnCurrency()
            ->whereIn('status', TransactionLog::SETTLED_STATUSES)
            ->where('category', 'external_bank_deposit')
            ->sum('amount');

        # Get today's external deposit
        $externalFundingToday = TransactionLog::ngnCurrency()
            ->whereIn('status', TransactionLog::SETTLED_STATUSES)
            ->where('category', 'external_bank_deposit')
            ->where('created_at', '>=', $today)
            ->sum('amount');

        # Count pending & failed
        $pendingCount = TransactionLog::where('status', 'pending')->count();
        $failedCount = TransactionLog::where('status', 'failed')->count();
        $users = $this->loadUsersWithWallets();

        return [
            'wallet_funding_total' => $walletFundingTotal,
            'wallet_funding_today' => $walletFundingToday,
            'external_funding_total' => $externalFundingTotal,
            'external_funding_today' => $externalFundingToday,
            'pending_count' => $pendingCount,
            'failed_count' => $failedCount,
            'users' => $users,
        ];
    }

    public function walletTransactions($user_id)
    {
        $user = \App\Models\User::findOrFail($user_id);

        // Distinct category spending breakdown directly from transaction_logs
        $categoryBreakdown = \App\Models\TransactionLog::query()
            ->where('user_id', $user_id)
            ->selectRaw("
            COALESCE(NULLIF(category, ''), NULLIF(service_type, ''), 'uncategorized') as category_name,
            COUNT(*) as tx_count,
            SUM(amount) as total_amount,
            SUM(charges) as total_charges
        ")
            ->groupBy('category_name')
            ->orderByDesc('total_amount')
            ->get();

        // Full user transaction logs (newest first) with clear before/after balances
        $transactions = \App\Models\TransactionLog::query()
            ->where('user_id', $user_id)
            ->latest('id')
            ->paginate(25);

        return view('dashboard.wallet.wallet-transactions', [
            'user'              => $user,
            'user_id'           => $user_id,
            'categoryBreakdown' => $categoryBreakdown,
            'transactions'      => $transactions,
        ]);
    }



    private function getWalletFunding($user_id)
    {
        $transactions = TransactionLog::with('wallet', 'user')
            ->where('user_id', $user_id)
            ->latest()
            ->get();

        $today = now()->startOfDay();

        # Wallet funding (internal deposits)
        $walletFunding = $transactions->where('category', 'deposit');
        $todayWalletFunding = $walletFunding->where('created_at', '>=', $today);

        # External deposits (e.g. direct bank transfers)
        $externalFunding = $transactions->where('category', 'external_deposit');
        $todayExternalFunding = $externalFunding->where('created_at', '>=', $today);

        return [
            'transactions' => $transactions,
            'wallet_funding_total' => $walletFunding->sum('amount'),
            'wallet_funding_today' => $todayWalletFunding->sum('amount'),

            # External funding stats
            'external_funding_total' => $externalFunding->sum('amount'),
            'external_funding_today' => $todayExternalFunding->sum('amount'),
        ];
    }


    public function walletTransactionFraudChecks()
    {
        $fraudToday     = true;
        $date_scope     = $fraudToday ? 'Today (' . now()->format('jS M Y') . ')' : 'All Time';
        $total_checks   = FraudCheck::totalChecks($fraudToday);
        $action_stats   = FraudCheck::actionStats($fraudToday);
        $top_txn_types  = FraudCheck::topFlaggedTransactionTypes($fraudToday);


        AdminActivityLog::track(
            'Wallet Analysis',
            "Viewed Fraud Transaction"
        );


        return view('dashboard.wallet.wallet-transactions-fraud-checks', compact(
            'fraudToday',
            'date_scope',
            'total_checks',
            'action_stats',
            'top_txn_types',
        ));
    }



    public function walletTransactionFraudChecksHistory(){
        return view('dashboard.wallet.wallet-fraud-details');
    }


    public function broadcastMessage(){

        $totalUsers = User::count();
        return view('dashboard.notification.broadcast-message', compact('totalUsers'));
    }





    public function BroadcasterMessage(){
        $totalUsers = User::count();
        return view('dashboard.notification.all-broadcast-messages', compact('totalUsers'));
    }




    public function TransactionReportAnalysis(){

        $transactions = TransactionLog::with('user')
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        $stats = [
            'totalTransactions' => TransactionLog::count(),
            'totalAmount' => TransactionLog::where('status', 'completed')->sum('amount'),
            'pendingCount' => TransactionLog::where('status', 'pending')->count(),
            'pendingAmount' => TransactionLog::where('status', 'pending')->sum('amount'),
            'failedCount' => TransactionLog::where('status', 'failed')->count(),
            'failedAmount' => TransactionLog::where('status', 'failed')->sum('amount'),
            'paystackCount' => TransactionLog::where('provider', 'paystack')->count(),
            'flutterwaveCount' => TransactionLog::where('provider', 'flutterwave')->count(),
            'vtpassCount' => TransactionLog::where('provider', 'vtpass')->count(),
        ];

        return view('dashboard.transactions.transaction-analysis-reports', compact('transactions') + $stats);
    }
    public function TransactionHistory(){
        return view('dashboard.transactions.bank-transfer');
    }

    public function failedTransactions()
    {
        $failed_count = 0;
        return view('dashboard.transactions.failed-transaction', [
            'failed_count' => $failed_count
        ]);
    }


    public function successfulTransactions(){
        $stats = $this->getAllSuccessfulTransactions();
        AdminActivityLog::track(
            'Transactions',
            'Viewed all succssful Translations'
        );

        return view('dashboard.transactions.successful-transactions', $stats);
    }
    public function review(){
        return view('dashboard.sms.review');
    }
    public function text2pay(){
        return view('dashboard.sms.text2pay');
    }

    public function contacts(){
        return view('dashboard.contact.index');
    }

    public function reports(){
        return view('dashboard.report.index');
    }


    public function email(){
        return view('dashboard.email.index');
    }

    public function settings(){
        return view('dashboard.settings.index');
    }

    public function notification()
    {
        $admin = auth('admin')->user();

        $admin->unreadNotifications->markAsRead();

        $notifications = $admin->notifications;

        return view('dashboard.notification.index', compact('notifications'));
    }


    public function setDollarRate()
    {
        $currentDollarRate = Settings::get('dollar_conversion_rate', 0);

        AdminActivityLog::track(
            'Transactions',
            'Set dollar rate'
        );


        return view('dashboard.transactions.dollar_rate', compact('currentDollarRate'));
    }

    public function setProvider()
    {

        return view('dashboard.settings.provider');
    }

    public function toggleRestrict(User $user)
    {
        $user->is_account_restricted = !$user->is_account_restricted;
        $user->restriction_date = now();
        $user->save();

        if ($user->is_account_restricted) {
            $user->tokens()->delete();
        }

       #   Update wallet status if wallet exists
        if ($user->wallet) {
            $user->wallet->update([
                'status' => $user->is_account_restricted ? 'locked' : 'active'
            ]);
        }

        $user->notify(new AccountRestrictedNotification($user));

        return back()->with('success', 'User restriction status updated successfully.');
    }


    public function toggleBan(User $user)
    {
        $user->is_ban = !$user->is_ban;
        $user->restriction_date = now();
        $user->save();

        if ($user->is_ban) {
            $user->tokens()->delete();
        }

       #   Update wallet status if wallet exists
        if ($user->wallet) {
            $user->wallet->update([
                'status' => $user->is_ban ? 'locked' : 'active'
            ]);
        }

        $user->notify(new AccountBannedNotification($user));

        return back()->with('success', 'User ban status updated successfully.');
    }

    /**
     * Soft-delete a customer account, lock wallet, and revoke all active Sanctum sessions.
     */
    public function softDeleteUser(Request $request, int $id)
    {
        $user = User::findOrFail($id);

        if ($request->filled('reason')) {
            $user->reason_restriction = trim((string) $request->input('reason'));
        }

        $user->is_active = false;
        $user->device_token = null;
        $user->save();

        if ($user->wallet) {
            $user->wallet->update(['status' => 'locked']);
        }

        // Immediately terminate all active mobile/API sessions
        $user->tokens()->delete();

        // Soft delete (sets deleted_at without erasing financial/audit history)
        $user->delete();

        AdminActivityLog::track(
            "User Management",
            "Soft deleted user #{$user->id} ({$user->email})"
        );

        if ($request->expectsJson()) {
            return response()->json([
                'status'  => true,
                'message' => 'User soft-deleted successfully.',
            ]);
        }

        return redirect()->route('admin.management')
            ->with('success', "User {$user->email} has been soft-deleted and logged out of all sessions.");
    }

    /**
     * Restore a previously soft-deleted customer account.
     */
    public function restoreUser(Request $request, int $id)
    {
        $user = User::onlyTrashed()->findOrFail($id);
        $user->restore();

        $user->is_active = true;
        $user->save();

        if ($user->wallet && !$user->is_ban && !$user->is_account_restricted) {
            $user->wallet->update(['status' => 'active']);
        }

        AdminActivityLog::track(
            "User Management",
            "Restored soft-deleted user #{$user->id} ({$user->email})"
        );

        if ($request->expectsJson()) {
            return response()->json([
                'status'  => true,
                'message' => 'User restored successfully.',
            ]);
        }

        return back()->with('success', "User {$user->email} has been restored.");
    }


    public function saveAdminUser(createUserAdmin $request) {
        $validated = $request->validated();

        try {
            $admin = Admin::create([
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'] ?? $validated['first_name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => $validated['role'],
                'is_active' => true,
            ]);

            AdminActivityLog::track(
                'User',
                'Created admin user ' . $validated['first_name']
            );

            $admin->notify(new AdminAccountCreatedNotification($admin, $validated['password']));


            return redirect()->back()->with('success', 'User created successfully!');

        }catch (\Exception $e) {
            \Log::error('Failed to create admin user: ' . $e->getMessage());
            return redirect()->back()->with('error', $e->getMessage());
        }
    }


    public function updatePermissions(Request $request) :RedirectResponse
    {
        $request->validate([
            'user_id' => 'required|exists:admins,id',
            'role' => 'required|string',
            'permissions' => 'array',
        ]);

        $admin = Admin::findOrFail($request->user_id);
        $admin->update([
            'role' => $request->role,
            'permissions' => json_encode($request->permissions ?? []),
        ]);

        return redirect()->back()->with('success', 'Permissions updated successfully!');
    }

    public function destroy($id)
    {
        $admin = Admin::findOrFail($id);

        #  Prevent deleting the last super admin
        if ($admin->role === 'super_admin' && Admin::where('role', 'super_admin')->count() <= 1) {
            return redirect()->back()->with('error', 'Cannot delete the last super admin!');
        }

        $admin->delete();

        return redirect()->back()->with('success', 'User deleted successfully!');
    }


    public function logout(Request $request)
    {
        AdminActivityLog::track(
            'Logged out',
            'Admin logged out'
        );

        Auth::guard('admin')->logout();#   Logout the admin guard

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('admin.login')
            ->with('success', 'Logged out successfully.');
    }



    private function buildActivityStats(array $metrics): array
    {
        return [
            [
                'label' => 'Total Activities',
                'value' => $metrics['totalActivities'],
                'change' => '+12.3% from last week', #  Placeholder
                'icon' => 'uil-chart-line',
                'color' => 'primary',
                'trend' => 'up',
            ],
            [
                'label' => 'Active Users (24h)',
                'value' => $metrics['activeUsers24h'],
                'change' => '+8.7% increase',
                'icon' => 'uil-users-alt',
                'color' => 'success',
                'trend' => 'up',
            ],
            [
                'label' => 'Unique IPs (7d)',
                'value' => $metrics['uniqueIps'],
                'change' => '-2.1% decrease',
                'icon' => 'uil-globe',
                'color' => 'warning',
                'trend' => 'down',
            ],
            [
                'label' => 'Flagged Activities',
                'value' => $metrics['flaggedActivities'],
                'change' => 'Needs attention',
                'icon' => 'uil-shield-exclamation',
                'color' => 'danger',
                'trend' => 'alert',
            ],
            [
                'label' => 'Top Page Visited',
                'value' => ($metrics['topPage'] ?? null)
                    ? basename(parse_url($metrics['topPage'], PHP_URL_PATH)) . ' page'
                    : 'N/A',
                'change' => 'Most viewed',
                'icon' => 'uil-file-alt',
                'color' => 'info',
                'trend' => 'neutral',
            ],
            [
                'label' => 'Top Activity',
                'value' => $metrics['topActivity'] ?? 'N/A',
                'change' => 'Most common action',
                'icon' => 'uil-activity',
                'color' => 'dark',
                'trend' => 'neutral',
            ],
            [
                'label' => 'Hourly Stats Recorded',
                'value' => $metrics['hourlyStats']->count(),
                'change' => 'Hourly breakdown',
                'icon' => 'uil-clock',
                'color' => 'secondary',
                'trend' => 'neutral',
            ],
            [
                'label' => 'Most Active User',
                'value' => $metrics['mostActiveUserName'], #  Fixed: removed ->count()
                'change' => 'Top contributor',
                'icon' => 'uil-user-circle',
                'color' => 'secondary',
                'trend' => 'neutral',
            ],
        ];
    }



    public function savePreferredProvider(PreferredProviderRequest $request)
    {
        try {
            $validated = array_filter($request->validated());

            if (empty($validated)) {
                return redirect()->back()->with('error', 'No provider selection was made.');
            }

            // Extract key and value sent from the specific submitted card form
            $key = key($validated);
            $value = current($validated);

            // Save setting
            Settings::set($key, $value);
            $message = "Default provider updated successfully.";

            // Execute account creation ONLY when updating the payment provider
            if ($key === 'payment_provider') {
                $result = (new VirtualAccountManager())->proceedToAccountCreation($value);

                if (isset($result['message'])) {
                    $message .= " " . $result['message'];
                }
            }

            return redirect()->back()->with('success', $message);

        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'An error occurred while updating the provider: ' . $e->getMessage());
        }
    }

    public function tierSettings()
    {
        $tiers = Tier::get()->map(function($tier) {
           #   Clean and convert string values to float
            $tier->daily_limit = (float) preg_replace('/[₦,\s]/', '', $tier->daily_limit);

           #   If tier is tier_3, make wallet_balance 'unlimited'
            if (strtolower($tier->name) === 'tier_3') {
                $tier->wallet_balance = 'unlimited';
            } else {
                $tier->wallet_balance = (float) preg_replace('/[₦,\s]/', '', $tier->wallet_balance);
            }

            return $tier;
        });

        $totalTiers = $tiers->count();
        $highestDailyLimit = $tiers->max('daily_limit') ?: 0;

       #   Get the numeric wallet balances only (ignore 'unlimited')
        $numericBalances = $tiers->filter(function($tier) {
            return is_numeric($tier->wallet_balance);
        })->pluck('wallet_balance');

        $maxWalletBalance = $numericBalances->max() ?: 0;

        $stats = [
            'total_tiers' => $totalTiers,
            'highest_daily_limit' => $highestDailyLimit,
            'max_wallet_balance' => $maxWalletBalance
        ];

        return view('dashboard.transactions.tier-settings', compact('tiers', 'stats'));
    }




    public function updateTier(Request $request): \Illuminate\Http\RedirectResponse
    {
        try {
           #   Find the tier by ID from the request
            $tier = Tier::findOrFail($request->id);

           #   Selectively update only these specific columns (exclude 'id')
            $updateData = $request->only([
                'status',
                'daily_limit',
                'wallet_balance'
            ]);

            $tier->update($updateData);
            return redirect()->back()->with('success', 'Tier updated successfully!');

        } catch (\Exception $e) {
           #   Log the error for debugging
            \Log::error('Failed to update tier', [
                'tier_id' => $tier->id,
                'data' => $updateData ?? [],
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return redirect()->back()->with('error', 'Unable to process request. Please try again.');
        }
    }


    public function saveDollarRate(GlobalRequest $request)
    {
        try {
            $validated = $request->validated();
            Settings::set('dollar_conversion_rate', $validated['dollar_rate']);

            return back()->with('success', 'Dollar conversion rate updated successfully.');
        } catch (\Throwable $e) {
            \Log::error('Failed to save dollar rate: ' . $e->getMessage());
            return back()->with('error', 'Something went wrong. Try again.');
        }
    }

    public  function getPaymentServices()
    {
        $charges = PaymentServiceCharges::all();
        return view('dashboard.transactions.set_payment_service', compact('charges'));

    }

    public function saveServiceCharges(GlobalRequest $request)
    {
        $validated = $request->validated();
        foreach ($validated['services'] as $service) {
            PaymentServiceCharges::updateOrCreate(
                ['services' => $service['type']],
                ['amount' => $service['rate']]
            );
        }

        return back()->with('success', 'Payment service rates saved successfully.');
    }


    public function deleteServiceCharge($id)
    {
        try {
            $charge = PaymentServiceCharges::findOrFail($id);
            $charge->delete();

            return redirect()->back()->with('success', 'Service charge deleted successfully.');
        } catch (\Exception $e) {
            Log::error('Error deleting payment service charge: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to delete service charge.');
        }
    }



    /**
     * Display the emergency notification page
     */
    public function allAnnoucement()
    {
        $announcement = Announcement::get();
        return view('dashboard.notification.announcement', compact('announcement'));
    }

    /**
     * Send emergency notification to all users
     */

    public function sendAnnouncement(Request $request)
    {
        try {
            $announcement = Announcement::first();

            if ($announcement) {
                $announcement->update([
                    'message' => $request->message
                ]);
            } else {
                Announcement::create([
                    'message' => $request->message
                ]);
            }
            AdminActivityLog::track(
                'Announcement',
                "Sent announcement broadcast"
            );

            return redirect()->back()->with('success', 'Announcement sent.');

        } catch (\Exception $e) {
            Log::error('Failed to send emergency notification: ' . $e->getMessage());

            return redirect()->back()
                ->with('error', 'Failed to send emergency notification. Please try again.')
                ->withInput();
        }
    }


    /**
     * Delete an emergency notification
     */
    public function delete($id)
    {
        try {
            $notification = Announcement::findOrFail($id);

            $notification->delete();

            return redirect()->back()->with('success', 'record deleted successfully.');

        } catch (\Exception $e) {
            Log::error('Failed to delete emergency notification: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to delete emergency notification.');
        }
    }

    public function updateUserTier(Request $request, User $user)
    {
        $request->validate([
            'account_level' => 'required|in:tier_1,tier_2,tier_3',
        ]);

        $oldTier = $user->account_level;

        $user->update([
            'account_level' => $request->account_level,
        ]);



        return back()->with('success', 'User tier updated successfully.');
    }


    public function updateUser(Request $request, User $user)
    {
        $validated = $request->validate([
            'first_name'               => 'required|string|max:191',
            'last_name'                => 'required|string|max:191',
            'maiden'                   => 'nullable|string|max:191',
            'email'                    => 'required|email|max:191|unique:users,email,' . $user->id,
            'phone'                    => 'required|string|max:191|unique:users,phone,' . $user->id,
            'username'                 => 'required|string|max:191|unique:users,username,' . $user->id,
            'dob'                      => 'nullable|date',
            'gender'                   => 'nullable|in:male,female,other',
            'country'                  => 'nullable|string|max:191',
            'referral_code'            => 'nullable|string|max:191',
            'referral_bonus'           => 'nullable|numeric|min:0',
            'role'                     => 'required|string|max:191',
            'account_type'             => 'required|string|max:191',
            'account_level'            => 'nullable|in:tier_0,tier_1,tier_2,tier_3',
            'kyc_status'               => 'required|in:pending,verified,rejected,failed',
            'kyc_type'                 => 'required|string|max:191',
            'reason_restriction'       => 'nullable|string|max:191',
            'new_password'             => 'nullable|string|min:8',
            'new_pin'                  => 'nullable|digits:4',
            'wallet_status'            => 'nullable|in:active,locked,suspended,inactive',
        ]);

        DB::transaction(function () use ($request, $user, $validated) {
            $isRestricted = $request->boolean('is_account_restricted');

            $updateData = [
                'first_name'               => $validated['first_name'],
                'last_name'                => $validated['last_name'],
                'maiden'                   => $validated['maiden'] ?? null,
                'email'                    => $validated['email'],
                'phone'                    => $validated['phone'],
                'username'                 => $validated['username'],
                'dob'                      => $validated['dob'] ?? null,
                'gender'                   => $validated['gender'] ?? null,
                'country'                  => $validated['country'] ?? null,
                'referral_code'            => $validated['referral_code'] ?? null,
                'referral_bonus'           => $validated['referral_bonus'] ?? '0',
                'role'                     => $validated['role'],
                'account_type'             => $validated['account_type'],
                'account_level'            => $validated['account_level'] ?? null,
                'kyc_status'               => $validated['kyc_status'],
                'kyc_type'                 => $validated['kyc_type'],
                'is_active'                => $request->boolean('is_active'),
                'is_account_restricted'    => $isRestricted,
                'reason_restriction'       => $isRestricted
                    ? ($validated['reason_restriction'] ?? $user->reason_restriction)
                    : null,
                'restriction_date'         => $isRestricted
                    ? ($user->restriction_date ?? now()->toDateTimeString())
                    : null,
                'is_ban'                   => $request->boolean('is_ban'),
                'view'                     => $request->boolean('view'),
                'has_completed_onboarding' => $request->boolean('has_completed_onboarding'),
                'email_verified_at'        => $request->boolean('email_verified')
                    ? ($user->email_verified_at ?? now())
                    : null,
            ];

            if (!empty($validated['new_password'])) {
                $updateData['password'] = Hash::make($validated['new_password']);
            }

            if (!empty($validated['new_pin'])) {
                $updateData['pin'] = Hash::make($validated['new_pin']);
            }

            $user->update($updateData);

            // Update Wallet Status & Limit Breach Flag
            if ($user->wallet && !empty($validated['wallet_status'])) {
                $wallet = $user->wallet()->lockForUpdate()->first();
                $newWalletStatus = $validated['wallet_status'];

                $wallet->update([
                    'status'             => $newWalletStatus,
                    // Automatically clear limit-exceeded lock flag when reactivating
                    'has_exceeded_limit' => !($newWalletStatus === 'active') && $request->boolean('has_exceeded_limit'),
                ]);
            }
        });

        return back()->with('success', 'User and wallet status updated successfully.');
    }


    public function saveKoraPayAccountSettings(Request $request)
    {
        // 1. Updated validation rules to use korapay_* and allowed bank codes
        $request->validate([
            'korapay_account_trigger' => 'required|in:immediate,tier_1',
            'korapay_default_bank'    => 'nullable|in:035,103,107,070,104,214',
        ]);

        try {
            DB::beginTransaction();

            // 2. Persist the updated engine workflow parameters
            Settings::set('korapay_account_trigger', $request->input('korapay_account_trigger'));

            // Save the default bank selection (saves as null/empty if "Autoselect" is picked)
            Settings::set('korapay_default_bank', $request->input('korapay_default_bank'));

            // 3. Keep tracking administrative oversight
            AdminActivityLog::track(
                'Settings',
                'Updated Korapay Virtual Account Provisioning Rules & Default Bank Routing'
            );

            DB::commit();
            return redirect()->back()->with('success', 'Korapay account configurations updated successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Failed to update Korapay rules: ' . $e->getMessage());
        }
    }


    public function KYCConfiguration()
    {

        return view('dashboard.kyc.kyc_configuaration');

    }


    public function saveTierThreeVerificationMode(\Illuminate\Http\Request $request)
    {
        try {
            $validated = $request->validate([
                'tier_three_mode' => 'required|in:passport,address'
            ]);

            $newMode = $validated['tier_three_mode'];

            Settings::set('tier_three_verification_mode', $newMode);

            // Dynamic readable message depending on what was selected
            $friendlyName = $newMode === 'passport' ? 'International Passport' : 'Address Verification';
            $message = "Tier 3 verification pipeline updated successfully to " . $friendlyName . ".";

            return redirect()->back()->with('success', $message);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'An error occurred while updating the verification mode: ' . $e->getMessage());
        }
    }



    public function saveCryptoToCashPercentage(Request $request)
    {
        try {
            $validated = $request->validate([
                'crypto_to_cash_percentage' => 'required|numeric|min:0|max:100'
            ]);

            $percentage = number_format((float)$validated['crypto_to_cash_percentage'], 2, '.', '');

            // Save setting with key 'crypto_to_cash_percentage'
            Settings::set('crypto_to_cash_percentage', $percentage);

            $message = "Crypto-to-Cash conversion percentage updated successfully to " . $percentage . "%.";

            return redirect()->back()->with('success', $message);
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'An error occurred while updating the percentage rate: ' . $e->getMessage());
        }
    }

    public function saveCryptoToCashProvider(Request $request)
    {
        try {
            $validated = $request->validate([
                'crypto_to_cash_provider' => 'required|string|in:sugo_africa,breet',
            ]);

            $provider = $validated['crypto_to_cash_provider'];
            Settings::set('crypto_to_cash_provider', $provider);

            $label = $provider === 'breet' ? 'Breet' : 'Sogo Africa';

            return redirect()->back()->with('success', "Active Crypto-to-Cash provider switched to {$label}.");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'An error occurred while updating the crypto-to-cash provider: ' . $e->getMessage());
        }
    }
    public function updateAlertEmail(Request $request)
    {
        $request->validate([
            'admin_alert_email' => ['required', 'email', 'max:255'],

        ]);

        Settings::set('admin_alert_email', $request->admin_alert_email);

        // 3. Return with success flash message
        return redirect()->back()->with('success', 'Alert Email Updated Successfully');
    }

    /**
     * Update the dynamic New Device Security Policy (24-hour transaction limit & ON/OFF toggle).
     */
    public function updateNewDevicePolicy(Request $request)
    {
        $admin = auth('admin')->user();
        if (
            !$admin
            || (
                $admin->role !== 'super_admin'
                && method_exists($admin, 'hasPermissionTo')
                && !$admin->can('manage settings')
            )
        ) {
            abort(403, 'Unauthorized to manage security settings.');
        }

        $validated = $request->validate([
            'new_device_policy_enabled' => ['nullable', 'boolean'],
            'new_device_limit'          => ['required', 'numeric', 'min:100', 'max:100000000'],
        ]);

        $enabled = filter_var($request->input('new_device_policy_enabled', false), FILTER_VALIDATE_BOOLEAN);
        $limit   = number_format((float) $validated['new_device_limit'], 2, '.', '');

        Settings::set('new_device_policy_enabled', $enabled ? '1' : '0');
        Settings::set('new_device_limit', $limit);

        AdminActivityLog::track(
            'Security Settings',
            sprintf(
                'Updated New Device Policy: %s (24h limit: ₦%s)',
                $enabled ? 'ENABLED' : 'DISABLED',
                number_format((float) $limit, 2)
            )
        );

        return redirect()->back()->with(
            'success',
            'New Device Security Policy ' . ($enabled ? 'activated' : 'disabled') . ' (24h limit: ₦' . number_format((float) $limit, 2) . ').'
        );
    }


    public function updateVirtualCardThresholdBalance(Request $request)
    {
        // Handle saving if the setting type is low_balance_threshold
        if ($request->input('setting_type') === 'low_balance_threshold') {
            $request->validate([
                'low_balance_threshold' => ['required', 'numeric', 'min:0'],
            ]);

            Settings::set('low_balance_threshold', $request->low_balance_threshold);

            return redirect()->back()->with('success', 'Low balance threshold updated successfully.');
        }

    }

    public function saveSafeHavenSweepSettings(Request $request)
    {
        $shouldSweep = $request->has('should_sweep') ? true : false;

        if ($shouldSweep) {
            $request->validate([
                'safehaven_sweep_account' => 'required|numeric|digits:10',
            ]);
        } else {
            $request->validate([
                'safehaven_revenue_account' => 'required|numeric|digits:10',
                'safehaven_fee_absorption_account' => 'required|numeric|digits:10',
            ]);
        }

        try {
            DB::beginTransaction();

            Settings::set('should_sweep', $shouldSweep);

            if ($shouldSweep) {
                Settings::set('safehaven_sweep_account', $request->input('safehaven_sweep_account'));
                Settings::set('safehaven_revenue_account', null);
                Settings::set('safehaven_fee_absorption_account', null);
                Settings::set('vtpass_revenue_account', null);
            } else {
                Settings::set('safehaven_revenue_account', $request->input('safehaven_revenue_account'));
                Settings::set('safehaven_fee_absorption_account', $request->input('safehaven_fee_absorption_account'));
                Settings::set('safehaven_sweep_account', null);
            }

            AdminActivityLog::track(
                'Settings',
                'Updated SafeHaven & VTPass Settlement Mappings'
            );

            DB::commit();
            return redirect()->back()->with('success', 'SafeHaven settlement configurations updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->back()->with('error', 'Failed to update settlement settings: ' . $e->getMessage());
        }
    }

}
