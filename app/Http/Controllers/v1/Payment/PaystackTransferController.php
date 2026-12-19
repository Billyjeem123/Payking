<?php

namespace App\Http\Controllers\v1\Payment;

use App\Exceptions\APIException;
use App\Helpers\PaymentLogger;
use App\Helpers\Utility;
use App\Http\Controllers\Controller;
use App\Http\Requests\GlobalRequest;
use App\Models\TransactionLog;
use App\Models\User;
use App\Services\ActivityTracker;
use App\Services\PaystackTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class PaystackTransferController extends Controller
{
    private $transferService;

    public $tracker;

    public function __construct(PaystackTransferService $transferService,  ActivityTracker $tracker)
    {
        $this->transferService = $transferService;
        $this->tracker = $tracker;
    }

    /**
     * Transfer funds from wallet to bank
     * @throws APIException
     * @throws \Exception
     */

    public function transferToBank($data): JsonResponse|array
    {
        $user = Auth::user();
        $validated = $data;
        $idempotencyKey = request()->attributes->get('idempotency_key');

        Utility::ensureIsNotRateLimited();

       #  Verify transaction PIN
        if (!$this->verifyTransactionPin($user, $validated['transaction_pin'])) {
            return Utility::outputData(false, 'Invalid transaction PIN', null, 403);
        }

        $authCheck = $this->verifyTransactionAuthenticity($user, $validated, $idempotencyKey);
        if ($authCheck) {
            return $authCheck;
        }

        [$limitOk, $limitMessage] = TransactionLog::checkLimits($user, $validated['amount']);
        if (!$limitOk) {
            return Utility::outputData(false, $limitMessage, [], 403);
        }



        $transferData = [
            'amount' => $validated['amount'],
            'account_number' => $validated['account_number'],
            'bank_code' => $validated['bank_code'],
            'account_name' => $validated['account_name'],
            'bank_name' => $validated['bank_name'] ?? null,
            'narration' => $validated['narration'],
            'idempotency_key' => $idempotencyKey,
        ];
        $result = $this->transferService->transferToBank($user, $transferData);


        return Utility::outputData(
            $result['success'],
            $result['message'] ?? ($result['success'] ? 'Transfer successful' : 'Transfer failed'),
            $result['data'] ?? null,
            $result['success'] ? 200 : 200
        );
    }


    /**
     * Verify user's transaction PIN
     */
    private function verifyTransactionPin($user, string $pin): bool
    {
       #  Implement your PIN verification logic here
       #  This could be hashed PIN comparison
        return password_verify($pin, $user->pin);
    }

    public function verifyTransferStatus($reference)
    {
        return $this->transferService->verifyTransfer($reference);

    }


    protected function verifyTransactionAuthenticity(User $user, array $data, ?string $idempotencyKey): ?array {

        if ($idempotencyKey) {
            $existingTransaction = TransactionLog::where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingTransaction) {
                PaymentLogger::log('Idempotent request detected', [
                    'user_id' => $user->id,
                    'idempotency_key' => $idempotencyKey,
                    'existing_transaction_id' => $existingTransaction->id
                ]);

                return [
                    'success' => true,
                    'message' => 'Transaction already processed',
                    'data' => [
                        'transaction_reference' => $existingTransaction->transaction_reference,
                        'status' => $existingTransaction->status,
                        'amount' => $existingTransaction->amount,
                        'category' => $existingTransaction->category,
                    ],
                ];
            }
        }

        if (!$user->virtual_accounts || $user->virtual_accounts->isEmpty()) {
            return [
                'success' => false,
                'message' => 'User virtual account not found',
            ];
        }

        $firstAccountNumber = $user->virtual_accounts->first()->account_number ?? null;
        $isSelfTransfer = $firstAccountNumber === $data['account_number'];

        if ($isSelfTransfer) {
            return [
                'success' => false,
                'message' => 'Self transfer is prohibited',
            ];
        }

        # All checks passed
        return null;
    }

}
