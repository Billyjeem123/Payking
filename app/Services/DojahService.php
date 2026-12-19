<?php

namespace App\Services;

use App\Helpers\PaymentLogger;
use Illuminate\Support\Facades\Http;

class DojahService
{
    /**
     * Lookup NIN Advance details from Dojah API
     *
     * @param string $nin
     * @return array|null
     * @throws \Exception
     */



    public function     lookupNinAdvance(string $nin): ?array
    {
        $payload = ['nin' => $nin];

        $response = $this->callDojahApi('/api/v1/kyc/nin/advance', $payload, 'GET');

        $data = $response->json();

        PaymentLogger::log('Dojah NIN Advance response', $data);

        if (!$response->successful() || !isset($data['entity'])) {

            PaymentLogger::error('NIN verification service unavailable', [
                'response' => $data
            ]);

            return [
                'error' => $data['error']
                    ?? 'Verification service not available, try again later.'
            ];
        }

        return $data['entity'];
    }




    public function lookupBVNAdvance(string $bvn): ?array
    {
        $payload = ['bvn' => $bvn];

        $response = $this->callDojahApi('/api/v1/kyc/bvn/advance', $payload, 'GET');

        $data = $response->json();

        PaymentLogger::log('Dojah BVN Advance response', $data);

        if (!$response->successful() || !isset($data['entity'])) {

            PaymentLogger::error('BVN verification service unavailable', [
                'response' => $data
            ]);

            return [
                'error' => $data['error']
                    ?? 'Verification service not available, try again later.'
            ];
        }

        return $data['entity'];
    }

    /**
     * Verify BVN with selfie image (sync).
     * Mirrors KycController::verifyBvn provider call so SmileID can swap in 1:1.
     *
     * @param string $bvn
     * @param string $selfieBase64 Raw base64 (data-uri prefix tolerated)
     * @return array|null Entity on success, ['error' => ...] on failure
     */
    public function verifyBvnWithSelfie(string $bvn, string $selfieBase64, array $userDetails = []): ?array
    {
        $response = $this->callDojahApi('/api/v1/kyc/bvn/full', [
            'bvn' => $bvn,
            'selfie_image' => $this->cleanBase64Image($selfieBase64),
        ], 'POST');

        return $this->extractSelfieEntity($response, 'BVN');
    }

    /**
     * Verify NIN with selfie image (sync).
     * Mirrors KycController::verifyNin provider call so SmileID can swap in 1:1.
     */
    public function verifyNinWithSelfie(
        string $nin,
        string $selfieBase64,
        ?string $firstName = null,
        ?string $lastName = null,
        array $userDetails = []
    ): ?array {
        $payload = [
            'nin' => $nin,
            'selfie_image' => $this->cleanBase64Image($selfieBase64),
        ];

        if ($firstName) {
            $payload['first_name'] = $firstName;
        }
        if ($lastName) {
            $payload['last_name'] = $lastName;
        }

        $response = $this->callDojahApi('/api/v1/kyc/nin/verify', $payload, 'POST');

        return $this->extractSelfieEntity($response, 'NIN');
    }

    /**
     * Verify Driver's License number (sync, no selfie).
     * Mirrors KycController::verifyDriverLicense provider call.
     */
    public function lookupDriverLicense(string $licenseNumber, array $userDetails = []): ?array
    {
        $response = $this->callDojahApi('/api/v1/kyc/dl', [
            'license_number' => $licenseNumber,
        ], 'GET');

        $data = $response->json();

        PaymentLogger::log('Dojah DL response', $data);

        if (!$response->successful() || !isset($data['entity'])) {
            PaymentLogger::error('Driver License verification service unavailable', [
                'response' => $data,
            ]);

            return [
                'error' => $data['error']
                    ?? 'Verification service not available, try again later.'
            ];
        }

        return $data['entity'];
    }

    /**
     * Shared extractor for selfie endpoints (/bvn/full, /nin/verify).
     */
    private function extractSelfieEntity($response, string $type): ?array
    {
        $data = $response->json();

        PaymentLogger::log("Dojah {$type} selfie response", $data);

        if (!$response->successful() || !isset($data['entity'])) {
            PaymentLogger::error("{$type} verification service unavailable", [
                'response' => $data,
            ]);

            return [
                'error' => $data['error']
                    ?? 'Verification service not available, try again later.'
            ];
        }

        return $data['entity'];
    }

    private function cleanBase64Image(string $base64Image): string
    {
        return preg_replace('/^data:image\/[a-zA-Z]+;base64,/', '', $base64Image);
    }

    private function callDojahApi(string $endpoint, array $payload = [], string $method = 'POST')
    {
        $http = Http::withHeaders([
            'AppId' => config('services.dojah.app_id'),
            'Authorization' => config('services.dojah.secret_key'),
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ])->timeout(30);

        $url = config('services.dojah.base_url') . $endpoint;

        return match (strtoupper($method)) {
            'GET' => $http->get($url, $payload),
            'POST' => $http->post($url, $payload),
            'PUT' => $http->put($url, $payload),
            'PATCH' => $http->patch($url, $payload),
            'DELETE' => $http->delete($url, $payload),
            default => throw new \InvalidArgumentException("Unsupported HTTP method: {$method}")
        };
    }

}
