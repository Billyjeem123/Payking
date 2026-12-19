<?php


namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateDepositAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'asset' => 'required|string',
            'network' => 'nullable|string',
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
