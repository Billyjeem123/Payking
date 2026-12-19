<?php


namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VisaTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type' => 'VisaType',
            'id' => (string)$this->resource->id,
            'attributes' => [
                'country_code' => $this->resource->country_code,
                'country_name' => $this->resource->country_name,
                'visa_name' => $this->resource->visa_name,
                'validity' => $this->resource->validity,
                'stay_per_entry' => $this->resource->stay_per_entry,
                'entry_type' => $this->resource->entry_type,
                'required_documents' => $this->resource->required_documents ?? [],
                'processing_summary' => $this->resource->processing_summary,
                'is_active' => (bool)$this->resource->is_active,
                'pricing_tiers' => $this->resource->pricingTiers->map(function ($tier) {
                    return [
                        'id' => $tier->id,
                        'tier_name' => $tier->tier_name,
                        'amount' => (float)$tier->amount,
                        'processing_time' => $tier->processing_time,
                    ];
                }),
            ],
        ];
    }
}
