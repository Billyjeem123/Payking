<?php
namespace App\Services;

use App\Models\EligibilityQuestion;

class EligibilityEvaluationService
{
    /**
     * Calculate score and eligibility status
     */
    public function evaluate(EligibilityQuestion $template, array $userAnswers): array
    {
        $schema = $template->questions_schema ?? [];
        $totalPossiblePoints = 0;
        $earnedPoints = 0;
        $failedCritical = false;

        foreach ($schema as $q) {
            $qId = $q['id'];
            $weight = (int) ($q['points'] ?? 10);
            $correctAnswer = strtolower(trim($q['correct_answer'])); // "yes" or "no"
            $userAnswer = strtolower(trim($userAnswers[$qId] ?? ''));

            $totalPossiblePoints += $weight;

            if ($userAnswer === $correctAnswer) {
                $earnedPoints += $weight;
            } else {
                // If this question is flagged as critical (e.g. criminal record), fail immediately
                if (!empty($q['is_critical'])) {
                    $failedCritical = true;
                }
            }
        }

        // Calculate final percentage score
        $percentage = $totalPossiblePoints > 0
            ? (int) round(($earnedPoints / $totalPossiblePoints) * 100)
            : 0;

        $passThreshold = $template->pass_score_percentage ?? 70;
        $passed = ($percentage >= $passThreshold) && !$failedCritical;

        return [
            'score'             => $percentage,
            'passed'            => $passed,
            'status'            => $passed ? 'eligible' : 'ineligible',
            'pass_threshold'    => $passThreshold,
            'failed_critical'   => $failedCritical,
        ];
    }
}
