<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RunEligibilityAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'citizenship_country_id' => 'required|integer|exists:countries,id',
            'destination_country_id' => 'nullable|integer|exists:countries,id',
            'travel_purpose'         => 'required|string|max:255',
            'travel_date'            => 'required|date|after_or_equal:today',
            'user_answers'           => 'required|array|min:1',
            'user_answers.*'         => 'required|string',
            'transaction_pin'        => 'required|string|size:4',
        ];
    }
}
