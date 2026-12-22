<?php

namespace App\Services;

use App\Helpers\PaymentLogger;
use App\Helpers\Utility;
use App\Models\Kyc;
use App\Models\User;
use App\Models\VirtualAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Log;

class SafeHavenApiService
{
    public $baseUrl;
    public $clientId;
    public $privateKey;

    private  $default_account;

    private $callback_url;

    public function __construct()
    {
        $this->baseUrl = config('services.safehaven_api.base_url');
        $this->clientId = config('services.safehaven_api.client_id');
        $this->privateKey = config('services.safehaven_api.private_key');
        $this->default_account = config('services.safehaven_api.default_account');
        $this->callback_url = config('services.safehaven_api.callback_url');
    }

    /**
     * Generate Client Assertion (JWT)
     */

    private function generateClientAssertion(): string
    {
        $now = time();

        $payload = [
            'iss' => config('app.url'),
            'sub' => $this->clientId,
            'aud' => $this->baseUrl,
            'iat' => $now,
            'exp' => $now + 300,
        ];

        $privateKey = file_get_contents(storage_path('keys/privatekey.pem'));

        return JWT::encode($payload, $privateKey, 'RS256');
    }


    /**
     * Get access token
     */
    public function getAccessToken(): ?array
    {
        try {
            $cachedToken = Cache::get('safe_haven_access_token');

            if ($cachedToken && isset($cachedToken['expires_at'])) {
                $expiresAt = Carbon::parse($cachedToken['expires_at']);

                if ($expiresAt->subMinutes(5)->isFuture()) {
                    return $cachedToken;
                }
            }


            $clientAssertion = $this->generateClientAssertion();

            $response = Http::asForm()->post($this->baseUrl . '/oauth2/token', [
                'grant_type' => 'client_credentials',
                'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
              'client_assertion' => $clientAssertion,
                'client_id' => $this->clientId,
            ]);

            if ($response->successful()) {
                $body = $response->json();

                $tokenData = [
                    'access_token' => $body['access_token'],
                    'token_type' => $body['token_type'] ?? 'Bearer',
                    'expires_in' => $body['expires_in'],
                    'expires_at' => now()->addSeconds($body['expires_in']),
                ];

                Cache::put('safe_haven_access_token', $tokenData, now()->addSeconds($body['expires_in']));

                return $tokenData;
            }

            PaymentLogger::error('Failed to obtain SafeHaven access token', [
                'status' => $response->status(),
                'response' => $response->body()
            ]);

            return null;
        } catch (\Exception $e) {
            PaymentLogger::error('Exception while obtaining SafeHaven access token', [
                'message' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Make authenticated request
     */
    public function makeAuthenticatedRequest($method, $endpoint, $data = [])
    {
        $tokenData = $this->getAccessToken();

        if (!is_array($tokenData) || !isset($tokenData['access_token'])) {
            return null;
        }

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $tokenData['access_token'],
                'ClientID' => $this->clientId,
            ])->{strtolower($method)}($this->baseUrl . $endpoint, $data);

            return $response;
        } catch (\Exception $e) {
            PaymentLogger::error('Exception during SafeHaven request', [
                'method' => $method,
                'endpoint' => $endpoint,
                'message' => $e->getMessage()
            ]);
            return null;
        }
    }


    public function makeAuthenticatedRequestInJson($method, $endpoint, $data = [])
    {
        $tokenData = $this->getAccessToken();

        if (!is_array($tokenData) || !isset($tokenData['access_token'])) {
            return null;
        }

        try {
            // Convert method to lowercase
            $method = strtolower($method);

            // Send request as JSON
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $tokenData['access_token'],
                'ClientID'      => $this->clientId,
            ])
                ->acceptJson()
                ->{$method}($this->baseUrl . $endpoint, $data); // Laravel automatically sends JSON for arrays

            return $response;

        } catch (\Exception $e) {
            PaymentLogger::error('Exception during SafeHaven request', [
                'method'   => $method,
                'endpoint' => $endpoint,
                'message'  => $e->getMessage()
            ]);

            return null;
        }
    }


    /**
     * Step 1: Initiate Identity Verification (SafeHaven v2)
     */
    public function initiateIdentityVerification(array $params): ?array
    {
        $data = [
            'type' => $params['type'],
            'number' => $params['number'],
            'debitAccountNumber' => $this->default_account,
        ];

        # BVNUSSD requires OTP
        if ($params['type'] === 'BVNUSSD' && !empty($params['otp'])) {
            $data['otp'] = $params['otp'];
        }

        # vNIN requires verifierId
        if ($params['type'] === 'vNIN') {
            $data['verifierId'] = $params['verifierId'] ?? 'default';
        }

        # CREDITCHECK requires provider
        if ($params['type'] === 'CREDITCHECK') {
            $data['provider'] = $params['provider'] ?? 'creditRegistry';
            $data['async'] = $params['async'] ?? true;
        }

        $response = $this->makeAuthenticatedRequest(
            'POST',
            '/identity/v2',
            $data
        );

        if ($response && $response->successful()) {
            return $response->json();
        }

        PaymentLogger::error('Identity verification failed', [
            'payload' => $data,
            'response' => $response?->body()
        ]);

        return null;
    }

    /**
     * Complete flow: Verify identity and create sub account
     */
    public function initiateAccountCreation(array $customerData, $user): array
    {
        # Trigger OTP to user's registered phone number
        $initiationResponse = $this->initiateIdentityVerification([
            'type'               => $customerData['verification_type'], # BVN or NIN
            'number'             => $customerData['verification_number'],
            'debitAccountNumber' => $this->default_account, # Fixed key name per docs
        ]);


        if (!$initiationResponse || empty($initiationResponse['data']['_id'])) {
            return ['error' => 'Failed to initiate identity verification.'];
        }

        PaymentLogger::log('logged response', ['data' => $initiationResponse]);

         return  $initiationResponse;
    }


    public function completeAccountCreation(array $customerData, $user): ?array
    {
        if ($this->shouldBypassOtp()) {
            return $this->createSubaccountByPass($customerData, $user);
        }

        $identityId = $customerData['identity_id'];
        $otp = $customerData['otp'] ?? null;

        if (!$otp) {
            return ['error' => 'OTP is required to complete verification.'];
        }

        # 2. Validate OTP
        # FIX: Corrected argument order: $sessionId (id), $otp, $type
        $otpResult = $this->validateIdentityVerification(
            $identityId,
            $otp,
            $customerData['verification_type']
        );

        # Check if OTP validation was successful
        if (!$otpResult || !($otpResult['data']['otpVerified'] ?? false)) {
            return ['error' => 'OTP verification failed or incorrect OTP provided.'];
        }

        $identityData   = $otpResult['data'];
        $providerData   = $identityData['providerResponse'] ?? [];

        PaymentLogger::log('Account verification completion response', ['data' => $identityId]);


        # Now that identity is validated, we use the identityId to create the account
        return $this->createSubAccount([
            'identityId'        => $identityId,
            'identityType'      => "vID",
            'identityNumber'    => $identityData['identityNumber'],
            'phoneNumber' => Utility::formatPhone(
                $providerData['phone']
                ?? $providerData['phoneNumber1']
                ?? $user->phone
            ),
            'emailAddress'      => $user->email,
            'externalReference' => Utility::externalReference(),
            'otp'  => $otp,
            'callbackUrl' => $this->callback_url,
        ],$user, $providerData);

    }


    /**
     * Check if the current application is allowed to bypass OTP verification.
     */
    private function shouldBypassOtp(): bool
    {
        $otpBypassApps = ['Fincura'];

        return in_array(config('app.name'), $otpBypassApps);
    }



    /**
     * Step 2: Validate Identity Verification (Endpoint: /identity/v2/validate)
     */
    public function validateIdentityVerification($sessionId, $otp, $verification_type): ?array
    {
        $data = [
            'identityId' => $sessionId,
            'type'       => $verification_type,
            'otp'        => $otp,
        ];

        $response = $this->makeAuthenticatedRequest('POST', '/identity/v2/validate', $data);
        if ($response && $response->successful()) {
            return $response->json();
        }

        PaymentLogger::log('Failed to validate identity verification', [
            'sessionId' => $sessionId,
            'response'  => $response ? $response->body() : 'No response'
        ]);

        return null;
    }


    /**
     * Step 3: Create Sub Account (Permanent Account)
     */

    public function createSubAccount(array $params, $user, $kycdata=null): ?array
    {

        $data = [
            'identityId' => $params['identityId'],
            'emailAddress' => $params['emailAddress'],
            'phoneNumber' => $params['phoneNumber'],
            'externalReference' => $params['externalReference'],
            'identityType' => "vID",


        ];
        $data = array_merge($data, $this->resolveAutoSweepConfig());

        PaymentLogger::log("DATA passed to safehaven", ['data' => $data]);

        $response = $this->makeAuthenticatedRequest('POST', '/accounts/v2/subaccount', $data);
        if ($response && $response->successful()) {
            $responseData =  $response->json();

            PaymentLogger::log('Account generation creation response', ['data' => $responseData]);

            #  Verify  SafeHaven internal statusCode
            if (isset($responseData['statusCode']) && $responseData['statusCode'] !== 200) {
                return [
                    'error' => $responseData['message'] ?? 'Account creation failed'
                ];
            }
            $this->savePermanentVirtualAccount($responseData, $user, $kycdata);
            return $responseData;
        }

        PaymentLogger::error('Failed to create sub account', [
            'params' => $params,
            'response' => $response ? $response->body() : 'No response'
        ]);

        return null;
    }



    public function createSubAccountByPass(array $params, $user): ?array
    {
        $this->validateIdentityVerification($params['identity_id'], null, $params['verification_type']);
        $kycData = $this->LookUpCredentials($user, $params['verification_type'], $params['verification_number'], $params['phone_number']);
        $data = [
            'emailAddress' => $user->email,
            'phoneNumber' => Utility::formatPhone($params['phone_number']),
            'externalReference' => Utility::externalReference(),
            'identityType' => $params['verification_type'],
            'identityNumber' => $params['verification_number'],
            'dateOfBirth'   => $params['dob'],
            'booleanMatch'   => true,
         ];
        $data = array_merge($data, $this->resolveAutoSweepConfig());
        PaymentLogger::log("DATA passed to safehaven via bypassed pyloads", ['data' => $data]);

        $response = $this->makeAuthenticatedRequest('POST', '/accounts/v2/subaccount', $data);
        if ($response && $response->successful()) {
            $responseData =  $response->json();

            PaymentLogger::log('Account generation creation response', ['data' => $responseData]);

            #  Verify  SafeHaven internal statusCode
            if (isset($responseData['statusCode']) && $responseData['statusCode'] !== 200) {
                return [
                    'error' => $responseData['message'] ?? 'Account creation failed'
                ];
            }
            $this->savePermanentVirtualAccount($responseData, $user, $kycData);
            return $responseData;
        }

        PaymentLogger::error('Failed to create sub account', [
            'params' => $params,
            'response' => $response ? $response->body() : 'No response'
        ]);

        return null;
    }



    /**
     * Save virtual account to database
     */


    /**
     * Save virtual account to database
     */
    public function savePermanentVirtualAccount(array $response, $user, array $provider): void
    {
        try {
            $virtualData = $response['data'] ?? null;

            if (!$virtualData) {
               PaymentLogger::error('Missing virtual account data', ['response' => $response]);
                return;
            }


            $userAccount   =     VirtualAccount::updateOrCreate(
                [
                    'user_id'  => $user->id,
                    'provider' => 'safehaven',
                ],
                [
                    'account_number' => $virtualData['accountNumber'] ?? null,
                    'account_name'   => $virtualData['accountName'] ?? null,
                    'bank_name'      => 'Safe Haven MFB',
                    'wallet_id'      => User::getWalletIdByUserId($user->id),
                    'currency'       => $virtualData['currencyCode'] ?? 'NGN',
                    'status'         => $virtualData['status'] ?? null,
                    'account_ref'    => $virtualData['externalReference'] ?? null,
                    'bvn'            => $virtualData['bvn'] ?? null,
                    'raw_response'   => $virtualData,
                ]
            );


            $user->update([
                'first_name'    => $virtualData['subAccountDetails']['firstName'] ?? $user->first_name,
                'last_name'     => $virtualData['subAccountDetails']['lastName'] ?? $user->last_name,
                'account_level' => 'tier_1',
                'kyc_type'    => 'bvn',
                'kyc_status'  => 'verified'
            ]);

            //  KYC payload (Tier 2)
            $kycData = [
                'bvn'          => $virtualData['bvn'] ?? null,
                'nin'          => $provider['nin'] ?? null,
                'dob'          => $provider['dateOfBirth'] ?? $provider['dob'] ?? null,
                'address'      => $provider['residentialAddress'] ?? null,
                'phone_number' => $provider['phoneNumber1'] ?? null,
                'nationality'  => $provider['nationality'] ?? null,
                'middle_name'  => $provider['middleName'] ?? null,
                'tier'         => 'tier_1',
                'status'       => 'approved',
                'reference_id' => $virtualData['externalReference'] ?? null,

                // minimal webhook
                'webhook' => json_encode([
                    'safehaven' => $response['data'],
                    'verification_id' => $provider['verificationId'] ?? null,
                ]),

                'extras' => json_encode($provider),
            ];

            Kyc::updateOrCreate(
                ['user_id' => $user->id],
                $kycData
            );


            PaymentLogger::log('Tier 1 KYC & virtual account saved', [
                'user_id' => $user->id,
                'tier'    => 'tier_1',
            ]);

        } catch (\Throwable $e) {
            PaymentLogger::error('Failed to save virtual account & KYC', [
                'user_id' => $user->id,
                'error'   => $e->getMessage(),
            ]);
        }
    }

    public function getAllBanks(): array
    {
        $response = $this->makeAuthenticatedRequest('GET', "/transfers/banks");

        if ($response && $response->successful()) {
            $responseData = $response->json();

            # Transform data to the simplified structure
            $banks = collect($responseData['data'])->map(function ($bank) {
                return [
                    'name' => $bank['name'] ?? '',
                    'code' => $bank['bankCode'] ?? '',
                    'logo' => $bank['logoImage'] ?? '', # set empty string if null
                ];
            })->toArray();

            return [
                'success' => true,
                'data' => $banks
            ];
        } else {
            $errorData = $response ? $response->json() : ['message' => 'No response received'];

            return [
                'success' => false,
                'error' => $errorData['description'] ?? 'Unknown error occurred',
                'status' => $response ? $response->status() : 500
            ];
        }
    }



    public function getVirtualAccount(string $accountId): array
    {
        #  Build the endpoint dynamically using the account ID
        $endpoint = "/accounts/{$accountId}";

        #  Make authenticated DELETE request
        $response = $this->makeAuthenticatedRequest('GET', $endpoint);

        if ($response && $response->successful()) {
            $responseData = $response->json();
            return [
                'success' => true,
                'data' => $responseData
            ];
        }

        #  Handle errors
        $errorData = $response ? $response->json() : ['description' => 'No response received'];

        return [
            'success' => false,
            'error' => $errorData['description'] ?? 'Unknown error occurred',
            'status' => $response ? $response->status() : 500
        ];
    }


    public function deleteVirtualAccount(string $accountId): array
    {
        #  Build the endpoint dynamically using the account ID
        $endpoint = "/accounts/{$accountId}";

        #  Make authenticated DELETE request
        $response = $this->makeAuthenticatedRequest('GET', $endpoint);

        if ($response && $response->successful()) {
            $responseData = $response->json();


            return [
                'success' => true,
                'data' => $responseData
            ];
        }

        #  Handle errors
        $errorData = $response ? $response->json() : ['description' => 'No response received'];

        return [
            'success' => false,
            'error' => $errorData['description'] ?? 'Unknown error occurred',
            'status' => $response ? $response->status() : 500
        ];
    }


    public function resolveAccountNumber(array $data): array
    {
        $payload = [
            'accountNumber' => $data['account_number'],
            'bankCode' => $data['bank_code']
        ];

        $response = $this->makeAuthenticatedRequest('POST', '/transfers/name-enquiry', $payload);

        if ($response && $response->successful()) {
            $responseData = $response->json();

            return [
                'success' => true,
                'data' => [
                    'account_number' => $responseData['data']['accountNumber'] ?? null,
                    'account_name' => $responseData['data']['accountName'] ?? null,
                    'raw' => $responseData
                ]
            ];
        }

        $errorData = $response ? $response->json() : ['description' => 'No response received'];

        return [
            'success' => false,
            'error' => $errorData['description'] ?? 'Unknown error occurred',
            'status' => $response ? $response->status() : 500
        ];
    }


    /**
     * Step 1: Name Enquiry - MUST be called before transfer..
     *
     * @param string $accountNumber - Beneficiary account number
     * @param string $bankCode - Beneficiary bank code
     * @return array|null
     */
    public function nameEnquiry(string $accountNumber, string $bankCode): ?array
    {
        $data = [
            'accountNumber' => $accountNumber,
            'bankCode' => $bankCode,
        ];

        $response = $this->makeAuthenticatedRequest('POST', '/transfers/name-enquiry', $data);

        if ($response && $response->successful()) {
            $result = $response->json();

            PaymentLogger::log('SafeHaven Name Enquiry successful', [
                'accountNumber' => $accountNumber,
                'bankCode' => $bankCode,
                'accountName' => $result['data']['accountName'] ?? 'N/A',
                'sessionId' => $result['data']['sessionId'] ?? 'N/A'
            ]);

            return $result;
        }

        PaymentLogger::error('SafeHaven Name Enquiry failed', [
            'accountNumber' => $accountNumber,
            'bankCode' => $bankCode,
            'status' => $response ? $response->status() : 'No response',
            'response' => $response ? $response->body() : 'No response'
        ]);

        return null;
    }

    /**
     * Step 2: Execute Transfer
     *
     * @param array $params
     * @return array|null
     */
    public function executeTransfer(array $params): ?array
    {
        $data = [
            'nameEnquiryReference' => $params['session_id'], # sessionId from name enquiry
            'debitAccountNumber' => $params['debit_account_number'],
            'beneficiaryBankCode' => $params['bank_code'],
            'beneficiaryAccountNumber' => $params['account_number'],
            'amount' => (float) $params['amount'],
            'saveBeneficiary' => $params['save_beneficiary'] ?? false,
            'narration' => $params['narration'] ?? '',
            'paymentReference' => $params['payment_reference'] ?? null,
        ];

        $response = $this->makeAuthenticatedRequest('POST', '/transfers', $data);

        if ($response && $response->successful()) {
            return $response->json();
        }

        PaymentLogger::error('SafeHaven Transfer failed', [
            'params' => $params,
            'status' => $response ? $response->status() : 'No response',
            'response' => $response ? $response->body() : 'No response'
        ]);

        return null;
    }


    /**
     * Save virtual account to database
     */
    public function saveVirtualAccount(array $data, $user): void
    {
        try {
            $virtualData = $data;

            if (!$virtualData) {
               PaymentLogger::error('Missing virtual account data.');
                return;
            }

            VirtualAccount::create([
                'account_number' => $virtualData['accountNumber'] ?? null,
                'bank_name' => "Safe Haven MFB",
                'account_name' => $virtualData['accountName'] ?? null,
                'provider' => "safehaven",
                'user_id' => $user->id,
                'wallet_id' => User::getWalletIdByUserId($user->id),
                'raw_data' => $virtualData,
                'account_ref' => $virtualData['externalReference'] ?? null,
                'account_holder_id' => $virtualData['accountHolderId'] ?? null,
                'bvn' => $virtualData['bvn'] ?? null,
            ]);

           PaymentLogger::log('Virtual account saved successfully for user ID ' . $user->id);

        } catch (\Exception $e) {
           PaymentLogger::error('Failed to save virtual account: ' . $e->getMessage(), [
                'user_id' => $user->id,
                'data' => $data
            ]);
        }
    }

    public function updateSubAccount(string $id): array
    {
        $data = $this->resolveAutoSweepConfig();

        $response = $this->makeAuthenticatedRequest(
            'PUT',
            "/accounts/{$id}/subaccount",
            $data
        );

        if ($response && $response->successful()) {

            return [
                'success' => true,
                'data' => $response->json()
            ];
        }

        $errorData = $response ? $response->json() : ['message' => 'No response received'];

        return [
            'success' => false,
            'error' => $errorData['description'] ?? 'Unknown error occurred',
            'status' => $response ? $response->status() : 500
        ];
    }



    public function LookUpCredentials($user, $type, $number, $phone): ?array
    {


        return [
            'bvn'          => $type === 'BVN' ? $number : null,
            'nin'          => $type === 'NIN' ? $number : null,
            'dob'          => $user->date_of_birth,
            'address'      => "Lagos Nigeria",
            'phone_number' => $phone,
            'nationality'  => "Nigerian",
            'middle_name'  => $user->first_name,
            'first_name'   => $user->first_name,
            'last_name'    => $user->last_name,
        ];
    }




    public function resolveAutoSweepConfig(): array
    {
        $appName = config('app.name');

        return [
            'autoSweep' => true,
            'autoSweepDetails' => [
                'schedule' => 'Instant',
                'accountNumber' => $this->default_account,
            ],
        ];
    }



}
