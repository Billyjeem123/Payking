<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class QuidaxTransferRequest extends FormRequest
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
            'currency' => 'required|string',
            "network"  => "required|string",
            'amount' => 'required|numeric',
            'address' => 'required|string',
            'narration' => 'nullable|string',
            'transaction_pin' => 'required|string',
        ];
    }
}
