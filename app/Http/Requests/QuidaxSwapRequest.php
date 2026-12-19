<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class QuidaxSwapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'from_currency' => strtolower((string) $this->from_currency),
            'to_currency'   => strtolower((string) $this->to_currency),
        ]);
    }

    public function rules(): array
    {
        $cryptoIds = array_column(config('crypto.wallets', []), 'serviceID');
        $fiatIds   = array_column(config('crypto.fiat', []), 'serviceID');

        // Fiat is only accepted when fiat swaps are enabled
        $allowed = config('swap.fiat_swaps_enabled')
            ? array_merge($cryptoIds, $fiatIds)
            : $cryptoIds;

        $allowed = array_map('strtolower', $allowed);

        return [
            'from_currency' => ['required', 'string', Rule::in($allowed)],
            'to_currency'   => ['required', 'string', 'different:from_currency', Rule::in($allowed)],
            'from_amount'   => ['required', 'numeric', 'gt:0'],
            'swap_id'       => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'from_currency.required' => 'Please select the currency you want to swap from.',
            'from_currency.in'       => 'The currency you selected to swap from is not available for swaps.',
            'to_currency.required'   => 'Please select the currency you want to swap to.',
            'to_currency.in'         => 'The currency you selected to swap to is not available for swaps.',
            'to_currency.different'  => 'You cannot swap a currency to itself. Please choose a different currency.',
            'from_amount.required'   => 'Please enter the amount you want to swap.',
            'from_amount.numeric'    => 'The swap amount must be a valid number.',
            'from_amount.gt'         => 'The swap amount must be greater than zero.',
        ];
    }

    /**
     * Return validation errors as {"success": false, "message": "..."}.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
            ], 422)
        );
    }
}
