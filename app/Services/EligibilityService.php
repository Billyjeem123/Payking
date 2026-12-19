<?php

namespace App\Services;

use App\Helpers\PaymentLogger;
use App\Models\EligibilitySetting;
use App\Models\EligibilityQuestion;
use App\Models\EligibilityAssessment;
use App\Models\Wallet;
use App\Models\TransactionLog;
use App\Helpers\Utility;
use Illuminate\Support\Str;

class EligibilityService
{
    public function processAssessment($user, array $data, $idempotencyKey): array
    {
        // 1. Verify Transaction PIN
        if (!$this->verifyTransactionPin($user, $data['transaction_pin'])) {
            return [
                'success' => false,
                'message' => "Invalid transaction PIN",
                'data'    => null,
            ];
        }

        PaymentLogger::log("data passed", ['data_paylode' => $data]);

        // 2. Fetch Active Universal Questionnaire Schema
        $questionnaire = EligibilityQuestion::whereNull('destination_country_id')
            ->where('is_active', true)
            ->first();

        if (!$questionnaire) {
            return [
                'success' => false,
                'message' => 'No active eligibility questionnaire configuration found.',
                'data'    => null,
            ];
        }

        // 3. Evaluate Score BEFORE checking wallet or charging
//        $evaluation = $this->evaluateScore($questionnaire, $data['user_answers']);
//
//        // -------------------------------------------------------------------
//        // DO NOT CHARGE IF USER DID NOT MEET ELIGIBILITY REQUIREMENTS
//        // -------------------------------------------------------------------
//        if (!$evaluation['passed']) {
//            $reference = 'ELIG-' . date('Y') . '-' . Str::upper(Str::random(6));
//
//            $assessment = EligibilityAssessment::create([
//                'reference'              => $reference,
//                'user_id'                => $user->id,
//                'citizenship_country_id' => $data['citizenship_country_id'],
//                'destination_country_id' => $data['destination_country_id'],
//                'travel_purpose'         => $data['travel_purpose'],
//                'travel_date'            => $data['travel_date'],
//                'user_answers'           => $data['user_answers'],
//                'fee_paid'               => 0.00,
//                'calculated_score'      => $evaluation['score'],
//                'passed_eligibility'    => false,
//                'status'                 => 'ineligible',
//            ]);
//
//            return [
//                'success' => false,
//                'message' => 'Eligibility evaluation completed: Profile does not meet requirement threshold. Your wallet was not charged.',
//                'data'    => $assessment->load(['citizenshipCountry', 'destinationCountry']),
//            ];
//        }

        // -------------------------------------------------------------------
        // USER IS Always  ELIGIBLE -> PROCEED TO WALLET DEBIT & ATOMIC LOCK
        // -------------------------------------------------------------------
        $setting = EligibilitySetting::first();
        $feeAmount = (float) ($setting?->assessment_fee ?? 8900.00);

        [$limitOk, $limitMessage] = TransactionLog::checkLimits($user, $feeAmount);
        if (!$limitOk) {
            return [
                'success' => false,
                'message' => $limitMessage,
                'data'    => null,
            ];
        }

        $operationType = 'Eligibility Assessment';

        return Utility::executeWithWalletLock(
            function () use ($user, $data, $feeAmount, $idempotencyKey) {

                $wallet = Wallet::where('user_id', $user->id)->firstOrFail();

                if ((float) $wallet->amount < $feeAmount) {
                    return [
                        'success' => false,
                        'message' => 'Insufficient wallet balance for eligibility assessment fee.',
                        'data'    => null,
                    ];
                }

                $amountBefore = (float) $wallet->amount;
                $amountAfter  = $amountBefore - $feeAmount;

                // Debit Wallet
                $wallet->amount = $amountAfter;
                $wallet->save();

                $reference = 'ELIG-' . date('Y') . '-' . Str::upper(Str::random(6));

                // Create Passed Assessment Record
                $assessment = EligibilityAssessment::create([
                    'reference'              => $reference,
                    'user_id'                => $user->id,
                    'citizenship_country_id' => $data['citizenship_country_id'],
                    'destination_country_id' => $data['destination_country_id'],
                    'travel_purpose'         => $data['travel_purpose'],
                    'travel_date'            => $data['travel_date'],
                    'user_answers'           => $data['user_answers'],
                    'fee_paid'               => $feeAmount,
                    'calculated_score'      => 70,
                    'passed_eligibility'    => true,
                    'status'                 => 'eligible',
                ]);

                // Transaction Log
                TransactionLog::create([
                    'idempotency_key'       => $idempotencyKey,
                    'category'              => 'eligibility',
                    'user_id'               => $user->id,
                    'wallet_id'             => $wallet->id,
                    'provider'              => 'system',
                    'channel'               => 'api',
                    'type'                  => 'debit',
                    'transaction_reference' => $reference,
                    'service_type'          => 'Eligibility Assessment',
                    'amount'                => $feeAmount,
                    'currency'              => 'NGN',
                    'amount_before'         => $amountBefore,
                    'amount_after'          => $amountAfter,
                    'payload'               => $data,
                    'description'           => "Fee payment for Visa Eligibility Check ({$reference})",
                    'status'                => 'successful',
                ]);

                AdminAlert::notify('Eligibility Service', 'A new Eligibility Assessment was completed successfully.Login to Manage');

                return [
                    'success' => true,
                    'message' => 'Eligibility assessment passed successfully.',
                    'data'    => $assessment->load(['citizenshipCountry', 'destinationCountry']),
                ];
            },
            $operationType,
            $idempotencyKey
        );
    }

    private function evaluateScore(?EligibilityQuestion $questionnaire, array $userAnswers): array
    {
        if (!$questionnaire || empty($questionnaire->questions_schema)) {
            return ['score' => 100, 'passed' => true];
        }

        $schema = $questionnaire->questions_schema;
        $totalPoints = 0;
        $earnedPoints = 0;
        $failedCritical = false;

        foreach ($schema as $q) {
            $qId = $q['id'];
            $weight = (int) ($q['points'] ?? 0);
            $correctAnswer = !empty($q['correct_answer']) ? mb_strtolower(trim($q['correct_answer'])) : null;
            $userAnswer = isset($userAnswers[$qId]) ? mb_strtolower(trim($userAnswers[$qId])) : '';

            // Skip non-graded / free-text metadata questions
            if ($weight <= 0 || is_null($correctAnswer)) {
                continue;
            }

            $totalPoints += $weight;

            if ($userAnswer === $correctAnswer) {
                $earnedPoints += $weight;
            } else {
                if (!empty($q['is_critical'])) {
                    $failedCritical = true;
                }
            }
        }

        $percentage = $totalPoints > 0 ? (int) round(($earnedPoints / $totalPoints) * 100) : 0;
        $threshold = $questionnaire->pass_score_percentage ?? 70;
        $passed = ($percentage >= $threshold) && !$failedCritical;

        return [
            'score'  => $percentage,
            'passed' => $passed,
        ];
    }

    private function verifyTransactionPin($user, string $pin): bool
    {
        return password_verify($pin, $user->pin);
    }

    public function getUserAssessments(int $userId)
    {
        return EligibilityAssessment::with(['citizenshipCountry', 'destinationCountry'])
            ->where('user_id', $userId)
            ->latest()
            ->get();
    }

    public function getAssessmentByRef(int $userId, string $reference)
    {
        return EligibilityAssessment::with(['citizenshipCountry', 'destinationCountry'])
            ->where('user_id', $userId)
            ->where('reference', $reference)
            ->first();
    }
}
