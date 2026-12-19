<?php

namespace App\Services;

use App\Helpers\Web3Logger;
use App\Models\CryptoProvider;
use App\Models\QuidaxPaymentAddress;
use App\Models\QuidaxWallet;
use App\Models\TransactionLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class QuidaxFeeSweepService
{
    private const SCALE = 8;

    public function __construct(private QuidaxService $quidaxService)
    {
    }

    /**
     * Resolve the configured minimum sweep threshold for a given crypto currency.
     */
    public function thresholdFor(string $currency): string
    {
        $key = strtolower(trim($currency));
        $thresholds = (array) config('crypto.fee_sweep_thresholds', []);
        $raw = $thresholds[$key] ?? $thresholds['default'] ?? '10';

        return $this->decimal($raw) ?? '10.00000000';
    }

    /**
     * Sweep all user sub-account wallets whose accumulated unswept_platform_fees
     * have reached or exceeded their per-currency threshold.
     *
     * @return array{eligible: int, swept: int, failed: int, skipped: int, details: array<int, array<string, mixed>>}
     */
    public function sweepAllEligible(bool $dryRun = false): array
    {
        $wallets = QuidaxWallet::query()
            ->where('unswept_platform_fees', '>', 0)
            ->with('user.quidaxAccount')
            ->get();

        $summary = [
            'eligible' => 0,
            'swept'    => 0,
            'failed'   => 0,
            'skipped'  => 0,
            'details'  => [],
        ];

        foreach ($wallets as $wallet) {
            $currency  = strtolower((string) $wallet->currency);
            $unswept   = $this->decimal($wallet->unswept_platform_fees) ?? '0.00000000';
            $threshold = $this->thresholdFor($currency);

            if (bccomp($unswept, $threshold, self::SCALE) < 0) {
                $summary['skipped']++;
                continue;
            }

            $summary['eligible']++;

            if ($dryRun) {
                $summary['details'][] = [
                    'wallet_id' => $wallet->id,
                    'user_id'   => $wallet->user_id,
                    'currency'  => strtoupper($currency),
                    'amount'    => $unswept,
                    'threshold' => $threshold,
                    'status'    => 'dry_run',
                ];
                continue;
            }

            $result = $this->sweepWallet($wallet, false, 'scheduler');

            if ($result['success'] ?? false) {
                $summary['swept']++;
            } else {
                $summary['failed']++;
            }

            $summary['details'][] = array_merge([
                'wallet_id' => $wallet->id,
                'user_id'   => $wallet->user_id,
                'currency'  => strtoupper($currency),
            ], $result);
        }

        return $summary;
    }

    /**
     * Sweep accumulated platform withdrawal fees from a user's Quidax sub-account
     * to the ReonCash master wallet. Never modifies the user's spendable `amount`.
     */
    public function sweepWallet(QuidaxWallet $wallet, bool $force = false, ?string $initiatedBy = null): array
    {
        $currency  = strtolower((string) $wallet->currency);
        $threshold = $this->thresholdFor($currency);
        $user      = $wallet->user ?? $wallet->load('user.quidaxAccount')->user;

        $quidaxUserId = $user?->quidaxAccount?->quidax_user_id;
        if (!$quidaxUserId) {
            return ['success' => false, 'message' => 'User does not have a mapped Quidax sub-account.'];
        }

        $masterUserId = trim((string) config('services.quidax.master_user_id', ''));
        $useInternalMasterId = $masterUserId !== '' && strtolower($masterUserId) !== 'me';

        $provider = CryptoProvider::where('service_id', $currency)->first();
        $destinationFundUid = $useInternalMasterId
            ? $masterUserId
            : ($provider?->wallet_address ?? '');

        if ($destinationFundUid === '') {
            return ['success' => false, 'message' => 'Neither QUIDAX_MASTER_USER_ID nor a platform master receiving wallet address is configured for ' . strtoupper($currency) . '.'];
        }

        $network = $this->resolveNetwork($wallet->user_id, $currency);

        $lock = Cache::lock("quidax_fee_sweep:{$wallet->id}", 30);
        if (!$lock->get()) {
            return ['success' => false, 'message' => 'A fee sweep is already in progress for this wallet.'];
        }

        try {
            $reference = 'ReonCash|FEESWEEP|' . strtoupper(Str::random(10));

            // STEP A: Atomically reserve unswept_platform_fees inside DB transaction (user spendable `amount` untouched)
            $reserved = DB::transaction(function () use ($wallet, $currency, $threshold, $force, $reference, $destinationFundUid, $useInternalMasterId, $network, $initiatedBy) {
                $lockedWallet = QuidaxWallet::where('id', $wallet->id)->lockForUpdate()->first();
                if (!$lockedWallet) {
                    return ['success' => false, 'message' => 'Wallet not found.'];
                }

                $hasOpenSweep = TransactionLog::where('user_id', $lockedWallet->user_id)
                    ->where('category', 'platform_fee_sweep')
                    ->where('currency', strtoupper($currency))
                    ->whereIn('status', ['pending', 'processing'])
                    ->exists();

                if ($hasOpenSweep) {
                    return ['success' => false, 'message' => 'An earlier fee sweep for ' . strtoupper($currency) . ' is still processing.'];
                }

                $unswept = $this->decimal($lockedWallet->unswept_platform_fees) ?? '0.00000000';
                if (bccomp($unswept, '0', self::SCALE) <= 0) {
                    return ['success' => false, 'message' => 'No unswept platform fees available for ' . strtoupper($currency) . '.'];
                }

                if (!$force && bccomp($unswept, $threshold, self::SCALE) < 0) {
                    return [
                        'success' => false,
                        'message' => "Unswept fees ({$unswept} " . strtoupper($currency) . ") are below the sweep threshold ({$threshold} " . strtoupper($currency) . ').',
                    ];
                }

                $lockedWallet->forceFill([
                    'unswept_platform_fees' => '0.00000000',
                    'last_fee_swept_at'     => now(),
                ])->save();

                $txLog = TransactionLog::create([
                    'user_id'               => $lockedWallet->user_id,
                    'wallet_id'             => null,
                    'type'                  => 'debit',
                    'category'              => 'platform_fee_sweep',
                    'charges'               => '0.00000000',
                    'amount'                => $unswept,
                    'amount_before'         => $unswept,
                    'amount_after'          => '0.00000000',
                    'transaction_reference' => $reference,
                    'service_type'          => 'crypto_wallet',
                    'status'                => 'pending',
                    'provider'              => 'quidax',
                    'channel'               => 'internal_sweep',
                    'currency'              => strtoupper($currency),
                    'network'               => strtoupper($network),
                    'description'           => 'Platform Fee Sweep (' . strtoupper($currency) . ') to Master Wallet',
                    'payload'               => [
                        'initiated_by'          => $initiatedBy ?? 'system',
                        'force'                 => $force,
                        'threshold'             => $threshold,
                        'destination_fund_uid'  => $destinationFundUid,
                        'internal_master_sweep' => $useInternalMasterId,
                    ],
                ]);

                return [
                    'success'  => true,
                    'amount'   => $unswept,
                    'tx_log'   => $txLog,
                    'walletId' => $lockedWallet->id,
                ];
            }, 3);

            if (!($reserved['success'] ?? false)) {
                return $reserved;
            }

            /** @var TransactionLog $txLog */
            $txLog       = $reserved['tx_log'];
            $sweepAmount = $reserved['amount'];

            // STEP B: Execute Quidax internal transfer OUTSIDE DB transaction
            $response = $this->quidaxService->executeTransfer([
                'currency'         => $currency,
                'amount'           => $sweepAmount,
                'fund_uid'         => $destinationFundUid,
                'transaction_note' => 'ReonCash Platform Fee Bulk Sweep',
                'reference'        => $reference,
                'network'          => $network,
            ], $quidaxUserId);

            // STEP C: Reconcile provider response
            if (!$response || (isset($response['success']) && $response['success'] === false)) {
                $statusCode = (int) ($response['status_code'] ?? 0);
                $isDefiniteRejection = is_array($response) && $statusCode >= 400 && $statusCode < 500;

                if ($isDefiniteRejection) {
                    DB::transaction(function () use ($wallet, $sweepAmount, $txLog, $response) {
                        $lockedLog = TransactionLog::where('id', $txLog->id)->lockForUpdate()->first();
                        if ($lockedLog && in_array($lockedLog->status, ['pending', 'processing'], true)) {
                            $lockedWallet = QuidaxWallet::where('id', $wallet->id)->lockForUpdate()->first();
                            if ($lockedWallet) {
                                $current = $this->decimal($lockedWallet->unswept_platform_fees) ?? '0.00000000';
                                $lockedWallet->forceFill([
                                    'unswept_platform_fees' => bcadd($current, $sweepAmount, self::SCALE),
                                ])->save();
                            }

                            $lockedLog->update([
                                'status'            => 'failed',
                                'provider_response' => $response,
                            ]);
                        }
                    });

                    Web3Logger::error('Quidax platform fee sweep rejected (4xx) — restored unswept_platform_fees.', [
                        'reference' => $reference,
                        'wallet_id' => $wallet->id,
                        'currency'  => $currency,
                        'amount'    => $sweepAmount,
                        'response'  => $response,
                    ]);

                    return [
                        'success' => false,
                        'message' => 'Quidax rejected fee sweep: ' . ($response['message'] ?? 'Provider error'),
                    ];
                }

                // Ambiguous 5xx / timeout: keep processing so withdraw.successful / withdraw.rejected resolves safely
                $txLog->update([
                    'status'            => 'processing',
                    'provider_response' => $response ?? ['message' => 'Timeout / ambiguous response'],
                ]);

                return [
                    'success'   => true,
                    'status'    => 'processing',
                    'reference' => $reference,
                    'amount'    => $sweepAmount,
                    'message'   => "Fee sweep of {$sweepAmount} " . strtoupper($currency) . ' submitted and awaiting webhook confirmation.',
                ];
            }

            $txLog->update([
                'status'            => 'processing',
                'provider_response' => $response,
            ]);

            Web3Logger::log('Quidax platform fee sweep dispatched to master wallet.', [
                'reference'    => $reference,
                'user_id'      => $wallet->user_id,
                'currency'     => $currency,
                'amount'       => $sweepAmount,
                'initiated_by' => $initiatedBy ?? 'system',
            ]);

            return [
                'success'   => true,
                'status'    => 'processing',
                'reference' => $reference,
                'amount'    => $sweepAmount,
                'message'   => "Swept {$sweepAmount} " . strtoupper($currency) . " in accumulated platform fees to master wallet (Ref: {$reference}).",
            ];
        } catch (Throwable $e) {
            Web3Logger::error('Quidax platform fee sweep exception: ' . $e->getMessage(), [
                'wallet_id' => $wallet->id,
                'currency'  => $currency,
            ]);

            return ['success' => false, 'message' => 'Unexpected error while sweeping fees: ' . $e->getMessage()];
        } finally {
            $lock->release();
        }
    }

    private function resolveNetwork(int $userId, string $currency): string
    {
        $addr = QuidaxPaymentAddress::where('user_id', $userId)
            ->where('currency', $currency)
            ->first();

        if ($addr && !empty($addr->network)) {
            return strtolower((string) $addr->network);
        }

        foreach ((array) config('crypto.wallets', []) as $w) {
            if (strtolower((string) ($w['serviceID'] ?? '')) === $currency) {
                $net = $w['network'] ?? 'default';
                if (is_array($net)) {
                    return strtolower((string) ($net[0] ?? 'default'));
                }

                return strtolower((string) $net);
            }
        }

        return 'default';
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
        $v = trim((string) $v);

        return preg_match('/^\d+(\.\d{1,18})?$/', $v) ? bcadd($v, '0', self::SCALE) : null;
    }
}
