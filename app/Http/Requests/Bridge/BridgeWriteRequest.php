<?php

namespace App\Http\Requests\Bridge;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BridgeWriteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof \App\Models\User;
    }

    public function rules(): array
    {
        return match ($this->route()->getName()) {
            'bridge.onboarding.store' => [
                'signed_agreement_id' => ['sometimes', 'string', 'min:1', 'max:255'],
            ],
            'bridge.accounts.store' => [],
            'bridge.virtual-accounts.store' => [
                'wallet_id' => ['required', 'integer', 'min:1'],
                'currency' => ['required', Rule::in(['usd', 'eur', 'gbp'])],
            ],
            'bridge.beneficiaries.store' => [
                'currency' => ['required', Rule::in(['usd', 'eur', 'gbp'])],
                'bank_name' => ['required', 'string', 'max:100'],
                'address' => ['required', 'array:street_line_1,street_line_2,city,state,postal_code,country'],
                'address.street_line_1' => ['required', 'string', 'max:200'],
                'address.street_line_2' => ['nullable', 'string', 'max:200'],
                'address.city' => ['required', 'string', 'max:100'],
                'address.state' => ['nullable', 'string', 'max:100'],
                'address.postal_code' => ['required', 'string', 'max:20'],
                'address.country' => ['required', 'regex:/^[A-Z]{3}$/D'],
                'account' => ['required_if:currency,usd,gbp', 'prohibited_unless:currency,usd,gbp', 'array:account_number,routing_number,checking_or_savings,sort_code'],
                'account.account_number' => ['required_if:currency,usd,gbp', 'string', $this->input('currency') === 'gbp' ? 'regex:/^[0-9]{8}$/D' : 'regex:/^[0-9]{4,17}$/D'],
                'account.sort_code' => ['required_if:currency,gbp', 'prohibited_unless:currency,gbp', 'string', 'regex:/^[0-9]{6}$/D'],
                'account.routing_number' => ['required_if:currency,usd', 'prohibited_unless:currency,usd', 'string', 'regex:/^[0-9]{9}$/D'],
                'account.checking_or_savings' => ['required_if:currency,usd', 'prohibited_unless:currency,usd', Rule::in(['checking', 'savings'])],
                'iban' => ['required_if:currency,eur', 'prohibited_unless:currency,eur', 'array:account_number,country'],
                'iban.account_number' => ['required_if:currency,eur', 'string', 'regex:/^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$/D'],
                'iban.country' => ['required_if:currency,eur', 'regex:/^[A-Z]{2}$/D'],
            ],
            'bridge.quotes.store' => [
                'wallet_id' => ['required', 'integer', 'min:1'], 'beneficiary_id' => ['required', 'integer', 'min:1'],
                'currency' => ['required', Rule::in(['usd', 'eur', 'gbp'])],
                'payment_rail' => ['sometimes', 'string', 'max:64', 'regex:/^[a-z_]+$/D'],
                'amount' => ['required', 'string', 'regex:/^[0-9]{1,12}(\.[0-9]{1,2})?$/D'],
            ],
            'bridge.payouts.store' => ['quote_id' => ['required', 'uuid'], 'transaction_pin' => ['required', 'string', 'regex:/^[0-9]{4}$/D']],
            default => [],
        };
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (!preg_match('/^[A-Za-z0-9_-]{8,128}$/D', (string) $this->header('Idempotency-Key'))) {
                $validator->errors()->add('Idempotency-Key', 'Provide an 8–128 character Idempotency-Key header (letters, digits, underscores or hyphens).');
            }
        });
    }
}
