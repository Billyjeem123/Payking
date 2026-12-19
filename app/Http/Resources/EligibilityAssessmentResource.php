<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EligibilityAssessmentResource extends JsonResource
{
    public function toArray(Request $request): array
    { return [
        'type' => 'Crypto Transactions',
        'id' => $this->id,
        'attributes' => [
            'reference'           => $this->reference,
            'citizenship'         => [
                'id'        => $this->citizenshipCountry?->id,
                'name'      => $this->citizenshipCountry?->name,
                'flag_icon' => $this->citizenshipCountry?->flag_icon_url,
            ],
            'destination'         => [
                'id'        => $this->destinationCountry?->id,
                'name'      => $this->destinationCountry?->name,
                'flag_icon' => $this->destinationCountry?->flag_icon_url,
            ],
            'travel_purpose'      => $this->travel_purpose,
            'travel_date'         => $this->travel_date?->toDateString(),
            'fee_paid'            => (float) $this->fee_paid,
            'calculated_score'    => $this->calculated_score,
            'passed_eligibility'  => (bool) $this->passed_eligibility,
            'status'              => $this->status,
            'title'               => $this->passed_eligibility
                ? "Great News! You're Highly Eligible"
                : "Action Required / Ineligible",
            'subtitle'            => $this->passed_eligibility
                ? "Based on our Assessment, you have a {$this->calculated_score}% chance of approval for a {$this->destinationCountry?->name} {$this->travel_purpose} Visa."
                : "Your assessment score ({$this->calculated_score}%) did not meet the required threshold for automatic application.",
            'can_continue_to_apply' => (bool) $this->passed_eligibility,
            'created_at'          => $this->created_at?->toIso8601String(),

        ]
        ];
    }
}
