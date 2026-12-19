<?php

namespace App\Jobs;

use App\Events\QuidaxAddressRequested;
use App\Helpers\Web3Logger;
use App\Models\QuidaxPaymentAddress;
use App\Models\User;
use App\Services\QuidaxService;
use App\Services\ReferralService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;


class ProvisionExternalQuidaxAccount
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 5;

    /**
     * Exponential backoff strategy (10s, 30s, 1m, 5m, 15m).
     */
    public array $backoff = [10, 30, 60, 300, 900];

    public function __construct(
        public User $user,
        public array $validatedData = []
    ) {}

    public function handle(
        QuidaxService $quidaxService,
        ReferralService $referralService
    ): void {
        // Refresh fresh DB state to avoid using stale constructor attributes
        $this->user->refresh();


        // -------------------------------------------------------------
        // 1. Quidax Sub-Account Creation (Idempotent)
        // -------------------------------------------------------------
        if (!$this->user->quidax_sub_account_id) {
            $quidaxResult = $quidaxService->createQuidaxSubAccount($this->user);

            if (!($quidaxResult['success'] ?? false)) {
                $errorMsg = $quidaxResult['message'] ?? 'Unknown Quidax API error';
                Web3Logger::error("Quidax sub-account creation failed for User {$this->user->id}: {$errorMsg}");

                throw new \RuntimeException("Quidax sub-account creation failed for User {$this->user->id}: {$errorMsg}");
            }

            $quidaxService->saveQuidaxData($quidaxResult, $this->user);
            $this->user->refresh();
        }

        // -------------------------------------------------------------
        // 3. Initialize Quidax Wallets & Downstream Tasks
        // -------------------------------------------------------------
        $this->initializeQuidaxWallets($this->user);

        if (!empty($this->validatedData['referral_code'])) {
            $this->processReferralIfExists($referralService, $this->validatedData, $this->user);
        }
    }

    public function initializeQuidaxWallets(User $user): void
    {
        $user->loadMissing('quidaxAccount');

        if (!$user->quidaxAccount) {
            Web3Logger::error("Cannot initialize Quidax wallets: quidaxAccount relationship missing for User {$user->id}");
            return;
        }

        $defaultWallets = config('default_crypto_wallet', []);

        foreach ($defaultWallets as $wallet) {
            $serviceId = $wallet['serviceID'] ?? null;
            if (!$serviceId) {
                continue;
            }

            $network = !empty($wallet['network']) ? strtolower((string) $wallet['network']) : null;

            $paymentAddress = QuidaxPaymentAddress::firstOrCreate(
                [
                    'user_id'  => $user->id,
                    'currency' => $serviceId,
                    'network'  => $network,
                ],
                [
                    'quidax_user_id' => $user->quidaxAccount->quidax_user_id,
                    'name'           => $wallet['name'] ?? $serviceId,
                    'img'            => $wallet['img'] ?? '',
                    'status'         => 'generating',
                    'address'        => 'PENDING_' . Str::uuid(),
                ]
            );

            if ($paymentAddress->wasRecentlyCreated) {
                event(new QuidaxAddressRequested(
                    $user,
                    $serviceId
                ));
            }
        }
    }

    private function processReferralIfExists(ReferralService $referralService, array $validatedData, User $user): void
    {
        $referralCode = $validatedData['referral_code'] ?? null;
        if (empty($referralCode)) {
            return;
        }

        $deviceInfo = [
            'device_type'  => $validatedData['device_type'] ?? null,
            'device_token' => $validatedData['device_token'] ?? null,
        ];

        try {
            $referralService->processReferral(
                $referralCode,
                $user,
                $deviceInfo
            );
        } catch (\Throwable $e) {
            // Log referral errors without crashing the main job execution
            Web3Logger::error("Referral processing failed for User {$user->id}: {$e->getMessage()}", [
                'referral_code' => $referralCode,
                'exception'     => $e
            ]);
        }
    }
}
