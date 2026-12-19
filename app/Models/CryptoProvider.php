<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CryptoProvider extends Model
{
    use HasFactory;

    protected $fillable = [
        'service_id',
        'wallet_address',
        'rate',
        'transfer_fee',
        'minimum_amount',
        'withdrawal_fee'
    ];
    /**
     * Get all transactions for this provider.
     */
    public function transactions()
    {
        return $this->hasMany(CryptoTransaction::class, 'provider_id');
    }


    /**
     * Fetch the transfer fee percentage or calculate the exact fee amount for a given asset.
     *
     * @param string $serviceId The service ID of the token (e.g., 'btc', 'usdt')
     * @param float|null $amountOptional The gross NGN amount being traded (to calculate absolute fee amount)
     * @return float Returns the absolute fee amount if $amount is passed, otherwise returns the percentage rate.
     */
    public static function getFeeByServiceId(string $serviceId, ?float $amount = null): float
    {
        // Fetch the provider settings from the database
        $provider = self::where('service_id', strtolower($serviceId))->first();

        // Fallback to 0% fee if the asset hasn't been configured in the admin dashboard yet
        $feePercentage = $provider ? (float) $provider->transfer_fee : 0.00;

        // If an operation amount is provided, calculate and return the absolute fee value
        if ($amount !== null) {
            return $amount * ($feePercentage / 100);
        }

        // Otherwise, simply return the raw percentage rate (e.g., 2.5)
        return $feePercentage;
    }
}
