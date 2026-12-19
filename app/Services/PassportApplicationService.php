<?php
namespace App\Services;

use App\Models\PassportService;
use App\Models\PassportPricingTier;
use App\Models\PassportApplication;
use App\Models\PassportTransaction;
use App\Models\TransactionLog;
use App\Models\Wallet;
use App\Helpers\Utility;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Exception;

class PassportApplicationService
{
    /**
     * Submit passport application, verify PIN/Limits, atomic wallet deduction & logging
     * @throws \Throwable
     */
    public function applyForPassport($user, array $data, $idempotencyKey): array
    {
        // 1. Verify Transaction PIN
        if (!$this->verifyTransactionPin($user, $data['transaction_pin'])) {
            return [
                'success' => false,
                'message' => "Invalid transaction PIN",
                'data'    => []
            ];
        }

        // Fetch Service & Tier
        $service = PassportService::findOrFail($data['passport_service_id']);
        $tier = PassportPricingTier::findOrFail($data['pricing_tier_id']);

        $totalAmount   = (float) $tier->total_amount;
        $govtFee       = (float) $tier->renewal_fee;
        $processingFee = (float) $tier->processing_fee;

        // 2. Check Transaction Limits
        [$limitOk, $limitMessage] = TransactionLog::checkLimits($user, $totalAmount);
        if (!$limitOk) {
            return [
                'success' => false,
                'message' => $limitMessage,
                'data'    => []
            ];
        }

        $operationType  = 'Passport Application';

        // 3. Execute Atomic Wallet Lock matching Utility::executeWithWalletLock signature
        return Utility::executeWithWalletLock(
            function () use ($user, $service, $tier, $data, $totalAmount, $govtFee, $processingFee, $idempotencyKey) {

                // Re-fetch wallet balance inside lock
                $wallet = Wallet::where('user_id', $user->id)->firstOrFail();

                if ((float) $wallet->amount < $totalAmount) {
                    return [
                        'success' => false,
                        'message' => 'Insufficient wallet balance for this passport application.',
                        'data'    => []
                    ];
                }

                $amountBefore = (float) $wallet->amount;
                $amountAfter  = $amountBefore - $totalAmount;

                // Debit Wallet
                $wallet->amount = $amountAfter;
                $wallet->save();

                // Reference Generation
                $refPrefix = match($service->service_category) {
                    'Renew Passport' => 'REN-',
                    'Second Citizenship / Passport' => 'CBI-',
                    default => 'PAS-',
                };
                $reference = $refPrefix . date('Y') . '-' . Str::upper(Str::random(6));

                // Create Master Application Record
                $application = PassportApplication::create([
                    'reference'               => $reference,
                    'passport_service_id'     => $service->id,
                    'user_id'         => $user->id,
                    'first_name'              => $data['first_name'],
                    'middle_name'             => $data['middle_name'] ?? null,
                    'last_name'               => $data['last_name'],
                    'user_email'              => $data['user_email'],
                    'user_phone'              => $data['user_phone'],
                    'date_of_birth'           => $data['date_of_birth'],
                    'gender'                  => $data['gender'],
                    'place_of_birth'          => $data['place_of_birth'] ?? null,
                    'nationality'             => $data['nationality'],
                    'state_of_origin'         => $data['state_of_origin'] ?? null,
                    'lga'                     => $data['lga'] ?? null,
                    'residential_address'     => $data['residential_address'],
                    'current_passport_number' => $data['current_passport_number'] ?? null,
                    'status_of_current_passport' => $data['status_of_current_passport'] ?? null,
                    'passport_issuing_date'   => $data['passport_issuing_date'] ?? null,
                    'passport_expiring_date'  => $data['passport_expiring_date'] ?? null,
                    'nin_number'              => $data['nin_number'] ?? null,
                    'service_category'       => $service->service_category,
                    'passport_type'          => $service->passport_type . ' (' . $tier->tier_name . ')',
                    'processing_type'         => $tier->tier_name,
                    'government_fee'          => $govtFee,
                    'processing_fee'          => $processingFee,
                    'amount_paid'             => $totalAmount,
                    'status'                  => 'pending',
                    'submitted_documents'     => $data['submitted_documents'] ?? [],
                    'cbi_details'             => $data['cbi_details'] ?? null,
                ]);

                // Seed Step-by-Step Stage Progression Tracker
                $this->initializeTrackingStages($application, $service);

                // Main System Transaction Log
                $txLog = TransactionLog::create([
                    'idempotency_key'       => $idempotencyKey,
                    'category'              => 'Passport',
                    'user_id'               => $user->id,
                    'wallet_id'             => $wallet->id,
                    'provider'              => 'Internal Passport System',
                    'channel'               => 'api',
                    'type'                  => 'debit',
                    'transaction_reference' => $reference,
                    'service_type'          => $service->service_category,
                    'amount'                => $totalAmount,
                    'currency'              => 'NGN',
                    'amount_before'         => $amountBefore,
                    'amount_after'          => $amountAfter,
                    'payload'               => $data,
                    'description'           => "Payment for {$service->service_category} ({$tier->tier_name})",
                    'status'                => 'successful',
                ]);

                // Record Passport Sales Ledger for Profitability Analytics
                PassportTransaction::create([
                    'user_id'                 => $user->id,
                    'passport_application_id' => $application->id,
                    'transaction_log_id'      => $txLog->id,
                    'reference'               => $reference,
                    'service_category'       => $service->service_category,
                    'passport_type'          => $service->passport_type,
                    'government_fee'          => $govtFee,
                    'processing_fee'          => $processingFee,
                    'total_amount'            => $totalAmount,
                    'currency'                => 'NGN',
                    'status'                  => 'successful',
                ]);


                AdminAlert::notify('Passport Application Service', 'A new Passport Application was completed successfully. Log in to the dashboard to view.');

                return [
                    'success' => true,
                    'message' => 'Passport application submitted successfully.',
                    'data'    => $application->load(['stages', 'service']),
                ];
            },
            $operationType,
            $idempotencyKey
        );
    }

    /**
     * Verify user's transaction PIN
     */
    private function verifyTransactionPin($user, string $pin): bool
    {
        return password_verify($pin, $user->pin);
    }

    /**
     * Default Stage Pipeline Initializer
     */
    private function initializeTrackingStages(PassportApplication $application, PassportService $service): void
    {
        $stages = [
            1 => [
                'title' => 'Application Submitted & Fee Paid',
                'desc'  => 'Your passport application and payment have been confirmed.',
                'status'=> 'completed',
            ],
            2 => [
                'title' => 'Document Verification & Vetting',
                'desc'  => 'Identity details and uploaded documents are undergoing verification.',
                'status'=> 'in_progress',
            ],
            3 => [
                'title' => 'Embassy / Immigration Processing',
                'desc'  => 'Application file submitted to official passport authorities.',
                'status'=> 'pending',
            ],
            4 => [
                'title' => 'Booklet Printing & Security Check',
                'desc'  => 'Passport booklet printed and undergoing quality checks.',
                'status'=> 'pending',
            ],
            5 => [
                'title' => 'Ready for Pickup / Dispatch',
                'desc'  => 'Passport is ready for pickup or dispatch.',
                'status'=> 'pending',
            ],
        ];

        foreach ($stages as $order => $stg) {
            $application->stages()->create([
                'stage_title'       => $stg['title'],
                'stage_description' => $stg['desc'],
                'status'            => $stg['status'],
                'completed_at'      => $stg['status'] === 'completed' ? now() : null,
                'sort_order'        => $order,
            ]);
        }
    }
}
