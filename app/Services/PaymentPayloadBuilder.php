<?php

namespace App\Services;

use App\Helpers\Utility;
use App\Models\Settings;

class PaymentPayloadBuilder
{
    public static function build(string $provider, $user, array $entityData): array
    {
        $email = $user->email ?? $entityData['email'] ?? null;

        return match (strtolower($provider)) {
            'nomba' => [
                'first_name'  => $entityData['first_name'],
                'last_name'   => $entityData['last_name'],
                'email'       => $email,
                'phone_number'=> $entityData['phone_1'],
                'bvn'         => $entityData['id_number'],
            ],


            'paystack' => [
                'first_name'   => $entityData['first_name'] ?? null,
                'last_name'    => $entityData['last_name'] ?? null,
                'email'        => $email,
                'phone'        => $entityData['phone_1'] ?? null,
                'bvn'          => $entityData['id_number'] ?? null,
            ],

            'korapay' => [
                'account_name'  => trim(($entityData['first_name'] ?? '') . ' ' . ($entityData['last_name'] ?? '')),
                'account_reference' => Utility::externalReference(),
                'permanent'   =>true,
                'bank_code' => Settings::get('korapay_default_bank'),
//                'bank_code' =>  "000",
                'customer' => [
                    'name' => trim($entityData['first_name'] . ' ' . $entityData['last_name']),
                    'email' => $email,
                ],
                'kyc' =>  [
                    'bvn' => $entityData['id_number'],
                ]
            ],

            default => throw new \InvalidArgumentException(
                "Unsupported payment provider: {$provider}"
            ),
        };
    }
}
