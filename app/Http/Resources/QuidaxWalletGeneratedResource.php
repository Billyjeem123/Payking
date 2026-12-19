<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuidaxWalletGeneratedResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $cryptoAmount = (float) ($this->wallet?->amount ?? 0);

        $usdRate = (float) ($this->live_usd_rate ?? 0);
        $ngnRate = (float) ($this->live_ngn_rate ?? 0);

        $usdEquivalent = $cryptoAmount * $usdRate;
        $ngnEquivalent = $cryptoAmount * $ngnRate;

        return [
            'type' => 'users wallet address',
            'id' => $this->id,
            'attributes' => [
                'name' => $this->name,
                'img' => $this->img,
                'currency' => strtoupper($this->currency),
                'network' => strtoupper($this->network),
                'address' => $this->address,
                'status' => $this->status,
                'percentage' => '0%',
                'balance' => number_format($cryptoAmount, 8, '.', ''),

                'usd_rate' => rtrim(rtrim(number_format($usdRate, 8, '.', ''), '0'), '.'),
                'ngn_rate' => number_format($ngnRate, 2, '.', ','),

                'usd_balance_equivalent' => number_format($usdEquivalent, 2, '.', ','),
                'ngn_balance_equivalent' => number_format($ngnEquivalent, 2, '.', ','),
            ],
        ];
    }

}
