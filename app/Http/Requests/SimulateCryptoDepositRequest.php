<?php


namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SimulateCryptoDepositRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'asset' => 'required|string|max:10|regex:/^[a-zA-Z0-9]+$/',
//            'network' => 'nullable|string|max:30|regex:/^[a-zA-Z0-9]+$/',
            'network' => 'nullable|string|max:30',
            'crypto_amount' => 'required|numeric|gt:0|max:1000000000',
            'test_reference' => 'required|string|min:4|max:100',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'asset' => strtolower($this->input('asset')),
            'network' => $this->input('network') ? strtolower($this->input('network')) : null,
        ]);
    }
}
