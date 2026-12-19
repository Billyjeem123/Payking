<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuidaxBalancesResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $coin = collect(config('crypto.wallets'))
            ->firstWhere('serviceID', $this->currency);
        return [
                'currency' => $this->currency,
                'balance' => $this->amount,
            'name' => $coin['name'] ?? ucfirst($this->currency),
            'img' => $coin['img'] ?? null,
        ];
    }
}
