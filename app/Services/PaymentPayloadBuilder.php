<?php

namespace App\Services;

class PaymentPayloadBuilder
{
    public static function build(?string $provider, $user, array $entityData): array
    {
        $email = $user->email ?? $entityData['email'] ?? null;

        return match (strtolower(trim((string) $provider))) {
            'nomba', 'safehaven' => [
                'first_name'   => $entityData['first_name'] ?? $user->first_name ?? null,
                'last_name'    => $entityData['last_name'] ?? $user->last_name ?? null,
                'email'        => $email,
                'phone_number' => $entityData['phone_1'] ?? $user->phone ?? null,
                'bvn'          => $entityData['id_number'] ?? null,
            ],

            default => [],
        };
    }
}
