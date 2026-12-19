<?php


namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GetCryptoRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Merge route parameter into validation inputs
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'asset' => strtolower($this->route('asset')),
        ]);
    }

    public function rules(): array
    {
        return [
            'asset' => 'required|string',
            'amount' => 'nullable|numeric|gt:0',
        ];
    }
}
