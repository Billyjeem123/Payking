<?php

namespace App\Services;

use App\Helpers\KycLogger;
use App\Helpers\PaymentLogger;
use App\Helpers\Utility;
use App\Models\User;
use App\Models\VirtualAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class KoraPayService
{
    public $baseUrl;
    public $secretKey;
    private $callbackUrl;
    /**
     * @var \Illuminate\Config\Repository|\Illuminate\Contracts\Foundation\Application|\Illuminate\Foundation\Application|mixed|object|null
     */
    private mixed $publicKey;

    public function __construct()
    {
        $this->baseUrl = config('services.korapay.base_url', 'https://api.korapay.com/merchant/api/v1');
        $this->secretKey = config('services.korapay.secret_key');
        $this->callbackUrl = config('services.korapay.callback_url');
        $this->publicKey = config('services.korapay.public_key');
    }

    /**
     * Core wrapper to execute authenticated JSON calls directly to Korapay
     */
    public function makeAuthenticatedRequest(string $method, string $endpoint, array $data = [])
    {
        try {
            $method = strtolower($method);
            $url = rtrim($this->baseUrl, '/') . '/' . ltrim($endpoint, '/');


            $response = Http::withToken($this->publicKey)
                ->acceptJson()
                ->{$method}($url, $data);

            return $response;
        } catch (\Exception $e) {
            PaymentLogger::error('Exception during Korapay request', [
                'method' => $method,
                'endpoint' => $endpoint,
                'message' => $e->getMessage()
            ]);
            return null;
        }
    }



    public function makeAuthenticatedRequestViaSecretKey(string $method, string $endpoint, array $data = [])
    {
        try {
            $method = strtolower($method);
            $url = rtrim($this->baseUrl, '/') . '/' . ltrim($endpoint, '/');


            $response = Http::withToken($this->secretKey)
                ->acceptJson()
                ->{$method}($url, $data);

            return $response;
        } catch (\Exception $e) {
            PaymentLogger::error('Exception during Korapay request', [
                'method' => $method,
                'endpoint' => $endpoint,
                'message' => $e->getMessage()
            ]);
            return null;
        }
    }


    /**
     * Retrieve list of banks supported by Korapay
     */
    public function getAllBanks(): array
    {
        $response = $this->makeAuthenticatedRequest('GET', '/misc/banks');

        if ($response && $response->successful()) {
            $responseData = $response->json();

            $banks = collect($responseData['data'] ?? [])->map(function ($bank) {
                return [
                    'name' => $bank['name'] ?? '',
                    'code' => $bank['code'] ?? '',
                    'logo' => '',
                ];
            })->toArray();
            return [
                'success' => true,
                'data' => $banks
            ];
        }

        $errorData = $response ? $response->json() : ['message' => 'No response received'];

        return [
            'success' => false,
            'error' => $errorData['message'] ?? 'Unknown error occurred',
            'status' => $response ? $response->status() : 500
        ];
    }

    /**
     * Look up details on an NGN Virtual Account using its reference
     */
    public function getVirtualAccount(string $accountReference): array
    {
        $response = $this->makeAuthenticatedRequest('GET', "/virtual-bank-account/{$accountReference}");

        if ($response && $response->successful()) {
            return [
                'success' => true,
                'data' => $response->json()
            ];
        }

        $errorData = $response ? $response->json() : ['message' => 'No response received'];

        return [
            'success' => false,
            'error' => $errorData['message'] ?? 'Unknown error occurred',
            'status' => $response ? $response->status() : 500
        ];
    }


    /**
     * Verify bank details before processing payouts (Bank Resolution)
     */
    public function resolveAccountNumber(array $data): array
    {
        $payload = [
            'account' => $data['account_number'],
            'bank' => $data['bank_code']
        ];

        $response = $this->makeAuthenticatedRequest('POST', '/misc/banks/resolve', $payload);
        if ($response && $response->successful()) {
            $responseData = $response->json();

            return [
                'success' => true,
                'data' => [
                    'account_number' => $responseData['data']['account_number'] ?? null,
                    'account_name' => $responseData['data']['account_name'] ?? null,
                    'raw' => $responseData
                ]
            ];
        }

        $errorData = $response ? $response->json() : ['message' => 'No response received'];

        return [
            'success' => false,
            'error' => $errorData['message'] ?? 'Unknown error occurred',
            'status' => $response ? $response->status() : 500
        ];
    }


    public function createVirtualAccount(array $data, $user)
    {
        try {
            $requestData = [
                'account_name' => $data['account_name'],
                'account_reference' => $data['account_reference'],
                'permanent' => filter_var($data['permanent'] ?? true, FILTER_VALIDATE_BOOLEAN),
                "bank_code" => $data['bank_code'],
                'customer' => [
                    'name' => $data['customer']['name'] ?? $user->first_name . ' ' . $user->last_name,
                    'email' => $data['customer']['email'] ?? $user->email,
                ],
                'kyc' => [
                    'bvn' => isset($data['kyc']['bvn']) ? (string)$data['kyc']['bvn'] : null
                ]
            ];
            $response = $this->makeAuthenticatedRequestViaSecretKey('POST', '/virtual-bank-account', $requestData);
            if ($response && $response->successful()) {
                $responseData = $response->json();
                KycLogger::log('Korapay virtual account creation successful', [$responseData]);
                if (($responseData['status'] ?? false) === true && !empty($responseData['data'])) {
                    $this->saveVirtualAccount($responseData, $user, $requestData['kyc']['bvn'] ?? null);

                    return ['success' => true, 'data' => $responseData['data']];
                }
            }

            // Gather descriptive feedback context from Korapay if execution stalls
            $errorData = $response ? $response->json() : ['message' => 'No gateway response received'];

            KycLogger::error('Korapay failed to create virtual account', [
                'user_id' => $user->id,
                'error' => $errorData
            ]);

            throw new \Exception($errorData['message'] ?? 'Korapay virtual account generation failed.');

        } catch (\Exception $e) {
            KycLogger::error('Exception inside Korapay API execution funnel', [
                'message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }


    /**
     * Save virtual account to database
     */

    /**
     * Save virtual account to database
     */
    public function saveVirtualAccount(array $data, $user, ?string $bvn = null): void
    {
        try {
            $virtualData = $data['data'] ?? null;

            if (!$virtualData) {
                KycLogger::error('Missing virtual account data array inside Korapay payload.');
                return;
            }

            VirtualAccount::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'provider' => 'korapay',
                ],
                [
                    'account_number' => $virtualData['account_number'] ?? null,
                    'bank_name' => $virtualData['bank_name'] ?? 'Unknown Bank',
                    'account_name' => $virtualData['account_name'] ?? null,
                    'wallet_id' => User::getWalletIdByUserId($user->id),
                    'raw_response' => $virtualData,
                    'account_ref' => $virtualData['account_reference'] ?? null,
                    'account_holder_id' => $virtualData['bank_code'] ?? null,
                    'bvn' => $bvn, // Uses the explicitly passed string now!
                ]
            );

            KycLogger::log('Korapay Virtual account saved successfully for user ID ' . $user->id);

        } catch (\Exception $e) {
            KycLogger::error('Failed to save Korapay virtual account records: ' . $e->getMessage(), [
                'user_id' => $user->id,
                'data' => $data
            ]);
        }
    }

    /**
     * Execute a transfer out (Payout / Disbursement) via Korapay
     *
     * @param array $data Raw payload structured for the Korapay disburse schema
     * @param mixed $user The system user model initiating the withdrawal request
     * @return array
     * @throws \Exception
     */
    public function executeTransfer(array $data, $user): array
    {
        try {
            // Construct the payload strictly mapping Korapay's payout structure
            $requestData = [
                'reference' => Utility::txRef("BKTRF", "system", false),
                'destination' => [
                    'type' => 'bank_account',
                    'amount' => filter_var($data['amount'], FILTER_VALIDATE_FLOAT),
                    'currency' => $data['currency'] ?? 'NGN',
                    'narration' => $data['narration'] ?? 'Wallet Withdrawal',
                    'bank_account' => [
                        'bank' => (string)($data['destination']['bank_code'] ?? $data['bank_code']),
                        'account' => (string)($data['destination']['account_number'] ?? $data['account_number']),
                    ],

                    'customer' => [
                        'name' => $data['destination']['customer']['name'] ?? $user->first_name . ' ' . $user->last_name,
                        'email' => $data['destination']['customer']['email'] ?? $user->email,
                    ]
                ]
            ];

            $response = $this->makeAuthenticatedRequest('POST', '/transactions/disburse', $requestData);

            if ($response && $response->successful()) {
                $responseData = $response->json();

                PaymentLogger::log('Korapay outbound disbursement request successful', [$responseData]);

                // Korapay returns a status true flag if the request payload was valid
                if (($responseData['status'] ?? false) === true && !empty($responseData['data'])) {

                    // Return data block (this status will typically be "processing" or "pending")
                    return [
                        'success' => true,
                        'data' => $responseData['data']
                    ];
                }
            }

            // Handle structural or validation errors thrown by the core gateway
            $errorData = $response ? $response->json() : ['message' => 'No gateway response received during disbursement processing'];

            PaymentLogger::error('Korapay failed to execute payout transfer out', [
                'user_id' => $user->id,
                'error' => $errorData
            ]);

            throw new \Exception($errorData['message'] ?? 'Korapay outbound disbursement execution failed.');

        } catch (\Exception $e) {
            PaymentLogger::error('Exception inside Korapay transfer out execution pipeline', [
                'message' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

}
