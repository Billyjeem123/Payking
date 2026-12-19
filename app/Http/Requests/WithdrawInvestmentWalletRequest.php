<?php

namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;

class WithdrawInvestmentWalletRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'amount' => 'required|numeric|gt:0',
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => 'Please specify the amount to transfer to your main wallet.',
            'amount.numeric'  => 'The transfer amount must be a valid number.',
            'amount.gt'       => 'The transfer amount must be greater than 0.',
        ];
    }
}
