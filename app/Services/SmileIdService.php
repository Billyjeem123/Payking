<?php

namespace App\Services;

use App\Helpers\PaymentLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * SmileID KYC provider — backup/alternative to DojahService.
 *
 * Mirrors DojahService's public surface 1:1 so KycVerificationService can swap
 * providers without touching frontend contracts:
 *   - lookupNinAdvance() / lookupBVNAdvance()
 *   - verifyBvnWithSelfie() / verifyNinWithSelfie()
 *   - lookupDriverLicense()
 *
 * Success returns a Dojah-`entity`-shaped array; failures return
 * ['error' => ...]. Because SmileID v3 is async (202 + webhook), methods may
 * instead return ['pending' => true, 'job_id' => ..., 'user_id' => ...] when the
 * authority result has not landed within the poll window — the late result is
 * reconciled by SmileIdWebhookController. Callers must handle all three shapes.
 *
 * Mapping:
 *   BVN/NIN + selfie -> POST /v3/biometric_kyc (id_type BVN|NIN|NIN_V2)
 *   BVN/NIN/DL lookup -> POST /v3/enhanced_kyc
 *   Poll             -> GET  /v3/status/{jobId} (200 terminal, 202 processing)
 *   Token            -> POST /v3/token (headers smileid-partner-id + smileid-api-key)
 *
 * @see https://docs.usesmileid.com/api-reference
 */
class SmileIdService
{
    private const COUNTRY_NG = 'NG';

    private const ID_TYPE_BVN = 'BVN';

    private const ID_TYPE_NIN = 'NIN';

    private const ID_TYPE_DL = 'DRIVERS_LICENSE';

    /**
     * Lookup NIN details (no selfie) via Enhanced KYC.
     */
    public function lookupNinAdvance(string $nin, array $userDetails = []): ?array
    {
        return $this->enhancedLookup(self::ID_TYPE_NIN, $nin, $userDetails);
    }

    /**
     * Lookup BVN details (no selfie) via Enhanced KYC.
     */
    public function lookupBVNAdvance(string $bvn, array $userDetails = []): ?array
    {
        return $this->enhancedLookup(self::ID_TYPE_BVN, $bvn, $userDetails);
    }

    /**
     * Verify BVN + selfie (Biometric KYC). Same inputs as Dojah's /bvn/full.
     */
    public function verifyBvnWithSelfie(string $bvn, string $selfieBase64, array $userDetails = []): ?array
    {
        return $this->biometricLookup(self::ID_TYPE_BVN, $bvn, $selfieBase64, $userDetails);
    }

    /**
     * Verify NIN + selfie (Biometric KYC). Same inputs as Dojah's /nin/verify.
     */
    public function verifyNinWithSelfie(
        string $nin,
        string $selfieBase64,
        ?string $firstName = null,
        ?string $lastName = null,
        array $userDetails = []
    ): ?array {
        if ($firstName && !isset($userDetails['given_names'])) {
            $userDetails['given_names'] = $firstName;
        }
        if ($lastName && !isset($userDetails['last_name'])) {
            $userDetails['last_name'] = $lastName;
        }

        return $this->biometricLookup(
            $this->ninIdType(),
            $nin,
            $selfieBase64,
            $userDetails
        );
    }

    /**
     * Verify Driver's License number (no selfie) via Enhanced KYC.
     */
    public function lookupDriverLicense(string $licenseNumber, array $userDetails = []): ?array
    {
        return $this->enhancedLookup(self::ID_TYPE_DL, $licenseNumber, $userDetails);
    }

    // ------------------------------------------------------------------
    // Core flows
    // ------------------------------------------------------------------

    private function enhancedLookup(string $idType, string $idNumber, array $userDetails): ?array
    {
        $token = $this->getToken();
        if (!$token) {
            return ['error' => 'Verification service not available, try again later.'];
        }

        $userId = $this->makeUserId();
        $partnerParams = array_filter([
            'request_type' => "enhanced_{$idType}",
            'app_email' => $userDetails['email'] ?? null,
        ]);

        try {
            $response = Http::withHeaders([
                'SmileID-Token' => $token,
                'Accept' => 'application/json',
            ])->timeout($this->timeout())->asMultipart()->post(
                $this->baseUrl() . '/v3/enhanced_kyc',
                array_filter([
                    'country' => self::COUNTRY_NG,
                    'id_type' => $idType,
                    'id_number' => $idNumber,
                    'user_details' => json_encode($this->normalizeUserDetails($userDetails)),
                    'consent' => json_encode($this->defaultConsent()),
                    'callback_url' => $this->callbackUrl(),
                    'user_id' => $userId,
                    'partner_params' => json_encode($partnerParams),
                ], fn ($v) => $v !== null && $v !== '')
            );
        } catch (\Throwable $e) {
            Log::error('SmileID enhanced_kyc transport error: ' . $e->getMessage());
            return ['error' => 'Verification service not available, try again later.'];
        }

        $data = $response->json();
        PaymentLogger::log("SmileID enhanced_kyc submit ({$idType})", (array) $data);

        $jobId = $data['job_id'] ?? null;
        if (!$response->successful() || !$jobId) {
            PaymentLogger::error('SmileID enhanced_kyc submit failed', ['response' => $data]);
            return ['error' => $data['message'] ?? 'Verification service not available, try again later.'];
        }

        return $this->awaitResult($jobId, $userId, $idType, $idNumber);
    }

    private function biometricLookup(
        string $idType,
        string $idNumber,
        string $selfieBase64,
        array $userDetails
    ): ?array {
        $token = $this->getToken();
        if (!$token) {
            return ['error' => 'Verification service not available, try again later.'];
        }

        $selfieBinary = base64_decode($this->cleanBase64Image($selfieBase64));
        if ($selfieBinary === false) {
            return ['error' => 'Invalid selfie image provided.'];
        }

        $userId = $this->makeUserId();
        $partnerParams = array_filter([
            'request_type' => "biometric_{$idType}",
            'app_email' => $userDetails['email'] ?? null,
        ]);

        try {
            $response = Http::withHeaders([
                'SmileID-Token' => $token,
                'Accept' => 'application/json',
            ])->timeout($this->timeout())
                ->attach('selfie_image', $selfieBinary, 'selfie.jpg')
                ->post(
                    $this->baseUrl() . '/v3/biometric_kyc',
                    array_filter([
                        'country' => self::COUNTRY_NG,
                        'id_type' => $idType,
                        'id_number' => $idNumber,
                        'user_details' => json_encode($this->normalizeUserDetails($userDetails)),
                        'consent' => json_encode($this->defaultConsent()),
                        'callback_url' => $this->callbackUrl(),
                        'user_id' => $userId,
                        'partner_params' => json_encode($partnerParams),
                    ], fn ($v) => $v !== null && $v !== '')
                );
        } catch (\Throwable $e) {
            Log::error('SmileID biometric_kyc transport error: ' . $e->getMessage());
            return ['error' => 'Verification service not available, try again later.'];
        }

        $data = $response->json();
        PaymentLogger::log("SmileID biometric_kyc submit ({$idType})", (array) $data);

        $jobId = $data['job_id'] ?? null;
        if (!$response->successful() || !$jobId) {
            PaymentLogger::error('SmileID biometric_kyc submit failed', ['response' => $data]);
            return ['error' => $data['message'] ?? 'Verification service not available, try again later.'];
        }

        return $this->awaitResult($jobId, $userId, $idType, $idNumber);
    }

    /**
     * Poll GET /v3/status/{jobId} until terminal (200) or the poll window ends.
     * 200 body carries the verdict; full identity fields (id_fields/image_links)
     * arrive on the webhook when present — normalize whatever we have, else
     * return pending so the webhook reconciles later.
     */
    private function awaitResult(string $jobId, string $userId, string $idType, string $idNumber): ?array
    {
        $attempts = (int) env('SMILEID_POLL_ATTEMPTS', 10);
        $sleepSeconds = (int) env('SMILEID_POLL_INTERVAL', 2);

        for ($i = 0; $i < $attempts; $i++) {
            if ($i > 0) {
                sleep($sleepSeconds);
            }

            $status = $this->fetchStatus($jobId);
            if ($status === null) {
                continue; // transient — keep polling
            }

            $state = strtolower($status['status'] ?? 'processing');
            PaymentLogger::log("SmileID status poll ({$jobId}) attempt " . ($i + 1), $status);

            if (in_array($state, ['clear', 'block', 'attention', 'error'], true)) {
                $entity = $this->normalizeStatusResult($status, $idType, $idNumber);
                if ($entity !== null) {
                    return $entity;
                }
                // Terminal but without usable identity fields — fall through to pending;
                // the webhook payload (with id_fields) completes the verification.
                break;
            }

            if ($state === 'not_found') {
                continue; // job not yet visible — keep polling
            }
            // 'processing' (202) — keep polling
        }

        PaymentLogger::log("SmileID result pending, webhook will reconcile ({$jobId})", [
            'job_id' => $jobId,
            'user_id' => $userId,
            'id_type' => $idType,
        ]);

        return [
            'pending' => true,
            'job_id' => $jobId,
            'user_id' => $userId,
            'provider' => 'smileid',
        ];
    }

    private function fetchStatus(string $jobId): ?array
    {
        $token = $this->getToken();
        if (!$token) {
            return ['status' => 'error', 'message' => 'token unavailable'];
        }

        try {
            $response = Http::withHeaders([
                'SmileID-Token' => $token,
                'Accept' => 'application/json',
            ])->timeout($this->timeout())->get($this->baseUrl() . '/v3/status/' . $jobId);

            $data = $response->json();
            if (!is_array($data)) {
                return null;
            }
            // 202 = still processing; body still carries {status: processing, ...}
            return $data;
        } catch (\Throwable $e) {
            Log::warning('SmileID status poll transport error: ' . $e->getMessage());
            return null;
        }
    }

    // ------------------------------------------------------------------
    // Normalization → Dojah `entity` shape
    // ------------------------------------------------------------------

    /**
     * Normalize a terminal status/webhook payload to Dojah-entity keys.
     * Returns null when the payload has no usable identity data (caller → pending).
     */
    public function normalizeStatusResult(array $payload, string $idType, string $idNumber): ?array
    {
        $state = strtolower($payload['status'] ?? '');
        if (!in_array($state, ['clear', 'block', 'attention', 'error'], true)) {
            return null;
        }

        if (in_array($state, ['block', 'error'], true)) {
            return ['error' => $payload['message'] ?? 'Identity verification failed.'];
        }

        $fields = $payload['id_fields'] ?? $payload['IDFields'] ?? [];
        $images = $payload['image_links'] ?? $payload['ImageLinks'] ?? [];
        if (!is_array($fields)) {
            $fields = [];
        }

        // attention/clear without id_fields: usable only if webhook later fills it.
        if ($state === 'clear' && empty($fields)) {
            // Still surface a minimal entity so callers can proceed with the
            // verified id number; personal details reconcile via webhook.
            return $this->minimalEntity($idType, $idNumber, $payload);
        }

        if (empty($fields)) {
            return ['error' => $payload['message'] ?? 'Identity verification needs review.'];
        }

        return $this->mapIdFields($fields, $images, $idType, $idNumber, $payload);
    }

    private function mapIdFields(
        array $fields,
        array $images,
        string $idType,
        string $idNumber,
        array $payload
    ): array {
        $fullName = $fields['full_name'] ?? $fields['FullName'] ?? trim(
            ($fields['first_name'] ?? $fields['FirstName'] ?? '') . ' ' .
            ($fields['last_name'] ?? $fields['LastName'] ?? '')
        );

        [$firstName, $lastName, $middleName] = $this->splitName(
            (string) ($fields['first_name'] ?? $fields['FirstName'] ?? ''),
            (string) ($fields['last_name'] ?? $fields['LastName'] ?? ''),
            (string) $fullName
        );

        $entity = [
            'first_name' => $firstName ?: null,
            'last_name' => $lastName ?: null,
            'middle_name' => $middleName ?: ($fields['middle_name'] ?? $fields['MiddleName'] ?? null),
            'gender' => $fields['gender'] ?? $fields['Gender'] ?? null,
            'phone_number' => $fields['phone_number'] ?? $fields['PhoneNumber'] ?? $fields['phone'] ?? null,
            'date_of_birth' => $fields['dob'] ?? $fields['DOB'] ?? $fields['date_of_birth'] ?? null,
            'image' => $images['id_photo'] ?? $images['document'] ?? $fields['photo'] ?? $fields['Photo'] ?? null,
            'selfie_verification' => [
                'match' => strtolower($payload['status'] ?? '') === 'clear',
                'confidence_value' => isset($payload['confidence'])
                    ? (float) $payload['confidence']
                    : null,
            ],
            'provider' => 'smileid',
            'provider_job_id' => $payload['job_id'] ?? null,
            'provider_status' => $payload['status'] ?? null,
        ];

        match ($idType) {
            self::ID_TYPE_BVN => $entity['bvn'] = $fields['bvn'] ?? $fields['BVN'] ?? $idNumber,
            self::ID_TYPE_NIN, 'NIN_V2' => $entity['nin'] = $fields['nin'] ?? $fields['NIN'] ?? $idNumber,
            self::ID_TYPE_DL => [
                $entity['licenseNo'] = $fields['license_number'] ?? $fields['id_number'] ?? $idNumber,
                $entity['uuid'] = $payload['job_id'] ?? null,
                $entity['issuedDate'] = $fields['issue_date'] ?? null,
                $entity['expiryDate'] = $fields['expiry_date'] ?? $fields['expiration_date'] ?? null,
                $entity['stateOfIssue'] = $fields['state'] ?? null,
            ],
            default => $entity['id_number'] = $idNumber,
        };

        return $entity;
    }

    private function minimalEntity(string $idType, string $idNumber, array $payload): array
    {
        $entity = [
            'first_name' => null,
            'last_name' => null,
            'middle_name' => null,
            'gender' => null,
            'phone_number' => null,
            'date_of_birth' => null,
            'image' => null,
            'selfie_verification' => ['match' => true, 'confidence_value' => null],
            'provider' => 'smileid',
            'provider_job_id' => $payload['job_id'] ?? null,
            'provider_status' => $payload['status'] ?? null,
            'details_pending_webhook' => true,
        ];

        if ($idType === self::ID_TYPE_BVN) {
            $entity['bvn'] = $idNumber;
        } elseif (in_array($idType, [self::ID_TYPE_NIN, 'NIN_V2'], true)) {
            $entity['nin'] = $idNumber;
        } elseif ($idType === self::ID_TYPE_DL) {
            $entity['licenseNo'] = $idNumber;
        }

        return $entity;
    }

    // ------------------------------------------------------------------
    // Auth / config helpers (same shape as DojahService::callDojahApi)
    // ------------------------------------------------------------------

    private function getToken(): ?string
    {
        $partnerId = config('services.smileid.partner_id');
        $apiKey = config('services.smileid.api_key');

        if (!$partnerId || !$apiKey) {
            PaymentLogger::error('SmileID credentials missing', []);
            return null;
        }

        try {
            return Cache::remember('smileid:v3:token', now()->addMinutes(50), function () use ($partnerId, $apiKey) {
                $response = Http::withHeaders([
                    'smileid-partner-id' => (string) $partnerId,
                    'smileid-api-key' => (string) $apiKey,
                    'Accept' => 'application/json',
                ])->timeout($this->timeout())->post($this->baseUrl() . '/v3/token');

                $data = $response->json();
                if (!$response->successful() || empty($data['token'])) {
                    PaymentLogger::error('SmileID token request failed', ['response' => $data]);
                    return null;
                }

                return $data['token'];
            });
        } catch (\Throwable $e) {
            Log::error('SmileID token transport error: ' . $e->getMessage());
            return null;
        }
    }

    public function clearCachedToken(): void
    {
        Cache::forget('smileid:v3:token');
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.smileid.base_url', 'https://testapi.smileidentity.com'), '/');
    }

    private function timeout(): int
    {
        return (int) config('services.smileid.timeout', 30);
    }

    private function callbackUrl(): string
    {
        return (string) (config('services.smileid.callback_url')
            ?: rtrim((string) config('app.url'), '/') . '/api/webhook/kyc/smileid');
    }

    private function defaultConsent(): array
    {
        return [
            'granted' => true,
            'granted_at' => now()->toIso8601String(),
            'notice_language' => 'EN',
            'notice_privacy_policy_url' => (string) config(
                'services.smileid.privacy_policy_url',
                rtrim((string) config('app.url'), '/') . '/privacy-policy'
            ),
        ];
    }

    private function normalizeUserDetails(array $userDetails): array
    {
        return array_filter([
            'given_names' => $userDetails['given_names'] ?? null,
            'last_name' => $userDetails['last_name'] ?? null,
            'email' => $userDetails['email'] ?? null,
            'phone_number' => $userDetails['phone_number'] ?? $userDetails['phone'] ?? null,
        ]);
    }

    private function ninIdType(): string
    {
        return (string) (env('SMILEID_NIN_ID_TYPE', self::ID_TYPE_NIN));
    }

    private function makeUserId(): string
    {
        return 'reoncash_' . uniqid('', false);
    }

    private function cleanBase64Image(string $base64Image): string
    {
        return preg_replace('/^data:image\/[a-zA-Z]+;base64,/', '', $base64Image);
    }

    private function splitName(string $first, string $last, string $full): array
    {
        $first = trim($first);
        $last = trim($last);
        $middle = '';

        if (($first === '' || $last === '') && trim($full) !== '') {
            $parts = preg_split('/\s+/', trim($full));
            $first = $first !== '' ? $first : (string) array_shift($parts);
            if ($last === '') {
                $last = count($parts) > 0 ? (string) array_pop($parts) : '';
            }
            $middle = trim(implode(' ', $parts));
        }

        return [$first, $last, $middle];
    }
}
