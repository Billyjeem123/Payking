<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PlatformCryptoBuyRequest extends FormRequest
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
            'service_id'                  => 'required|string|exists:crypto_providers,service_id',
            'user_pays_fiat_total'        => 'required|numeric|min:1',
            'net_fiat_sent_to_quidax'     => 'required|numeric|min:0',
            'your_platform_profit_fiat'   => 'required|numeric|min:0',
            'total_crypto_user_receives'  => 'required|numeric|min:0',
            'currency'                    => 'required|string|size:3',
            'swap_id'                     => 'required|string',

            #  Added for Network Gas Fee Auditing
            'network_gas_fee_fiat'        => 'required|numeric|min:0',
            'network_gas_fee_crypto'      => 'required|numeric|min:0',
        ];
    }
}
