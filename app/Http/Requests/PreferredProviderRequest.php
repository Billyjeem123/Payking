<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PreferredProviderRequest extends FormRequest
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
            'preferred_provider'      => 'nullable|string',
            'bill_provider'         => 'nullable|string',
            'crypto_provider'       => 'nullable|string',
            'buy_giftcard_provider' => 'nullable|string',
            'betting_provider'      => 'nullable|string',
            'international_airtime_provider'=> 'nullable|string',
            'sell_giftcard_provider'   => 'nullable|string',
            'kyc_provider'             => 'nullable|string|in:dojah,smileid',
            'image_storage_provider'   => 'nullable|string|in:cloudinary,local',
        ];
    }
}
