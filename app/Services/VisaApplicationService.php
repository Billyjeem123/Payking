<?php

namespace App\Services;

use App\Helpers\PaymentLogger;
use App\Helpers\Utility;
use App\Models\TransactionLog;
use App\Models\User;
use App\Models\VisaApplication;
use App\Models\VisaApplicationDocument;
use App\Models\VisaPricingTier;
use App\Models\VisaType;
use App\Models\Wallet;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class VisaApplicationService
{
    /**
     * Executes Bulletproof Wallet Locking, Balance Deductions & Visa Application Provisioning.
     */
    public function processApplication(array $data): array
    {
        $user = Auth::user();
        $idempotencyKey = request()->attributes->get('idempotency_key');

        return Utility::executeWithWalletLock(function () use ($user, $data, $idempotencyKey) {

            $reference = 'RV-' . strtoupper(Str::random(6));

            # 1. Verify PIN
            if (!$this->verifyTransactionPin($user, $data['transaction_pin'])) {
                return [
                    'success' => false,
                    'message' => "Invalid transaction PIN",
                    'data'    => []
                ];
            }

            # 2. Fetch Pricing & Compute Multi-Traveler Cost
            $pricingTier = VisaPricingTier::where('id', $data['pricing_tier_id'])
                ->where('visa_type_id', $data['visa_type_id'])
                ->where('is_active', true)
                ->first();

            if (!$pricingTier) {
                return [
                    'success' => false,
                    'message' => "Invalid or inactive visa pricing tier selected.",
                    'data'    => []
                ];
            }

            $travelerCount = count($data['travelers']);
            $unitAmount = (float) $pricingTier->amount;
            $totalAmount = (float) bcmul((string) $unitAmount, (string) $travelerCount, 2);

            # 3. Check Limits
            [$limitOk, $limitMessage] = TransactionLog::checkLimits($user, $totalAmount);
            if (!$limitOk) {
                return [
                    'success' => false,
                    'message' => $limitMessage,
                    'data'    => []
                ];
            }

            $isWalletDebited = false;

            # 4. Atomic Database Transaction Loop
            try {
                return DB::transaction(function () use (
                    $user,
                    $data,
                    $reference,
                    $pricingTier,
                    $totalAmount,
                    $idempotencyKey,
                    &$isWalletDebited
                ) {
                    # Lock wallet row and verify funds availability
                    $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();

                    if (!$wallet || (float)$wallet->amount < $totalAmount) {
                        return [
                            'success' => false,
                            'message' => "Insufficient wallet balance to process visa application.",
                            'data'    => []
                        ];
                    }

                    $startingBalance = (float) $wallet->amount;
                    $balanceAfter = $startingBalance - $totalAmount;

                    # Execute immediate atomic debit
                    Wallet::where('id', $wallet->id)
                        ->where('amount', '>=', $totalAmount)
                        ->update([
                            'amount' => DB::raw('amount - ' . $totalAmount)
                        ]);

                    $isWalletDebited = true;

                    # Create Transaction Log
                    $transaction = TransactionLog::create([
                        'user_id'               => $user->id,
                        'wallet_id'             => $wallet->id,
                        'type'                  => 'debit',
                        'category'              => 'visa_application',
                        'amount'                => $totalAmount,
                        'transaction_reference' => $reference,
                        'service_type'          => 'visa_service',
                        'amount_before'         => $startingBalance,
                        'amount_after'          => $balanceAfter,
                        'status'                => 'successful',
                        'provider'              => 'reon_visa',
                        'channel'               => 'wallet',
                        'currency'              => 'NGN',
                        'description'           => "Visa Application Fee ({$pricingTier->visaType->visa_name})",
                        'paid_at'               => now(),
                        'payload'               => [
                            'visa_type_id'    => $data['visa_type_id'],
                            'pricing_tier_id' => $data['pricing_tier_id'],
                            'traveler_count'  => count($data['travelers']),
                        ],
                    ]);

                    # Create Visa Application Record
                    Log::info("Visa Application Submitted", [
                        'travel_info' => $data['travel_info'],
                        'employment_info' => $data['employment_info'],
                        'accommodation_info' => $data['accommodation_info'],
                    ]);
                    $application = VisaApplication::create([
                        'passport_country_destination' => $data['passport_country_destination'],
                        'destination_country'  => $data['destination_country'],
                        'application_reference' => $reference,
                        'user_id'               => $user->id,
                        'visa_type_id'          => $data['visa_type_id'],
                        'pricing_tier_id'       => $data['pricing_tier_id'],
                        'total_amount'          => $totalAmount,
                        'status'                => 'submitted',
                        'travel_info'           => $data['travel_info'] ?? [],
                        'employment_info'       => $data['employment_info'] ?? null,
                        'accommodation_info'    => $data['accommodation_info'] ?? null,
                    ]);

                    # Create Travelers and Map Created IDs
                    $createdTravelers = [];
                    foreach ($data['travelers'] as $idx => $tData) {
                        $traveler = $application->travelers()->create([
                            'first_name'           => $tData['first_name'],
                            'last_name'            => $tData['last_name'],
                            'date_of_birth'        => $tData['date_of_birth'],
                            'gender'               => $tData['gender'],
                            'passport_number'      => $tData['passport_number'],
                            'passport_issue_date'  => $tData['passport_issue_date'],
                            'passport_expiry_date' => $tData['passport_expiry_date'],
                            'nationality'          => $tData['nationality'],
                        ]);
                        $createdTravelers[$idx] = $traveler->id;
                    }

                    # Store Uploaded Files safely into Disk Storage
                    if (!empty($data['documents']) && is_array($data['documents'])) {
                        foreach ($data['documents'] as $docData) {
                            $tIdx = $docData['traveler_index'] ?? 0;
                            $travelerId = $createdTravelers[$tIdx] ?? null;

                            if (!empty($docData['file_url'])) {
                                $application->documents()->create([
                                    'traveler_id'         => $travelerId,
                                    'document_type'       => $docData['document_type'],
                                    'file_path'           => $docData['file_url'], // URL link saved directly
                                    'verification_status' => 'pending',
                                ]);
                            }
                        }
                    }

                    # Initial Timeline Entry
                    $application->timelines()->create([
                        'title'        => 'Submitted & Paid',
                        'status_state' => 'success',
                        'description'  => "Application payment of ₦" . number_format($totalAmount, 2) . " confirmed.",
                        'event_date'   => now(),
                    ]);

                    PaymentLogger::log("[VISA-APPLICATION-{$reference}] Application submitted successfully", [
                        'correlation_id' => $idempotencyKey,
                        'user_id'        => $user->id,
                        'total_amount'   => $totalAmount
                    ]);

                    AdminAlert::notify('Visa Application Service', 'A new Visa Application was completed successfully.Login to the dashboard to View ');

                    return [
                        'success' => true,
                        'message' => 'Visa application submitted successfully.',
                        'data'    => $application->load(['visaType', 'pricingTier', 'travelers', 'documents', 'timelines']),
                    ];
                });

            } catch (Throwable $e) {
                PaymentLogger::error('[VISA-APPLICATION] Runtime exception occurred', [
                    'correlation_id' => $idempotencyKey,
                    'user_id'        => $user->id,
                    'exception'      => $e->getMessage(),
                ]);

                if ($isWalletDebited) {
                    Wallet::where('user_id', $user->id)->update([
                        'amount' => DB::raw('amount + ' . $totalAmount)
                    ]);
                }

                return [
                    'success' => false,
                    'message' => $e->getMessage(),
                    'data'    => []
                ];
            }

        }, 'VISA_PAYMENT', $idempotencyKey);
    }

    /**
     * Handle document re-upload for rejected items.
     */
    public function reuploadDocument(User $user, array $data): array
    {
        $document = VisaApplicationDocument::whereHas('visaApplication', function ($q) use ($user) {
            $q->where('user_id', $user->id);
        })->where('id', $data['document_id'])->first();

        if (!$document) {
            return ['success' => false, 'message' => 'Document record not found.'];
        }

        if ($file = $data['file'] ?? null) {
            $reference = $document->visaApplication->application_reference;
            $path = $file->store("uploads/visas/{$reference}", 'public');

            $document->update([
                'file_path'           => 'storage/' . $path,
                'verification_status' => 'pending',
                'rejection_reason'    => null,
            ]);

            // Update application status to review if it was action_required
            $application = $document->visaApplication;
            if ($application->status === 'action_required') {
                $application->update(['status' => 'in_review']);
                $application->timelines()->create([
                    'title'        => 'Document Re-uploaded',
                    'status_state' => 'info',
                    'description'  => 'Updated ' . str_replace('_', ' ', $document->document_type) . ' submitted for review.',
                    'event_date'   => now(),
                ]);
            }

            return ['success' => true, 'message' => 'Document re-uploaded successfully.', 'data' => $document];
        }

        return ['success' => false, 'message' => 'Invalid file upload.'];
    }

    private function verifyTransactionPin(User $user, string $pin): bool
    {
        return isset($user->pin) && \Illuminate\Support\Facades\Hash::check($pin, $user->pin);
    }
}
