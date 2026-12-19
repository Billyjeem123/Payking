<?php

namespace App\Http\Controllers\v1\Payment;

use App\Exceptions\SafeHavenException;
use App\Helpers\PaymentLogger;
use App\Helpers\Utility;
use App\Http\Controllers\Controller;
use App\Http\Requests\KoraPayTransferRequest;
use App\Models\KoraPayTransaction;
use App\Models\PlatformFee;
use App\Models\TransactionFee;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\Wallet;
use App\Services\KoraPayService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class KoraPayTransferController extends Controller
{
    protected KoraPayService $service;
    public mixed $default_account;

    public function __construct( KoraPayService $service)
    {
        $this->service = $service;
    }

    public function transferToBank($data)
    {
        Utility::ensureIsNotRateLimited();

        $result = $this->processTransfer($data);
        $isSuccess = $result['success'] ?? $result['status'] ?? false;

        if ($isSuccess) {
            return response()->json([
                'success' => true,
                'message' => 'Transfer successful',
                'data'    => $result['data'] ?? null
            ]);
        }

        return $result;
    }

    /**
     * @throws \Throwable
     */
    public function processTransfer(array $data): array
    {
        $user = Auth::user();
        $idempotencyKey = request()->attributes->get('idempotency_key');

        $authCheck = $this->verifyTransactionAuthenticity($user, $data, $idempotencyKey);
        if ($authCheck) {
            return $authCheck;
        }

        return Utility::executeWithWalletLock(function () use ($user, $data, $idempotencyKey) {

            $reference = $this->generateReference();

            # 1. Verify PIN
            if (!$this->verifyTransactionPin($user, $data['transaction_pin'])) {
                return [
                    'success' => false,
                    'message' => "Invalid transaction PIN",
                    'data'    => []
                ];
            }

            # 2. Check transaction limits
            [$limitOk, $limitMessage] = TransactionLog::checkLimits($user, $data['amount']);
            if (!$limitOk) {
                return [
                    'success' => false,
                    'message' => $limitMessage,
                    'data'    => []
                ];
            }

            # 3. Duplicate and fraud checks
            $this->isDuplicateTransfer($user, $data['amount'], $data['account_number'], $data['bank_code']);

            # 4. Calculate fees
            $feeCalculation = $this->calculateTransactionFee('korapay', 'transfer', $data['amount']);
            $feeAmount =  ($feeCalculation['fee'] ?? 0);
            $transferAmount =  $data['amount'];
            $totalAmount =  bcadd((string) $transferAmount, (string) $feeAmount, 2);

            # 5. Name Enquiry
            $nameEnquiryResult = $this->service->resolveAccountNumber([
                'account_number' => $data['account_number'],
                'bank_code'      => $data['bank_code']
            ]);

            if (!$nameEnquiryResult['success']) {
                PaymentLogger::error('[KORAPAY-TRANSFER] Name enquiry validation failed', [
                    'correlation_id' => $idempotencyKey,
                    'account_number' => $data['account_number'],
                    'bank_code'      => $data['bank_code']
                ]);

                return [
                    'success' => false,
                    'message' => 'Unable to verify account details. Please check and try again.',
                    'data'    => []
                ];
            }

            $verifiedAccountName = $nameEnquiryResult['data']['account_name'];
            $isWalletDebited = false;

            # 6. Database transaction with proper rollback
            try {
                return DB::transaction(function () use (
                    $user,
                    $data,
                    $reference,
                    $transferAmount,
                    $feeAmount,
                    $totalAmount,
                    $feeCalculation,
                    $idempotencyKey,
                    $verifiedAccountName,
                    &$isWalletDebited
                ) {
                    # Lock wallet row and verify funds availability
                    $wallet = $this->lockWalletForBankTransfer($user, $totalAmount, $reference);
                    $walletId = $wallet->id;

                    # Create initial pending transaction log
                    $transaction = $this->createTransactionLog($user, [
                        'amount'        => $data['amount'],
                        'accountNumber' => $data['account_number'],
                        'accountName'   => $verifiedAccountName,
                        'bankCode'      => $data['bank_code'],
                        'merchantTxRef' => $reference,
                        'charges'   => $feeCalculation['fee'],
                        'total_amount'  => $totalAmount,
                        'senderName'    => trim($user->first_name . " " . $user->last_name),
                        'narration'     => $data['narration'] ?? '',
                    ], $reference, 'pending');

                    $korapayTransaction = $this->createKoraPayTransactionRecord($transaction, $reference, $data, 'pending');

                    # -----------------------------------------------------------------------------------------
                    # PRE-DEBIT PREPARATION: Freeze starting balance & execute atomic debit BEFORE KoraPay API
                    # -----------------------------------------------------------------------------------------
                    $startingBalance =  $wallet->amount;
                    $balanceAfterTransfer = $startingBalance - $transferAmount;
                    $balanceAfterTotal = $startingBalance - $totalAmount;

                    # Perform atomic wallet deduction immediately to protect balance against instant webhooks
                    Wallet::where('id', $walletId)
                        ->where('amount', '>=', $totalAmount)
                        ->where('locked_amount', '>=', $totalAmount)
                        ->update([
                            'amount'        => DB::raw('amount - ' . $totalAmount),
                            'locked_amount' => DB::raw('locked_amount - ' . $totalAmount)
                        ]);

                    $isWalletDebited = true;

                    # 7. Execute Transfer API Call
                    $transferParams = [
                        'reference'   => $reference,
                        'amount'      => $data['amount'],
                        'currency'    => 'NGN',
                        'narration'   => $data['narration'] ?? "Wallet Cashout",
                        'destination' => [
                            'type'           => 'bank_account',
                            'bank_code'      => $data['bank_code'],
                            'account_number' => $data['account_number'],
                            'customer'       => [
                                'name'  => $verifiedAccountName,
                                'email' => $user->email,
                            ]
                        ]
                    ];

                    try {
                        $response = $this->service->executeTransfer($transferParams, $user);
                        $apiSuccess = $response['success'] ?? false;
                        $responseData = $response['data'] ?? [];
                    } catch (Throwable $apiEx) {
                        $apiSuccess = false;
                        $errorMsg = $apiEx->getMessage();
                    }

                    # Check if API call failed
                    if (!$apiSuccess) {
                        $errorData = ['message' => $errorMsg ?? 'Failed connecting to payout endpoint'];

                        # Revert local atomic debit since API call rejected transfer
                        Wallet::where('id', $walletId)->update([
                            'amount' => DB::raw('amount + ' . $totalAmount)
                        ]);

                        $freshWallet = $wallet->fresh();
                        $this->updateTransactionFailed($transaction, $errorData, $freshWallet->amount);

                        PaymentLogger::error('[KORAPAY-TRANSFER] Payout execution failed - wallet debits reverted', [
                            'correlation_id' => $idempotencyKey,
                            'user_id'        => $user->id,
                            'reference'      => $reference,
                        ]);

                        return [
                            'success' => false,
                            'message' => $errorData['message'] ?? 'Transfer failed. Please try again later.',
                            'data'    => []
                        ];
                    }

                    # API succeeded - update logs using pre-calculated snapshots
                    $this->updateTransactionSuccess(
                        $transaction,
                        $responseData,
                        $korapayTransaction,
                        $startingBalance,
                        $balanceAfterTransfer
                    );

                    # Record fee
                    if ($feeAmount > 0) {
                        $this->recordFeeTransactionOnly(
                            $transaction,
                            $feeCalculation,
                            'korapay',
                            $balanceAfterTransfer,
                            $balanceAfterTotal
                        );
                    }

                    PaymentLogger::log("[KORAPAY-TRANSFER-{$reference}] Executed successfully", [
                        'correlation_id' => $idempotencyKey,
                        'user_id'        => $user->id,
                        'amount'         => $data['amount'],
                        'fee'            => $feeAmount
                    ]);

                    return [
                        'success' => true,
                        'message' => 'Transfer is processing smoothly',
                        'data'    => [
                            'reference'             => $reference,
                            'amount'                => $data['amount'],
                            'fee'                   => $feeAmount,
                            'total'                 => $totalAmount,
                            'account_name'          => $verifiedAccountName,
                            'account_number'        => $data['account_number'],
                            'bank_code'             => $data['bank_code'],
                            'transaction_reference' => $responseData['reference'] ?? $reference,
                        ]
                    ];
                });

            } catch (Throwable $e) {
                PaymentLogger::error('[KORAPAY-TRANSFER] Runtime transaction loop exception occurred', [
                    'correlation_id' => $idempotencyKey,
                    'user_id'        => $user->id,
                    'reference'      => $reference,
                    'exception'      => $e->getMessage(),
                ]);

                try {
                    $wallet = Wallet::where('user_id', $user->id)->first();
                    if ($wallet) {
                        if ($isWalletDebited) {
                            Wallet::where('id', $wallet->id)->update([
                                'amount' => DB::raw('amount + ' . $totalAmount)
                            ]);
                        } else if ($wallet->locked_amount >= $totalAmount) {
                            $this->unlockWallet($wallet->id, $totalAmount);
                        }
                    }
                } catch (Throwable $unlockException) {
                    PaymentLogger::log('[KORAPAY-TRANSFER] Core catch failed to revert wallet footprint', [
                        'exception' => $unlockException->getMessage()
                    ]);
                }

                return [
                    'success' => false,
                    'message' => $e->getMessage(),
                    'data'    => []
                ];
            }

        }, 'TRANSFER', $idempotencyKey);
    }

    private function unlockWallet(int $walletId, float $amount): void
    {
        Wallet::where('id', $walletId)
            ->where('locked_amount', '>=', $amount)
            ->update([
                'locked_amount' => DB::raw('locked_amount - ' . $amount)
            ]);
    }

    private function updateTransactionFailed($transaction, $errorMessage, float $currentBalance = null): void
    {
        $walletBalance = $currentBalance ?? $transaction->wallet->fresh()->amount;

        $transaction->update([
            'status'            => 'failed',
            'amount_before'     => $walletBalance,
            'amount_after'      => $walletBalance,
            'provider_response' => array_merge(
                is_array($transaction->payload) ? $transaction->payload : [],
                [
                    'failed_at'     => now()->toDateTimeString(),
                    'error_message' => $errorMessage
                ]
            )
        ]);
    }

    private function isDuplicateTransfer($sender, $amount, string $accountNumber, string $bankCode): void
    {
        $exists = TransactionLog::where('user_id', $sender->id)
            ->where('amount', $amount)
            ->where('category', 'external_bank_transfer')
            ->where('payload->accountNumber', $accountNumber)
            ->where('payload->bankCode', $bankCode)
            ->where('created_at', '>', now()->subMinutes(5))
            ->exists();

        if ($exists) throw new Exception('Potential duplicate detected. Please wait 5 minutes.', 429);
    }

    public function lockWalletForBankTransfer(User $sender, float $amount, string $reference): Wallet
    {
        $wallet = Wallet::where('user_id', $sender->id)->lockForUpdate()->first();

        if (!$wallet) throw new Exception("Wallet not found");

        if (($wallet->amount - $wallet->locked_amount) < $amount) {
            throw new Exception("Insufficient available balance");
        }

        $wallet->increment('locked_amount', $amount);

        return $wallet->refresh();
    }

    private function generateReference(): string
    {
        return Utility::txRef("bank-transfer", "korapay", false);
    }

    private function verifyTransactionPin($user, string $pin): bool
    {
        return password_verify($pin, $user->pin);
    }

    private function createTransactionLog(User $user, array $transferData, string $reference, string $status)
    {
        unset($transferData['transaction_pin']);
        $wallet = $user->wallet;

        return TransactionLog::create([
            'user_id'               => $user->id,
            'wallet_id'             => $wallet->id,
            'type'                  => 'debit',
            'category'              => 'external_bank_transfer',
            'charges'              => $transferData['charges'] ?? 0,
            'amount'                => $transferData['amount'],
            'transaction_reference' => $reference,
            'service_type'          => 'external_bank_transfer',
            'amount_before'         => $wallet->amount,
            'amount_after'          => $wallet->amount,
            'status'                => $status,
            'idempotency_key'       => request()->attributes->get('idempotency_key'),
            'provider'              => 'korapay',
            'channel'               => 'korpay_channel',
            'currency'              => 'NGN',
            'image'                 => $this->getBankLogoByCode($transferData['bankCode']),
            'description'           => 'Sent to ' . $transferData['accountName'],
            'payload'               => $transferData,
        ]);
    }


    public function getBankLogoByCode($code)
    {
        $banks = json_decode(file_get_contents(public_path('banks.json')), true);
        foreach ($banks as $bank) {
            if ($bank['code'] === $code) {
                return $bank['logo'];
            }
        }

        return request()->image;
    }

    private function createKoraPayTransactionRecord($transaction, string $reference, array $transferData, string $status)
    {
        return KoraPayTransaction::create([
            'user_id'              => $transaction->user_id,
            'transaction_log_id'   => $transaction->id,
            'merchant_reference'   => $reference,
            'korapay_reference'    => null,
            'amount'               => $transferData['amount'],
            'fee'                  => $transaction->fee ?? 0.00,
            'total_amount'         => $transaction->total_amount ?? $transferData['amount'],
            'currency'             => 'NGN',
            'type'                 => 'payout',
            'status'               => $status,
            'account_number'       => $transferData['account_number'] ?? null,
            'account_name'         => $transferData['account_name'] ?? null,
            'bank_code'            => $transferData['bank_code'] ?? null,
            'narration'            => $transferData['narration'] ?? 'Wallet Withdrawal',
            'raw_response_payload' => null,
        ]);
    }

    private function updateTransactionSuccess(
        $transaction,
        array $transferResponse,
        $korapayTransaction,
        float $amountBefore,
        float $amountAfter
    ): void {
        $transaction->update([
            'status'                => 'processing',
            'transaction_reference' => $transferResponse['reference'] ?? $transaction->transaction_reference,
            'amount_before'         => $amountBefore,
            'amount_after'          => $amountAfter,
            'provider_response'     => array_merge(
                is_array($transaction->payload) ? $transaction->payload : [],
                [
                    'accepted_at'      => now()->toDateTimeString(),
                    'korapay_response' => $transferResponse
                ]
            )
        ]);

        $korapayTransaction->update([
            'korapay_reference'    => $transferResponse['reference'] ?? null,
            'fee'                  => $transferResponse['fee'] ?? $korapayTransaction->fee,
            'total_amount'         => ($transferResponse['amount'] ?? 0) + ($transferResponse['fee'] ?? 0.00),
            'currency'             => $transferResponse['currency'] ?? 'NGN',
            'status'               => strtolower($transferResponse['status'] ?? 'processing'),
            'account_number'       => $transferResponse['destination']['account_number'] ?? $korapayTransaction->account_number,
            'account_name'         => $transferResponse['destination']['account_name'] ?? $korapayTransaction->account_name,
            'bank_code'            => $transferResponse['destination']['bank_code'] ?? $korapayTransaction->bank_code,
            'bank_name'            => $transferResponse['destination']['bank_name'] ?? $korapayTransaction->bank_name,
            'raw_response_payload' => $transferResponse,
        ]);
    }

    private function getTransactionType($transaction): string
    {
        $typeMapping = [
            'deposit'    => 'deposit',
            'transfer'   => 'transfer',
            'withdrawal' => 'withdrawal',
            'payment'    => 'payment',
        ];

        return $typeMapping[$transaction->category] ?? 'other';
    }

    private function recordFeeTransactionOnly($transaction, $feeCalculation, $provider, $balanceBeforeTotal, $balanceAfterTotal): void
    {
        if (!$feeCalculation['success'] || ($feeCalculation['fee'] ?? 0) <= 0) {
            return;
        }
        $feeAmount =  $feeCalculation['fee'];

        $feeTransaction = $this->createCompletedFeeTransaction(
            $transaction->user,
            $transaction,
            $feeAmount,
            $transaction->transaction_reference,
            $feeCalculation,
            $provider,
            $balanceBeforeTotal,
            $balanceAfterTotal
        );

        PaymentLogger::log('Fee transaction recorded (wallet already debited)', [
            'fee_transaction_id'    => $feeTransaction->id,
            'parent_transaction_id' => $transaction->id,
            'fee_amount'            => $feeAmount,
            'fee_percentage'        => $feeCalculation['fee_percentage'] ?? 0,
            'balance_before_fee'    => $balanceBeforeTotal,
            'balance_after_fee'     => $balanceAfterTotal,
        ]);
    }

    private function createCompletedFeeTransaction($user, $mainTransaction, $feeAmount, $reference, $feeCalculation, $provider, $balanceBefore, $balanceAfter)
    {

       return  PlatformFee::create([
            'transaction_id'   => $mainTransaction->id,
            'user_id'          => $user->id,
            'fee_amount'       => $feeAmount,
            'fee_percentage'   => $feeCalculation['fee_percentage'] ?? 0,
            'provider'         => $provider,
            'transaction_type' => $this->getTransactionType($mainTransaction),
        ]);

    }

    private function calculateTransactionFee($provider, $type, $amount): array
    {
        try {
            $feeRule = TransactionFee::where('provider', $provider)
                ->where('type', $type)
                ->where('min', '<=', $amount)
                ->where('max', '>=', $amount)
                ->first();

            if (!$feeRule) {
                return [
                    'success'     => true,
                    'message'     => "No fee structure configured for {$provider} {$type} - proceeding with zero fee",
                    'fee'         => 0,
                    'fee_type'    => 'flat',
                    'fee_rule_id' => null,
                ];
            }

            $fee = $feeRule->fee;

            return [
                'success'      => true,
                'message'      => 'Fee calculated successfully',
                'fee'          =>  $fee,
                'fee_type'     => 'flat',
                'fee_rule_id'  => $feeRule->id,
                'amount_range' => [
                    'min' => $feeRule->min,
                    'max' => $feeRule->max,
                ],
            ];
        } catch (Exception $e) {
            PaymentLogger::error('Fee calculation error - proceeding with zero fee', [
                'provider' => $provider,
                'type'     => $type,
                'amount'   => $amount,
                'error'    => $e->getMessage()
            ]);

            return [
                'success'     => true,
                'message'     => 'Fee calculation failed - proceeding with zero fee',
                'fee'         => 0,
                'fee_type'    => 'flat',
                'fee_rule_id' => null,
            ];
        }
    }

    protected function verifyTransactionAuthenticity(User $user, array $data, ?string $idempotencyKey): ?array
    {
        if ($idempotencyKey) {
            $existingTransaction = TransactionLog::where('idempotency_key', $idempotencyKey)->first();

            if ($existingTransaction) {
                PaymentLogger::log('Idempotent request detected', [
                    'user_id'                 => $user->id,
                    'idempotency_key'         => $idempotencyKey,
                    'existing_transaction_id' => $existingTransaction->id
                ]);

                return [
                    'success' => true,
                    'message' => 'Transaction already processed successfully',
                    'data'    => [
                        'transaction_reference' => $existingTransaction->transaction_reference,
                        'status'                => $existingTransaction->status,
                        'amount'                => $existingTransaction->amount,
                        'category'              => $existingTransaction->category,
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
        if ($firstAccountNumber === $data['account_number']) {
            return [
                'success' => false,
                'message' => 'Self transfer is prohibited',
            ];
        }

        return null;
    }
}
