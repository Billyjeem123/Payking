<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CryptoSaleQuoteRequest extends FormRequest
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
            'service_id'               => 'required|string|exists:crypto_providers,service_id',
            'input_crypto_amount'      => 'required|numeric|min:0.00000001',
            'quidax_raw_fiat_generated'=> 'required|numeric|min:0',
            'platform_fee_percentage'  => 'required|numeric|min:0|max:100',
            'your_platform_profit_fiat'=> 'required|numeric|min:0',
            'total_fiat_user_receives' => 'required|numeric|min:0',
            'swap_id'                  => 'required|string',
        ];
    }
}
