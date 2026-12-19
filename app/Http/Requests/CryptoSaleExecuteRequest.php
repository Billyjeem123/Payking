<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CryptoSaleExecuteRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'crypto_currency' => [
                'required',
                'string',
                'max:10',
                'exists:crypto_providers,service_id',
            ],
            'crypto_amount' => [
                'required',
                'numeric',
                'gt:0'
            ]
        ];
    }
}
