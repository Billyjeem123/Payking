<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreVisaApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'passport_country_destination' => 'required|string|max:100',
            'destination_country'          => 'required|string|max:100',
            'visa_type_id'    => 'required|integer|exists:visa_types,id',
            'pricing_tier_id' => 'required|integer|exists:visa_pricing_tiers,id',
            'transaction_pin' => 'required|string|digits:4',

            // Multi-Traveler Details
            'travelers'                           => 'required|array|min:1',
            'travelers.*.first_name'          => 'required|string|max:100',
            'travelers.*.last_name'           => 'required|string|max:100',
            'travelers.*.date_of_birth'       => 'required|date',
            'travelers.*.gender'              => 'required|string|in:Male,Female,Other',
            'travelers.*.passport_number'     => 'required|string|max:50',
            'travelers.*.passport_issue_date' => 'required|date',
            'travelers.*.passport_expiry_date'=> 'required|date|after:today',
            'travelers.*.nationality'         => 'required|string|max:100',

            // Form Data Payload Buckets
            'travel_info'        => 'required|array',
            'employment_info'    => 'nullable|array',
            'accommodation_info' => 'nullable|array',

            // Pre-Uploaded File URLs
            'documents'                      => 'required|array|min:1',
            'documents.*.traveler_index'    => 'required|integer|min:0',
            'documents.*.document_type'     => 'required|string|max:100',
            'documents.*.file_url'          => 'required|url|max:1000',
        ];
    }
}
