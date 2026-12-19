<?php
namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PassportApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Identify active current stage step
        $currentStage = $this->stages->firstWhere('status', 'in_progress')
            ?? $this->stages->where('status', 'completed')->last()
            ?? $this->stages->first();

        return [
            'type' => 'PassportApplication',
            'id' => (string) $this->id,
            'attributes' => [
                'reference'               => $this->reference,
                'service_category'       => $this->service_category,
                'passport_type'          => $this->passport_type,
                'processing_type'         => $this->processing_type,

                // Applicant Information
                'first_name'              => $this->first_name,
                'middle_name'             => $this->middle_name,
                'last_name'               => $this->last_name,
                'user_email'              => $this->user_email,
                'user_phone'              => $this->user_phone,
                'date_of_birth'           => $this->date_of_birth?->format('Y-m-d'),
                'gender'                  => $this->gender,
                'place_of_birth'          => $this->place_of_birth,
                'nationality'             => $this->nationality,
                'state_of_origin'         => $this->state_of_origin,
                'lga'                     => $this->lga,
                'residential_address'     => $this->residential_address,

                // Renewal Passport Verification Details
                'current_passport_number' => $this->current_passport_number,
                'passport_issuing_date'   => $this->passport_issuing_date?->format('Y-m-d'),
                'passport_expiring_date'  => $this->passport_expiring_date?->format('Y-m-d'),
                'nin_number'              => $this->nin_number,

                // Fee Breakdown
                'government_fee'          => (float) $this->government_fee,
                'processing_fee'          => (float) $this->processing_fee,
                'amount_paid'             => (float) $this->amount_paid,

                // Overall Application Status & Current Progress Stage
                'overall_status'          => $this->status, // 'pending', 'ongoing', 'action_required', 'approved'
                'admin_remarks'           => $this->admin_remarks,
                'current_stage'           => $currentStage ? [
                    'stage_id'            => $currentStage->id,
                    'stage_title'         => $currentStage->stage_title,
                    'stage_description'   => $currentStage->stage_description,
                    'status'              => $currentStage->status,
                    'sort_order'          => $currentStage->sort_order,
                ] : null,

                // Stage Progression Timeline
                'tracking_timeline'       => $this->stages->map(fn($stage) => [
                    'id'                  => $stage->id,
                    'stage_title'         => $stage->stage_title,
                    'stage_description'   => $stage->stage_description,
                    'status'              => $stage->status,
                    'completed_at'        => $stage->completed_at ? $stage->completed_at->format('Y-m-d H:i:s') : null,
                    'sort_order'          => $stage->sort_order,
                ]),

                // Attachments & Screening Responses
                'submitted_documents'     => $this->submitted_documents ?? [],
                'cbi_details'             => $this->cbi_details,
                'created_at'              => $this->created_at->format('Y-m-d H:i:s'),
            ],
        ];
    }
}
