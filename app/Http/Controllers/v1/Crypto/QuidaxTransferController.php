<?php

namespace App\Http\Controllers\v1\Crypto;

use App\Helpers\PaymentLogger;
use App\Helpers\Utility;
use App\Helpers\Web3Logger;
use App\Http\Controllers\Controller;
use App\Http\Requests\QuidaxTransferRequest;
use App\Models\CryptoProvider;
use App\Models\QuidaxTransaction;
use App\Models\QuidaxWallet;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\Wallet;
use App\Services\QuidaxService;
use Exception;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;


class QuidaxTransferController extends Controller
{
    private const SCALE = 8;
    private QuidaxService $service;

    public function __construct(QuidaxService $service)
    {
        $this->service = $service;
    }

    public function processTransfer(QuidaxTransferRequest $request): JsonResponse
    {
        Utility::ensureIsNotRateLimited();

        $validated = $request->validated();
        $logData = $validated;
        if (array_key_exists('transaction_pin', $logData)) {
            $logData['transaction_pin'] = '[REDACTED]';
        }
        Web3Logger::log("Quidax Transfer Request Initiated", ['data' => $logData]);

        $result = $this->processQuidaxTransaction($validated);

        if ($result['success'] ?? false) {
            return response()->json([
                'success' => true,
                'message' => 'Transfer initiated successfully',
                'data'    => $result['data'] ?? null,
            ], 200);
        }

        return response()->json($result, $result['code'] ?? 400);
    }

    public function processQuidaxTransaction(array $data): array
    {
        $user           = Auth::user();
        $idempotencyKey = request()->attributes->get('idempotency_key') ?? request()->header('X-Idempotency-Key');

        $reference = Utility::txRef("crypto");

        // 2. PIN Verification
        if (!$this->verifyTransactionPin($user, (string) ($data['transaction_pin'] ?? ''))) {
            return ['success' => false, 'message' => "Invalid transaction PIN", 'data' => [], 'code' => 422];
        }

        $currencyKey     = strtolower((string) $data['currency']);
        $paymentAddress  = $user->quidaxPaymentAddressByCurrency($currencyKey);
        $networkKey      = strtolower($paymentAddress->network ?? 'default');
        $requestedAmount = $this->decimal($data['amount'] ?? null);

        if (!$requestedAmount || bccomp($requestedAmount, '0', self::SCALE) <= 0) {
            return ['success' => false, 'message' => "Invalid transfer amount requested.", 'code' => 422];
        }

        // 3. Provider Rules Validation
        $provider = CryptoProvider::where('service_id', $currencyKey)->first();
        if (!$provider || empty($provider->wallet_address)) {
            return ['success' => false, 'message' => "Platform master receiving wallet configuration is missing.", 'code' => 422];
        }

        // 4. Fee Calculations
        $feeAnalysis = $this->service->calculateWithdrawalFee($currencyKey, $requestedAmount, $networkKey);
        if (!($feeAnalysis['success'] ?? false)) {
            return ['success' => false, 'message' => $feeAnalysis['message'] ?? "Failed to resolve network fee rules.", 'code' => 400];
        }

        $quidaxGasFee      = $this->decimal($feeAnalysis['quidax_network_fee'] ?? '0') ?? '0.00000000';
        $platformMarkupFee = $this->decimal($feeAnalysis['platform_withdrawal_fee'] ?? '0') ?? '0.00000000';
        $totalCombinedFee  = bcadd($quidaxGasFee, $platformMarkupFee, self::SCALE);

        $cryptoVolumeToSend = $requestedAmount;
        $totalAmountToDebit = bcadd($cryptoVolumeToSend, $totalCombinedFee, self::SCALE);

        // 5. Distributed Lock Boundary
        $lockKey = $idempotencyKey ? "quidax_tx_lock:{$idempotencyKey}" : "quidax_tx_lock_user:{$user->id}:{$currencyKey}";
        $lock    = Cache::lock($lockKey, 15);

        if (!$lock->get()) {
            return ['success' => false, 'message' => "Transaction processing in progress. Please wait.", 'code' => 429];
        }

        try {
            // STEP A: Lock & Debit Local Wallet (Fast, Local DB Transaction)
            $localDebit = DB::transaction(function () use (
                $user, $currencyKey, $totalAmountToDebit, $cryptoVolumeToSend, $quidaxGasFee, $platformMarkupFee,
                $reference, $idempotencyKey, $paymentAddress, $data
            ) {
                $lockedWallet = QuidaxWallet::where('user_id', $user->id)
                    ->where('currency', $currencyKey)
                    ->lockForUpdate()
                    ->first();

                $currentBalance = $this->decimal($lockedWallet?->amount ?? '0');

                if (!$lockedWallet || bccomp($currentBalance, $totalAmountToDebit, self::SCALE) < 0) {
                    return [
                        'success' => false,
                        'message' => "Insufficient wallet balance. You need " . number_format((float)$totalAmountToDebit, 4) . " " . strtoupper($data['currency']) . " to cover this transfer and its processing fees.",
                        'code'    => 422,
                    ];
                }

                $newBalance = bcsub($currentBalance, $totalAmountToDebit, self::SCALE);
                $currentUnswept = $this->decimal($lockedWallet->unswept_platform_fees ?? '0') ?? '0.00000000';
                $newUnswept     = bcadd($currentUnswept, $platformMarkupFee, self::SCALE);
                $lockedWallet->forceFill([
                    'amount'                => $newBalance,
                    'unswept_platform_fees' => $newUnswept,
                ])->save();

                $transaction = TransactionLog::create([
                    'user_id'               => $user->id,
                    'wallet_id'             => null, // transaction_logs.wallet_id FK references fiat wallets.id, not quidax_wallets.id
                    'type'                  => 'debit',
                    'category'              => 'crypto_withdrawal',
                    'image'                 => Utility::getCryptoIcon($currencyKey),
                    'charges'               => $platformMarkupFee,
                    'amount'                => $totalAmountToDebit,
                    'amount_before'         => $currentBalance,
                    'amount_after'          => $newBalance,
                    'transaction_reference' => $reference,
                    'service_type'          => 'crypto_wallet',
                    'status'                => 'pending',
                    'provider'              => 'quidax',
                    'channel'               => 'Blockchain',
                    'currency'              => strtoupper($currencyKey),
                    'network'               => strtoupper($paymentAddress->network ?? 'DEFAULT'),
                    'description'           => 'Crypto Transfer (' . strtoupper($currencyKey) . ')',
                    'idempotency_key'       => $idempotencyKey,
                    'payload'               => [
                        'net_sent'            => $cryptoVolumeToSend,
                        'quidax_network_fee'  => $quidaxGasFee,
                        'platform_markup_fee' => $platformMarkupFee,
                        'gross_debited'       => $totalAmountToDebit,
                        'destination_address' => $data['address'],
                    ],
                ]);

                $quidaxTx = QuidaxTransaction::create([
                    'transaction_log_id'  => $transaction->id,
                    'reference'           => $reference,
                    'type'                => 'withdrawal',
                    'amount'              => $totalAmountToDebit,
                    'currency'            => $currencyKey,
                    'network'             => strtolower($paymentAddress->network ?? 'default'),
                    'destination_address' => $data['address'],
                    'status'              => 'pending',
                ]);

                return [
                    'success'         => true,
                    'transaction'     => $transaction,
                    'quidax_tx'       => $quidaxTx,
                    'balance_before'  => $currentBalance,
                    'balance_after'   => $newBalance,
                ];
            }, 3);

            if (!($localDebit['success'] ?? false)) {
                return $localDebit;
            }

            /** @var TransactionLog $transaction */
            $transaction = $localDebit['transaction'];
            /** @var QuidaxTransaction $quidaxTx */
            $quidaxTx    = $localDebit['quidax_tx'];

            // STEP B: Network I/O OUTSIDE Database Transaction
            $transferParams = [
                'currency'         => $currencyKey,
                'amount'           => number_format((float)$cryptoVolumeToSend, 8, '.', ''),
                'fund_uid'         => $data['address'],
                'transaction_note' => $data['narration'] ?? 'User Outbound Payout',
                'reference'        => $reference,
                'network'          => strtolower($data['network']),
            ];

            $response = $this->service->executeTransfer($transferParams, $paymentAddress->quidax_user_id ?? $user->quidaxAccount->quidax_user_id);
            Web3Logger::log("Quidax Payout Response", ['data' => $response]);

            // STEP C1: Handle External Provider Failure
            // Only refund immediately on deterministic 4xx rejections; timeouts / 5xx stay processing for webhook reconciliation.
            if (!$response || (isset($response['success']) && $response['success'] === false)) {
                $errorData           = $response ?? ['message' => 'Payout transaction rejected by infrastructure nodes.'];
                $providerStatusCode  = (int) ($response['status_code'] ?? 0);
                $isDefiniteRejection = is_array($response) && $providerStatusCode >= 400 && $providerStatusCode < 500;

                if ($isDefiniteRejection) {
                    DB::transaction(function () use ($user, $currencyKey, $totalAmountToDebit, $platformMarkupFee, $transaction, $quidaxTx, $errorData) {
                        $lockedTx = TransactionLog::where('id', $transaction->id)->lockForUpdate()->first();
                        if ($lockedTx && in_array($lockedTx->status, ['pending', 'processing'], true)) {
                            $wallet = QuidaxWallet::where('user_id', $user->id)
                                ->where('currency', $currencyKey)
                                ->lockForUpdate()
                                ->first();

                            if ($wallet) {
                                $current = $this->decimal($wallet->amount) ?? '0.00000000';
                                $unswept = $this->decimal($wallet->unswept_platform_fees ?? '0') ?? '0.00000000';
                                $restoredUnswept = bccomp($unswept, $platformMarkupFee, self::SCALE) >= 0
                                    ? bcsub($unswept, $platformMarkupFee, self::SCALE)
                                    : '0.00000000';
                                $wallet->forceFill([
                                    'amount'                => bcadd($current, $totalAmountToDebit, self::SCALE),
                                    'unswept_platform_fees' => $restoredUnswept,
                                ])->save();
                            }

                            $lockedTx->update(['status' => 'failed', 'provider_response' => $errorData]);
                            $quidaxTx->update(['status' => 'failed', 'payload' => $errorData]);
                        }
                    });

                    return [
                        'success' => false,
                        'message' => $errorData['message'] ?? 'Crypto payout execution failed.',
                        'data'    => [],
                        'code'    => 400,
                    ];
                }

                Web3Logger::error('[TRANSFER-RECONCILE-AMBIGUOUS-TIMEOUT] Ambiguous provider response; keeping processing without refund.', [
                    'reference'   => $reference,
                    'status_code' => $providerStatusCode,
                ]);

                DB::transaction(function () use ($transaction, $quidaxTx, $errorData) {
                    $transaction->update(['status' => 'processing', 'provider_response' => $errorData]);
                    $quidaxTx->update(['status' => 'processing', 'payload' => $errorData, 'provider_response' => $errorData]);
                });

                return [
                    'success' => true,
                    'message' => 'Crypto withdrawal is being processed and awaiting network confirmation.',
                    'data'    => [
                        'reference'           => $reference,
                        'status'              => 'processing',
                        'total_debited'       => number_format((float) $totalAmountToDebit, 6),
                        'net_volume_sent'     => number_format((float) $cryptoVolumeToSend, 6),
                        'platform_fee_swept'  => number_format((float) $platformMarkupFee, 6),
                        'currency'            => strtoupper($currencyKey),
                        'destination_address' => $data['address'],
                    ],
                ];
            }

            // STEP C2: Finalize Ledger State Atomically
            $quidaxWithdrawalId = $response['data']['id'] ?? null;

            DB::transaction(function () use ($transaction, $quidaxTx, $response, $quidaxWithdrawalId) {
                $transaction->update([
                    'status'            => 'processing',
                    'provider_response' => $response,
                ]);

                $quidaxTx->update([
                    'status'                => 'processing',
                    'quidax_transaction_id' => $quidaxWithdrawalId,
                    'payload'               => $response,
                    'provider_response'     => $response,
                ]);
            });

            return [
                'success' => true,
                'message' => 'Crypto withdrawal processed. Full requested amount dispatched successfully.',
                'data'    => [
                    'reference'            => $reference,
                    'total_debited'        => number_format((float) $totalAmountToDebit, 6),
                    'net_volume_sent'      => number_format((float) $cryptoVolumeToSend, 6),
                    'platform_fee_swept'   => number_format((float) $platformMarkupFee, 6),
                    'currency'             => strtoupper($currencyKey),
                    'destination_address'  => $data['address'],
                    'quidax_withdrawal_id' => $quidaxWithdrawalId,
                ],
            ];

        } catch (Throwable $e) {
            Web3Logger::error('[QUIDAX-TRANSFER-EXCEPTION] Fatal transaction dropout: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'An internal transaction runtime exception occurred.',
                'data'    => [],
                'code'    => 500,
            ];
        } finally {
            $lock->release();
        }
    }

    private function verifyTransactionPin(User $user, string $pin): bool
    {
        return !empty($user->pin) && password_verify($pin, $user->pin);
    }

    private function decimal(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_float($v)) {
            $v = number_format($v, self::SCALE, '.', '');
        }
        if (!is_string($v) && !is_int($v)) {
            return null;
        }
        $v = (string) $v;

        return preg_match('/^\d+(\.\d{1,18})?$/', $v) ? bcadd($v, '0', self::SCALE) : null;
    }
}

