<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PassportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'type' => 'PassportService',
            'id' => (integer) $this->id,
            'attributes' => [
                'service_category' => $this->service_category,
                'country_name'     => $this->country_name,
                'country_code'     => $this->country_code,
                'passport_type'    => $this->passport_type,
                'page_options'     => $this->page_options ?? [],
                'target_regions'   => $this->target_regions ?? [],
                'investment_brackets' => $this->investment_brackets ?? [],
                'required_documents'  => $this->required_documents ?? [],
                'is_active'           => (bool) $this->is_active,
                'pricing_tiers'       => $this->pricingTiers->map(fn($tier) => [
                    'id'              => $tier->id,
                    'tier_name'       => $tier->tier_name,
                    'government_fee'  => (float) $tier->renewal_fee,
                    'processing_fee'  => (float) $tier->processing_fee,
                    'total_amount'    => (float) $tier->total_amount,
                    'processing_time' => $tier->processing_time,
                ]),
                'eligibility_questions' => $this->eligibilityQuestions->map(fn($q) => [
                    'id'            => $q->id,
                    'question_text' => $q->question_text,
                    'reject_if'     => (bool) $q->reject_if,
                ]),
            ],
        ];
    }
}
