<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateNairaCardDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Support both flat delivery payload and nested address.* payload
            'address'                  => 'nullable',
            'line'                     => 'nullable|string|max:255',
            'state'                    => 'nullable|string|max:100',
            'city'                     => 'nullable|string|max:100',
            'house_no'                 => 'nullable|string|max:100',
            'nearest_bus_stop'         => 'nullable|string|max:100',
            'postcode'                 => 'nullable|string|max:100',
            'phone'                    => 'nullable|string|max:20',

            'address.address'          => 'nullable|string|max:255',
            'address.state'            => 'nullable|string|max:100',
            'address.city'             => 'nullable|string|max:100',
            'address.house_no'         => 'nullable|string|max:100',
            'address.nearest_bus_stop' => 'nullable|string|max:100',
            'address.postcode'         => 'nullable|string|max:100',
            'address.phone'            => 'nullable|string|max:20',
        ];
    }

    public function deliveryAttributes(): array
    {
        $nested = is_array($this->input('address')) ? $this->input('address') : [];
        $flatAddress = is_string($this->input('address')) ? $this->input('address') : null;

        $mapped = [
            'line'             => $nested['address'] ?? $this->input('line') ?? $flatAddress,
            'state'            => $nested['state'] ?? $this->input('state'),
            'city'             => $nested['city'] ?? $this->input('city'),
            'house_no'         => $nested['house_no'] ?? $this->input('house_no'),
            'nearest_bus_stop' => $nested['nearest_bus_stop'] ?? $this->input('nearest_bus_stop'),
            'postcode'         => $nested['postcode'] ?? $this->input('postcode'),
            'phone'            => $nested['phone'] ?? $this->input('phone'),
        ];

        return array_filter($mapped, static fn ($value) => $value !== null && $value !== '');
    }
}
