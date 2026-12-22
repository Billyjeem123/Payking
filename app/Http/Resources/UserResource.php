<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'type' => 'User',
            'id' => $this->resource->id,
            'attributes' => [
                'first_name' => $this->first_name ?? null,
                'maiden_name' => $this->maiden_name ?? null,
                'last_name' => $this->last_name ?? null,
                'image' => $this->image ?? null,
                'email' => $this->email ?? null,
                'phone' => $this->phone ?? null,
                'country' => $this->country ?? null,
                'username' => $this->username ?? null,
                'kyc_status' => $this->kyc_status,
                'kyc_type' => $this->kyc_type,
                'is_account_verified' => (bool) ($this->email_verified_at ?? false),
                'account_level' => $this->account_level ?? null,
                'account_info' => $this->whenLoaded('wallet', function () {
                    return [
                        'balance' => $this->wallet->amount ?? null,
                        'has_exceeded_limit' => (bool) ($this->wallet->has_exceeded_limit ?? false),
                    ];
                }),
                'account_details' => $this->whenLoaded('virtual_accounts', function () {
                    return AccountDetailsResource::collection($this->virtual_accounts);
                }),
                'has_virtual_wallet' => $this->virtual_accounts()->exists(),
                'dob' => $this->dob,
                'nationality' => $this->country,
                'gender' => $this->gender ?? null,
                'has_completed_onboarding' => $this->has_completed_onboarding,
                'created_at' => optional($this->created_at)->format('M d, Y'),
            ],
        ];
    }
}
