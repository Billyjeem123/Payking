<?php

namespace App\Services;

use App\Exceptions\StroUsdtException;
use App\Helpers\NairaCardLogger;
use App\Helpers\Utility;
use App\Models\DeliveryFee;
use App\Models\NairaCard;
use App\Models\Settings;
use App\Models\TransactionFee;
use App\Models\TransactionLog;
use App\Models\Wallet;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;

class CardService
{
    protected string $publicKey;
    protected string $mode;
    protected string $nairaCardProvider;

    public function __construct()
    {
        $this->publicKey = (string) (config('services.strollwallet.public_key') ?? '');
        $this->mode = (string) (config('services.strollwallet.mode') ?? 'sandbox');
        $this->nairaCardProvider = (string) Settings::get(
            'naira_card_provider',
            config('services.strollwallet.naira_card_provider', 'black')
        );
    }

    public function getNairaCardProvider(): string
    {
        return $this->nairaCardProvider;
    }

    /**
     * Fetch physical/virtual Naira card details from Strowallet.
     *
     * @throws StroUsdtException
     */
    public function viewCard(string $cardId): array
    {
        $payload = [
            'public_key' => $this->publicKey,
            'card_id'    => $cardId,
            'mode'       => $this->mode,
        ];

        $response = app(StroUsdtService::class)->request('get', '/naira_viewcard/', $payload, false);

        if (!($response['success'] ?? false)) {
            throw new StroUsdtException($response['message'] ?? 'Failed to fetch card details', 400, $response);
        }

        $apiData = $response['data'] ?? [];
        $localCard = NairaCard::where('card_id', $cardId)->first();

        return [
            'card_id'         => $cardId,
            'delivery_status' => $localCard?->card_status ?? 'unknown',
            'card_details'    => $apiData,
        ];
    }

    /**
     * Resolve KYC document details for Strowallet Naira Card onboarding.
     */
    public function getUserDocumentDetails($user): array
    {
        $type = $user->kyc->document_type ?? $user->kyc->verification_type ?? null;

        $documentType = match ($type) {
            'national', 'NG-NIN-SLIP', 'National Identification Number Slip' => 'NIN',
            'PASSPORT_ID', 'Passport' => 'Passport',
            default => 'NIN',
        };

        $idNumber = trim((string) ($user->kyc->nin ?? ''))
            ?: trim((string) ($user->kyc->document_number ?? ''))
            ?: trim((string) ($user->kyc->verification_value ?? ''))
            ?: null;

        return [
            'idNumber' => $idNumber,
            'idType'   => $documentType,
        ];
    }

    /**
     * Create Naira Card Customer in Strowallet (idempotent: reuses existing customer_id if already created).
     *
     * @throws StroUsdtException
     */
    public function createNairaCardUser($user, array $address = []): array
    {
        $existing = NairaCard::where('user_id', $user->id)
            ->whereNotNull('customer_id')
            ->first();

        if ($existing && !empty($existing->customer_id)) {
            return $existing->toArray();
        }

        $user->loadMissing('kyc');

        if (!$user->kyc || !$user->kyc->dob) {
            throw new StroUsdtException('Date of birth is required to create a Naira card');
        }

        $document = $this->getUserDocumentDetails($user);
        $ninValue = $document['idNumber'];

        if (empty($ninValue)) {
            throw new StroUsdtException('NIN / identity number is required to create a Naira card');
        }

        $dobCarbon = Carbon::parse($user->kyc->dob);
        $dobForProvider = $dobCarbon->format('Y/m/d');
        $dobForDb = $dobCarbon->format('Y-m-d');

        $stateCode = $this->mapStateToCode($address['state'] ?? $user->state ?? $user->kyc->state ?? null);
        $city = trim((string) ($address['city'] ?? $user->city ?? $user->kyc->city ?? 'Ikeja')) ?: 'Ikeja';
        $line1 = trim((string) ($address['address'] ?? $user->kyc->address ?? $user->address ?? 'Lagos, Nigeria')) ?: 'Lagos, Nigeria';

        $payload = [
            'public_key' => $this->publicKey,
            'firstname'  => $user->first_name,
            'lastname'   => $user->last_name,
            'email'      => $user->email,
            'phone'      => $this->validatePhoneNumber($user->phone),
            'nin'        => $ninValue,
            'dob'        => $dobForProvider,
            'name'       => $user->username ?: $user->email,
            'line1'      => $line1,
            'state'      => $stateCode,
            'city'       => $city,
            'mode'       => $this->mode,
            'provider'   => $this->nairaCardProvider,
        ];

        NairaCardLogger::log('Creating Strowallet Naira Card User', [
            'user_id'  => $user->id,
            'provider' => $this->nairaCardProvider,
            'state'    => $stateCode,
        ]);

        $response = app(StroUsdtService::class)->request('post', '/naira_carduser/', $payload, false);

        if (!($response['success'] ?? false) || empty($response['data']['customer_id'])) {
            NairaCardLogger::error('Strowallet Naira Card User creation failed', [
                'user_id'  => $user->id,
                'response' => $response,
            ]);
            throw new StroUsdtException($response['message'] ?? 'Card user creation failed', 400, $response);
        }

        return NairaCard::updateOrCreate(
            ['user_id' => $user->id],
            [
                'firstname'    => $user->first_name,
                'lastname'     => $user->last_name,
                'email'        => $user->email,
                'phone'        => $user->phone,
                'nin'          => $ninValue,
                'dob'          => $dobForDb,
                'name'         => $user->username ?: $user->email,
                'line'         => $line1,
                'city'         => $city,
                'state'        => $stateCode,
                'customer_id'  => $response['data']['customer_id'],
                'provider'     => $this->nairaCardProvider,
                'status'       => 'created_user',
                'api_response' => $response,
            ]
        )->toArray();
    }

    /**
     * Create Naira Card via Strowallet without holding DB locks across external HTTP calls.
     *
     * @throws StroUsdtException
     */
    public function createNairaCard($user, string $type, string $brand, array $address = [], ?string $number = null): array
    {
        $nairaCard = NairaCard::where('user_id', $user->id)->first();
        if (!$nairaCard || empty($nairaCard->customer_id)) {
            throw new StroUsdtException('Naira card customer profile not found. Please try again.');
        }

        if (!empty($nairaCard->card_id) && in_array(strtolower((string) $nairaCard->status), ['active', 'inactive'], true)) {
            throw new StroUsdtException('You already have an existing Naira card on this account.');
        }

        // 1. Resolve issuance fee + physical delivery fee consistently with getTransactionFees()
        $feeType = $type === 'physical' ? 'physical_card' : 'virtual_card';
        $feeRecord = TransactionFee::where('type', $feeType)->first();
        $issuanceFee = $feeRecord
            ? ((float) $feeRecord->fee > 0 ? (float) $feeRecord->fee : (float) $feeRecord->min)
            : 0.0;

        if ($issuanceFee <= 0) {
            throw new StroUsdtException('Card issuance fee is not configured');
        }

        $deliveryFee = 0.0;
        if ($type === 'physical' && !empty($address['state'])) {
            $deliveryFee = (float) (DeliveryFee::whereRaw('LOWER(state) = ?', [strtolower($address['state'])])->value('amount') ?? 0.0);
        }

        $totalCharge = round($issuanceFee + $deliveryFee, 2);

        // 2. Short local DB transaction: lock wallet, debit, and create pending TransactionLog
        $debitResult = DB::transaction(function () use ($user, $totalCharge, $issuanceFee, $deliveryFee, $type, $brand) {
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();

            if (!$wallet) {
                throw new StroUsdtException('Wallet not found for user');
            }

            if ((float) $wallet->amount < $totalCharge) {
                throw new StroUsdtException('Insufficient NGN balance in wallet');
            }

            $before = (float) $wallet->amount;
            $wallet->decrement('amount', $totalCharge);
            $wallet->refresh();
            $after = (float) $wallet->amount;

            $tx = TransactionLog::create_transaction([
                'user_id'       => $user->id,
                'service_type'  => 'create_naira_card',
                'amount'        => $totalCharge,
                'charges'       => $deliveryFee,
                'amount_before' => $before,
                'amount_after'  => $after,
                'status'        => 'pending',
                'wallet_id'     => $wallet->id,
                'provider'      => 'Strowallet',
                'image'         => Utility::getCardBrandLogo($brand),
                'type'          => 'debit',
                'description'   => "Created {$type} Naira Card ({$brand})",
                'issuance_fee'  => $issuanceFee,
                'delivery_fee'  => $deliveryFee,
            ]);

            return [
                'wallet_id'          => $wallet->id,
                'transaction_log_id' => $tx['transaction_id'],
            ];
        });

        // 3. Call Strowallet outside DB transaction (prevents holding wallet row lock across HTTP I/O)
        $payload = [
            'public_key' => $this->publicKey,
            'customerId' => $nairaCard->customer_id,
            'type'       => $type,
            'brand'      => $brand,
            'mode'       => $this->mode,
            'provider'   => $this->nairaCardProvider,
        ];

        if ($type === 'physical') {
            if (!empty($number)) {
                $payload['number'] = $number;
            }

            $payload['address']  = $address['address'] ?? null;
            $payload['city']     = $address['city'] ?? null;
            $payload['state']    = $address['state'] ?? null;
            $payload['postcode'] = $address['postcode'] ?? null;
            $payload['country']  = $address['country'] ?? 'Nigeria';
            $payload['phone']    = $address['phone'] ?? null;
            $payload['house_no'] = $address['house_no'] ?? null;
            $payload['bus_stop'] = $address['nearest_bus_stop'] ?? null;
        }

        NairaCardLogger::log('Creating Strowallet Naira Card', [
            'user_id'      => $user->id,
            'type'         => $type,
            'brand'        => $brand,
            'provider'     => $this->nairaCardProvider,
            'issuance_fee' => $issuanceFee,
            'delivery_fee' => $deliveryFee,
            'total_charge' => $totalCharge,
        ]);

        try {
            $response = app(StroUsdtService::class)->request('post', '/naira_createcard/', $payload, false);
        } catch (ConnectionException $e) {
            // Ambiguous network timeout: do NOT blindly refund; mark processing for manual reconciliation
            TransactionLog::where('id', $debitResult['transaction_log_id'])->update([
                'status'            => 'processing',
                'provider_response' => ['error' => 'Provider timeout during card creation'],
            ]);
            NairaCardLogger::warning('Strowallet createNairaCard network timeout', [
                'user_id' => $user->id,
                'tx_id'   => $debitResult['transaction_log_id'],
                'error'   => $e->getMessage(),
            ]);
            throw new StroUsdtException('Card creation is currently processing. Please check back shortly.', 504);
        }

        if (!($response['success'] ?? false)) {
            $statusCode = (int) ($response['status_code'] ?? 400);

            if ($statusCode >= 500) {
                // Ambiguous 5xx: do NOT blindly refund
                TransactionLog::where('id', $debitResult['transaction_log_id'])->update([
                    'status'            => 'processing',
                    'provider_response' => $response,
                ]);
                throw new StroUsdtException($response['message'] ?? 'Card creation is being verified. Please check back shortly.', 502, $response);
            }

            // Confirmed 4xx rejection: safely refund wallet atomically
            DB::transaction(function () use ($debitResult, $totalCharge, $response) {
                $txLog = TransactionLog::where('id', $debitResult['transaction_log_id'])->lockForUpdate()->first();
                if ($txLog && $txLog->status === 'pending') {
                    $wallet = Wallet::where('id', $debitResult['wallet_id'])->lockForUpdate()->first();
                    if ($wallet) {
                        $wallet->increment('amount', $totalCharge);
                    }
                    $txLog->update([
                        'status'            => 'failed',
                        'provider_response' => $response,
                    ]);
                }
            });

            throw new StroUsdtException($response['message'] ?? 'Card creation failed', 400, $response);
        }

        $data = $response['data'] ?? [];

        // 4. Finalize local card & TransactionLog atomically
        DB::transaction(function () use ($nairaCard, $data, $payload, $brand, $type, $response, $address, $debitResult) {
            $nairaCard->update([
                'number'           => $payload['number'] ?? null,
                'card_id'          => $data['card_id'] ?? null,
                'brand'            => $data['brand'] ?? $brand,
                'type'             => $data['type'] ?? $type,
                'mask'             => $data['maskedPan'] ?? null,
                'expiration'       => ($data['expiryMonth'] ?? '') . '/' . ($data['expiryYear'] ?? ''),
                'status'           => $data['status'] ?? 'active',
                'provider'         => $this->nairaCardProvider,
                'api_response'     => $response,
                'line'             => $address['address'] ?? $nairaCard->line,
                'city'             => $address['city'] ?? $nairaCard->city,
                'state'            => $address['state'] ?? $nairaCard->state,
                'postcode'         => $address['postcode'] ?? $nairaCard->postcode,
                'phone'            => $address['phone'] ?? $nairaCard->phone,
                'house_no'         => $address['house_no'] ?? $nairaCard->house_no,
                'nearest_bus_stop' => $address['nearest_bus_stop'] ?? $nairaCard->nearest_bus_stop,
            ]);

            TransactionLog::where('id', $debitResult['transaction_log_id'])->update([
                'status'            => 'successful',
                'provider_response' => $response,
            ]);
        });

        return [
            'success' => true,
            'message' => 'Naira Card created successfully',
            'data'    => $data,
        ];
    }

    /**
     * Sandbox helper: generate a simulated physical card PAN (Verve / AfriGo).
     *
     * @throws StroUsdtException
     */
    public function generateSimulatedCard(string $brand): array
    {
        if (strtolower($this->mode) !== 'sandbox') {
            throw new StroUsdtException('Simulated cards can only be generated in sandbox mode.', 403);
        }

        $payload = [
            'public_key' => $this->publicKey,
            'brand'      => $brand,
        ];

        $response = app(StroUsdtService::class)->request('post', '/generateSimulatedCard/', $payload, false);

        if (!($response['success'] ?? false)) {
            throw new StroUsdtException($response['message'] ?? 'Failed to generate simulated card', 400, $response);
        }

        return $response;
    }

    private function validatePhoneNumber(?string $phone): string
    {
        if (!$phone) {
            throw new StroUsdtException('Phone number is required');
        }

        $phone = preg_replace('/\D/', '', $phone);

        if (strlen($phone) === 11 && $phone[0] === '0') {
            return '234' . substr($phone, 1);
        } elseif (strlen($phone) === 10) {
            return '234' . $phone;
        } elseif (strlen($phone) === 13 && str_starts_with($phone, '234')) {
            return $phone;
        } elseif (strlen($phone) >= 13) {
            return $phone;
        }

        throw new StroUsdtException("Invalid phone number format. Phone must be a valid Nigerian number. Received: {$phone}");
    }

    private function mapStateToCode(?string $state): string
    {
        if (!$state) {
            return 'lg';
        }

        $normalized = strtolower(trim(str_ireplace('state', '', $state)));
        if (strlen($normalized) === 2) {
            return $normalized;
        }

        $map = [
            'abia' => 'ab', 'adamawa' => 'ad', 'akwa ibom' => 'ak', 'anambra' => 'an',
            'bauchi' => 'ba', 'bayelsa' => 'by', 'benue' => 'be', 'borno' => 'bo',
            'cross river' => 'cr', 'delta' => 'de', 'ebonyi' => 'eb', 'edo' => 'ed',
            'ekiti' => 'ek', 'enugu' => 'en', 'fct' => 'fc', 'abuja' => 'fc',
            'gombe' => 'go', 'imo' => 'im', 'jigawa' => 'ji', 'kaduna' => 'kd',
            'kano' => 'kn', 'katsina' => 'kt', 'kebbi' => 'ke', 'kogi' => 'ko',
            'kwara' => 'kw', 'lagos' => 'lg', 'nasarawa' => 'na', 'niger' => 'ni',
            'ogun' => 'og', 'ondo' => 'on', 'osun' => 'os', 'oyo' => 'oy',
            'plateau' => 'pl', 'rivers' => 'ri', 'sokoto' => 'so', 'taraba' => 'ta',
            'yobe' => 'yo', 'zamfara' => 'za',
        ];

        return $map[$normalized] ?? 'lg';
    }

    /**
     * Fetch physical/virtual card history from Strowallet.
     *
     * @throws StroUsdtException
     */
    public function viewCardHistory(string $cardId): array
    {
        $payload = [
            'public_key' => $this->publicKey,
            'card_id'    => $cardId,
            'mode'       => $this->mode,
        ];

        $response = app(StroUsdtService::class)->request('get', '/naira_cardhistory/', $payload, false);

        if (!($response['success'] ?? false)) {
            throw new StroUsdtException($response['message'] ?? 'Failed to fetch card history', 400, $response);
        }

        return $response['data'] ?? [];
    }

    /**
     * @throws StroUsdtException
     */
    public function changePin(string $cardId, string $oldPin, string $newPin): array
    {
        $payload = [
            'public_key' => $this->publicKey,
            'card_id'    => $cardId,
            'old_pin'    => $oldPin,
            'new_pin'    => $newPin,
            'mode'       => $this->mode,
        ];

        $response = app(StroUsdtService::class)->request('post', '/naira_changepin/', $payload, false);

        if (!($response['success'] ?? false)) {
            throw new StroUsdtException($response['message'] ?? 'Failed to change PIN', 400, $response);
        }

        return $response['data'] ?? $response;
    }

    /**
     * @throws StroUsdtException
     */
    public function resetPin(string $cardId, string $newPin, ?string $cvv = null): array
    {
        $payload = [
            'public_key' => $this->publicKey,
            'card_id'    => $cardId,
            'new_pin'    => $newPin,
            'mode'       => $this->mode,
            'provider'   => $this->nairaCardProvider,
        ];

        if ($cvv !== null && $cvv !== '') {
            $payload['cvv'] = $cvv;
        }

        $response = app(StroUsdtService::class)->request('put', '/naira_resetPin/', $payload, false);

        if (!($response['success'] ?? false)) {
            throw new StroUsdtException($response['message'] ?? 'Failed to reset PIN', 400, $response);
        }

        return $response['data'] ?? $response;
    }

    /**
     * Enable 2FA / SafeToken for Naira card.
     *
     * @throws StroUsdtException
     */
    public function enable2fa(string $cardId): array
    {
        $payload = [
            'public_key' => $this->publicKey,
            'card_id'    => $cardId,
            'mode'       => $this->mode,
        ];

        $response = app(StroUsdtService::class)->request('post', '/naira_enable2Fa/', $payload, false);

        if (!($response['success'] ?? false)) {
            throw new StroUsdtException($response['message'] ?? 'Failed to enable 2FA', 400, $response);
        }

        return $response['data'] ?? $response;
    }

    /**
     * Create Dispute for Naira card transaction (preserves top-level dispute_id).
     *
     * @throws StroUsdtException
     */
    public function createDispute(string $reason, string $explanation, string $transactionId): array
    {
        $payload = [
            'public_key'    => $this->publicKey,
            'reason'        => $reason,
            'explanation'   => $explanation,
            'transactionId' => $transactionId,
            'mode'          => $this->mode,
        ];

        $response = app(StroUsdtService::class)->request('post', '/naira_CreateDispute/', $payload, false);

        if (!($response['success'] ?? false)) {
            throw new StroUsdtException($response['message'] ?? 'Failed to create dispute', 400, $response);
        }

        return [
            'dispute_id' => $response['dispute_id'] ?? ($response['data']['dispute_id'] ?? null),
            'message'    => $response['message'] ?? 'Dispute created and submitted successfully.',
            'raw'        => $response['data'] ?? $response,
        ];
    }

    /**
     * Update card status (activate/deactivate).
     *
     * @throws StroUsdtException
     */
    public function updateCardStatus(string $cardId, string $status): array
    {
        $payload = [
            'public_key' => $this->publicKey,
            'card_id'    => $cardId,
            'status'     => $status,
            'mode'       => $this->mode,
        ];

        $response = app(StroUsdtService::class)->request('put', '/naira_ChangeStatus/', $payload, false);

        if (!($response['success'] ?? false)) {
            throw new StroUsdtException($response['message'] ?? 'Failed to update card status', 400, $response);
        }

        return $response['data'] ?? $response;
    }

    public function getTransactionFees(string $type = 'physical_card', string $state = 'Lagos'): array
    {
        $fees = TransactionFee::where('type', $type)->first();
        $delivery = DeliveryFee::whereRaw('LOWER(state) = ?', [strtolower($state)])->value('amount') ?? 0.00;

        if (!$fees) {
            throw new \Exception("No transaction fee found for {$type}");
        }

        return [
            'provider'     => $fees->provider,
            'type'         => $fees->type,
            'min_amount'   => $fees->min,
            'max_amount'   => $fees->max,
            'fee'          => $fees->fee,
            'delivery_fee' => (float) $delivery,
        ];
    }
}
