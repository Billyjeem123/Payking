<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class KoraPayTransferRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request payload.
     */
    public function rules(): array
    {
        return [
            // Core Transaction Inputs
            'amount'          => 'required|numeric|min:100|max:10000000',
            'bank_code'       => 'required|string',
            'account_number'  => 'required|string|digits:10',
            'account_name'    => 'required|string|min:3|max:100',

            // Security & Routing Parameters
            'transaction_pin' => 'required|string|digits:4',
            'narration'       => 'nullable|string|max:100',
        ];
    }

    /**
     * Custom error messages for specific validation failures.
     */
    public function messages(): array
    {
        return [
            'account_number.digits' => 'The bank account number must be exactly 10 digits.',
            'transaction_pin.digits'=> 'Your transaction security PIN must be exactly 4 digits.',
        ];
    }
}
