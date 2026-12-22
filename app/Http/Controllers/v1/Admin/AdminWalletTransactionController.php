<?php

namespace App\Http\Controllers\v1\Admin;

use App\Helpers\FraudLogger;
use App\Helpers\Utility;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdminWalletRequest;
use App\Models\AdminActivityLog;
use App\Models\TransactionLog;
use App\Models\User;
use App\Notifications\AdminWalletFundedNotification;
use App\Services\ActivityTracker;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AdminWalletTransactionController extends Controller
{


    public  $fraudDetection;

    public  $tracker;

    public function __construct(ActivityTracker $activityTracker)
    {
        $this->tracker = $activityTracker;
    }



    public function fund(AdminWalletRequest $request)
    {
        $admin = auth('admin')->user();
        if (!$admin || !$this->adminHasWalletFundPermission($admin)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Forbidden: missing fund user wallet permission.'], 403);
            }
            abort(403, 'Unauthorized action.');
        }

        $validated = $request->validated();

        try {
            # Step 1: Get user and wallet
            $user = $this->getUserWithWallet($validated['user_id']);
            if (!$user->wallet) {
                return back()->with('error', 'User wallet not found.');
            }

            $reference = Utility::txRef("in-app", "system");

//            $this->checkTransactionLimits($user, $validated['amount']);


            # Step 3: Begin transaction
            DB::beginTransaction();

            # Step 4: Update wallet balance under row lock and capture exact before/after balances
            $amount = $validated['amount'];
            $transaction_type = $validated['transaction_type'];

            $type = $transaction_type === 'credit' ? 'admin_credit' : 'admin_debit';
            $defaultDescription = $transaction_type === 'credit'
                ? 'Manual credit by admin to user wallet'
                : 'Manual debit by admin from user wallet';

            [$amount_before, $amount_after] = $this->applyWalletTransaction($user->wallet, $amount, $transaction_type);

            # Step 5: Create transaction log
            $log = $this->logTransaction($user, $validated, $amount, $amount_before, $amount_after, $transaction_type, $reference);

            # Step 6: Track activity
            $baseTrackingData = [
                'user_id' => $user->id,
                'transaction_id' => $log->id,
                'amount' => $user->wallet->amount,
                'provider' => 'admin_in_app_wallet_credit',
                'reference' => $reference ,
                'webhook_event' => "sucessful",
                'ip' => request()->ip(),
                'processed_at' => now()->toISOString(),
            ];


            $this->tracker->track($type, $defaultDescription, $baseTrackingData);
            AdminActivityLog::track(
                'Wallet',
                "Funded wallet for {$user->first_name} {$user->last_name}"
            );

            # Step 7: Notify user
            $user->notify(new AdminWalletFundedNotification(
                $user,
                $amount,
                $transaction_type,
                $reference,
                $validated['description']
            ));

            DB::commit();

            return back()->with('success', 'Wallet successfully ' . $transaction_type . 'ed.');
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Admin wallet funding failed: ' . $e->getMessage());
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Check transaction limits
     */
    public function checkTransactionLimits(User $sender, float $amount): void
    {
        [$limitOk, $limitMessage] = TransactionLog::checkLimits($sender, $amount);
        if (!$limitOk) {
            throw new TransferException($limitMessage, 403);
        }
    }

    private function adminHasWalletFundPermission($admin): bool
    {
        if (in_array($admin->role ?? null, ['super-admin', 'super_admin'], true)) {
            return true;
        }

        $rawPerms = $admin->getAttributes()['permissions'] ?? null;
        $perms = is_string($rawPerms) ? (json_decode($rawPerms, true) ?: []) : (is_array($rawPerms) ? $rawPerms : []);

        if (in_array('fund user wallet', $perms, true)) {
            return true;
        }

        if ($admin->exists) {
            if (method_exists($admin, 'hasRole') && $admin->hasRole('super-admin')) {
                return true;
            }

            if (method_exists($admin, 'can') && $admin->can('fund user wallet')) {
                return true;
            }
        }

        return false;
    }

    # Get user and their wallet
    private function getUserWithWallet($userId)
    {
        return User::with('wallet')->findOrFail($userId);
    }

    # Apply the wallet operation (credit or debit) under row lock with exact decimal math
    private function applyWalletTransaction($wallet, $amount, $type): array
    {
        $amountStr = number_format((float) $amount, 2, '.', '');
        if (bccomp($amountStr, '0.00', 2) <= 0) {
            throw new \Exception('Transaction amount must be greater than zero.');
        }

        $lockedWallet = Wallet::where('id', $wallet->id)->lockForUpdate()->firstOrFail();
        $currentStr   = number_format((float) $lockedWallet->amount, 2, '.', '');

        if ($type === 'credit') {
            $newStr = bcadd($currentStr, $amountStr, 2);
        } elseif ($type === 'debit') {
            if (bccomp($currentStr, $amountStr, 2) < 0) {
                throw new \Exception('Insufficient wallet balance.');
            }
            $newStr = bcsub($currentStr, $amountStr, 2);
        } else {
            throw new \InvalidArgumentException('Invalid wallet transaction type.');
        }

        $lockedWallet->amount = $newStr;
        $lockedWallet->save();
        $wallet->refresh();

        return [$currentStr, $newStr];
    }

# Log the transaction details
    private function logTransaction($user, $validated, $amount, $before, $after, $type, $reference)
    {
        $description = $validated['description'] ?? (
        $type === 'credit'
            ? 'Manual credit by admin to user wallet'
            : 'Manual debit by admin from user wallet'
        );

        return TransactionLog::create([
            'user_id' => $user->id,
            'wallet_id' => $user->wallet->id,
            'amount' => $amount,
            'amount_before' => $before,
            'amount_after' => $after,
            'currency' => 'NGN',
            'description' => $description,
            'status' => 'successful',
            'type' => $type,
            'category' => $validated['funding_type'],
            'service_type' => $validated['funding_type'],
            'purpose' => 'admin_wallet_' . $type,
            'payable_type' => 'App\\Models\\Wallet',
            'payable_id' => $user->wallet->id,
            'provider' => 'admin_manual',
            'transaction_reference' => $reference,
            'channel' => 'manual',
            'paid_at' => now(),
            'provider_response' => json_encode([
                'source' => 'admin_panel',
                'admin_id' => auth()->id(),
                'funding_type' => $validated['funding_type'],
            ]),
        ]);
    }


}
