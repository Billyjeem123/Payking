<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VisaApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type'       => 'VisaApplication',
            'id'         => (string) $this->resource->id,
            'attributes' => [
                'application_reference' => $this->resource->application_reference,
                'status'                => $this->resource->status,
                'total_amount'          => (float) $this->resource->total_amount,
                'admin_action_note'     => $this->resource->admin_action_note,
                'visa_type'             => [
                    'country_code' => $this->resource->visaType->country_code ?? null,
                    'country_name' => $this->resource->visaType->country_name ?? null,
                    'visa_name'    => $this->resource->visaType->visa_name ?? null,
                    'validity'    => $this->resource->visaType->validity ?? null,
                    'entry_type'    => $this->resource->visaType->entry_type ?? null,
                    'stay'    => $this->resource->visaType->stay_per_entry ?? null,
                ],
                'pricing_tier'          => [
                    'tier_name'       => $this->resource->pricingTier->tier_name ?? null,
                    'processing_time' => $this->resource->pricingTier->processing_time ?? null,
                ],
                'travel_info'           => $this->resource->travel_info ?? [],
                'employment_info'       => $this->resource->employment_info ?? [],
                'accommodation_info'    => $this->resource->accommodation_info ?? [],
                'travelers'             => $this->resource->travelers->map(function ($t) {
                    return [
                        'id'                  => $t->id,
                        'first_name'          => $t->first_name,
                        'last_name'           => $t->last_name,
                        'date_of_birth'       => $t->date_of_birth,
                        'gender'              => $t->gender,
                        'passport_number'     => $t->passport_number,
                        'passport_issue_date' => $t->passport_issue_date,
                        'passport_expiry_date'=> $t->passport_expiry_date,
                        'nationality'         => $t->nationality,
                    ];
                }),
                'documents'             => $this->resource->documents->map(function ($d) {
                    return [
                        'id'                  => $d->id,
                        'traveler_id'         => $d->traveler_id,
                        'document_type'       => $d->document_type,
                        'file_url'            => ($d->file_path),
                        'verification_status' => $d->verification_status,
                        'rejection_reason'    => $d->rejection_reason,
                    ];
                }),
                'timeline'              => $this->resource->timelines->map(function ($tl) {
                    return [
                        'id'           => $tl->id,
                        'title'        => $tl->title,
                        'status_state' => $tl->status_state,
                        'description'  => $tl->description,
                        'event_date'   => $tl->event_date,
                    ];
                }),
                'created_at'            => $this->resource->created_at?->toIso8601String(),
            ],
        ];
    }
}
