<?php
namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreateDepositIntentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'asset'     => ['required', 'string', 'max:10'],
            'network'   => ['nullable', 'string', 'max:30'],
            'amount'    => ['required', 'numeric', 'gt:0'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'asset'   => strtolower(trim((string) $this->asset)),
            'network' => $this->network ? strtolower(trim((string) $this->network)) : null,
        ]);
    }
}
