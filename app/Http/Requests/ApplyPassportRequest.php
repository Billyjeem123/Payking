<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ApplyPassportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'passport_service_id'     => 'required|exists:passport_services,id',
            'pricing_tier_id'         => 'required|exists:passport_pricing_tiers,id',
            'transaction_pin'         => 'required|string',
            'idempotency_key'         => 'nullable|string|max:191',
            'status_of_current_passport' => 'nullable|string|max:191',

            // Personal Profile
            'first_name'              => 'required|string|max:100',
            'middle_name'             => 'nullable|string|max:100',
            'last_name'               => 'required|string|max:100',
            'user_email'              => 'required|email|max:150',
            'user_phone'              => 'required|string|max:30',
            'date_of_birth'           => 'required|date',
            'gender'                  => 'required|in:Male,Female',
            'place_of_birth'          => 'nullable|string|max:150',
            'nationality'             => 'required|string|max:100',
            'state_of_origin'         => 'nullable|string|max:100',
            'lga'                     => 'nullable|string|max:100',
            'residential_address'     => 'required|string',

            // Current Passport Data (Renewal / Second Passport)
            'current_passport_number' => 'nullable|string|max:50',
            'current_passport_type' => 'nullable|string|max:50',
            'passport_issuing_date'   => 'nullable|date',
            'passport_expiring_date'  => 'nullable|date',
            'nin_number'              => 'nullable|string|max:20',

            // Attachments & CBI Payload
            'submitted_documents'     => 'nullable|array',
            'submitted_documents.*'   => 'string',

            'cbi_details'                       => 'nullable|array',
            'cbi_details.current_citizenship'   => 'nullable|string|max:100',
            'cbi_details.target_region'         => 'nullable|string|max:100',
            'cbi_details.investment_budget'     => 'nullable|string|max:100',
            'cbi_details.dual_citizenship_held' => 'nullable|string|in:Yes,No',
            'cbi_details.screening_answers'     => 'nullable|array',
        ];
    }
}
