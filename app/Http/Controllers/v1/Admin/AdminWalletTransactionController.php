<?php

namespace App\Http\Controllers\v1\Admin;

use App\Helpers\Utility;
use App\Http\Controllers\Controller;
use App\Http\Requests\AdminWalletRequest;
use App\Models\AdminActivityLog;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\AdminWalletFundedNotification;
use App\Services\ActivityTracker;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AdminWalletTransactionController extends Controller
{
    public $fraudDetection;

    public $tracker;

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
            $user = $this->getUserWithWallet($validated['user_id']);
            $transaction_type = $validated['transaction_type'];

            if (!$user->wallet && $transaction_type === 'debit') {
                return back()->with('error', 'User wallet not found.');
            }

            $reference = Utility::txRef("in-app", "system");

            DB::beginTransaction();

            if (!$user->wallet) {
                $createdWallet = Wallet::firstOrCreate(
                    ['user_id' => $user->id],
                    [
                        'amount' => '0.00',
                        'locked_amount' => '0.00',
                        'status' => 'active',
                    ]
                );
                $user->setRelation('wallet', $createdWallet);
            }

            $amount = $validated['amount'];
            $type = $transaction_type === 'credit' ? 'admin_credit' : 'admin_debit';
            $defaultDescription = $transaction_type === 'credit'
                ? 'Manual credit by admin to user wallet'
                : 'Manual debit by admin from user wallet';
            $description = !empty($validated['description'])
                ? trim((string) $validated['description'])
                : $defaultDescription;

            [$amount_before, $amount_after] = $this->applyWalletTransaction($user->wallet, $amount, $transaction_type);

            $log = $this->logTransaction(
                $user,
                $validated,
                $amount,
                $amount_before,
                $amount_after,
                $transaction_type,
                $reference,
                $description,
                $admin->id
            );

            $baseTrackingData = [
                'user_id' => $user->id,
                'transaction_id' => $log->id,
                'amount' => $amount_after,
                'provider' => $transaction_type === 'credit' ? 'admin_in_app_wallet_credit' : 'admin_in_app_wallet_debit',
                'reference' => $reference,
                'webhook_event' => 'successful',
                'ip' => $request->ip(),
                'processed_at' => now()->toISOString(),
            ];

            $this->tracker->track($type, $description, $baseTrackingData);

            $actionLabel = $transaction_type === 'credit' ? 'Credited' : 'Debited';
            $fullName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
            AdminActivityLog::track(
                'Wallet',
                "{$actionLabel} ₦" . number_format((float) $amount, 2) . " on wallet for {$fullName}"
            );

            DB::commit();

            if ($request->boolean('send_notification')) {
                try {
                    $user->notify(new AdminWalletFundedNotification(
                        $user,
                        $amount,
                        $transaction_type,
                        $reference,
                        $description
                    ));
                } catch (Throwable $notifyError) {
                    Log::warning('Admin wallet funding notification failed after commit', [
                        'user_id' => $user->id,
                        'reference' => $reference,
                        'error' => $notifyError->getMessage(),
                    ]);
                }
            }

            return back()->with('success', 'Wallet successfully ' . $transaction_type . 'ed.');
        } catch (Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            Log::error('Admin wallet funding failed: ' . $e->getMessage(), [
                'user_id' => $validated['user_id'] ?? null,
                'admin_id' => $admin->id ?? null,
            ]);

            return back()->withInput()->with('error', $e->getMessage());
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

    private function getUserWithWallet($userId)
    {
        return User::with('wallet')->findOrFail($userId);
    }

    private function applyWalletTransaction($wallet, $amount, $type): array
    {
        $amountStr = number_format((float) $amount, 2, '.', '');
        if (bccomp($amountStr, '0.00', 2) <= 0) {
            throw new \Exception('Transaction amount must be greater than zero.');
        }

        $lockedWallet = Wallet::where('id', $wallet->id)->lockForUpdate()->firstOrFail();
        $currentStr = number_format((float) $lockedWallet->amount, 2, '.', '');
        $lockedStr = number_format((float) ($lockedWallet->locked_amount ?? 0), 2, '.', '');

        if ($type === 'credit') {
            $newStr = bcadd($currentStr, $amountStr, 2);
        } elseif ($type === 'debit') {
            $availableStr = bcsub($currentStr, $lockedStr, 2);
            if (bccomp($availableStr, $amountStr, 2) < 0) {
                throw new \Exception('Insufficient available wallet balance.');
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

    private function logTransaction($user, $validated, $amount, $before, $after, $type, $reference, string $description, $adminId = null)
    {
        $amountStr = number_format((float) $amount, 2, '.', '');

        return TransactionLog::create([
            'user_id' => $user->id,
            'wallet_id' => $user->wallet->id,
            'amount' => $amountStr,
            'amount_before' => $before,
            'amount_after' => $after,
            'currency' => 'NGN',
            'description' => $description,
            'status' => 'successful',
            'type' => $type,
            'category' => $validated['funding_type'],
            'service_type' => $validated['funding_type'],
            'provider' => 'admin_manual',
            'transaction_reference' => $reference,
            'channel' => 'manual',
            'provider_response' => [
                'source' => 'admin_panel',
                'admin_id' => $adminId ?? auth('admin')->id(),
                'funding_type' => $validated['funding_type'],
            ],
        ]);
    }
}
