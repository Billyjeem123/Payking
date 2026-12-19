<?php

namespace App\Http\Resources;

use App\Models\Settings;
use App\Models\TransactionLog;
use App\Models\UsdtTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserTransactionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        // Check which model type this is
        if ($this->resource instanceof TransactionLog) {
            return $this->formatTransactionLog();
        }

        if ($this->resource instanceof UsdtTransaction) {
            return $this->formatUsdtTransaction();
        }

        return [];
    }

    /**
     * Production-ready number formatter.
     * Formats values dynamically, trimming unneeded trailing zeroes
     * while retaining clean currency precision (e.g. NGN -> 2 decimals, Crypto -> up to 8 decimals).
     */
    private function formatDecimal(mixed $value, int $decimals = 2): string
    {
        $formatted = number_format((float) ($value ?? 0), $decimals, '.', '');

        if (str_contains($formatted, '.')) {
            $formatted = rtrim(rtrim($formatted, '0'), '.');
        }

        return $formatted === '' ? '0' : $formatted;
    }

    protected function formatTransactionLog(): array
    {
        $payload = $this->decodeJson($this->payload);
        $providerResponse = $this->decodeJson($this->provider_response);
        $serviceType = strtolower($this->service_type ?? '');
        $currency = strtolower($this->currency ?? 'ngn');
        $provider = strtolower($this->provider ?? '');

        $isVirtualFunding = in_array(strtolower($this->category ?? ''), [
            'virtual_card_withdrawal'
        ]);

        $rawTotal = $isVirtualFunding
            ? ((float)$this->amount - (float)$this->charges)
            : ((float)$this->amount + (float)$this->charges);

        // Determine formatting precision rules based on Currency
        $decimals = ($currency === 'ngn') ? 2 : 8;

        $formattedAmount  = $this->formatDecimal($this->amount, $decimals);
        $formattedCharges = $this->formatDecimal($this->charges, $decimals);
        $formattedBefore  = $this->formatDecimal($this->amount_before, $decimals);
        $formattedAfter   = $this->formatDecimal($this->amount_after, $decimals);
        $formattedTotal   = $this->formatDecimal($rawTotal, $decimals);

        return [
            'type' => 'Transaction',
            'source' => 'transaction_log',
            'id' => $this->id,
            'attributes' => [
                'user_id' => $this->user_id,
                'reference' => $this->transaction_reference,
                'service_type' => $this->service_type,
                'amount' => $formattedAmount,
                'charges' => $formattedCharges,
                'amount_before' => $formattedBefore,
                'amount_after' => $formattedAfter,
                'total' => $formattedTotal,
                'payload' => match ($serviceType) {
                    'electricity' => $this->formatElectricityPayload($payload),
                    'betting-payment' => $payload,
                    'international_airtime' => $this->formatInternationalAirtimePayload($payload),
                    default => null,
                },
                'provider_response' => match ($serviceType) {
                    'electricity' => $this->formatElectricityProviderResponse($providerResponse),
                    'waec' => $this->formatWaecProviderResponse($providerResponse),
                    'external_bank_transfer' => $this->formatTransferResponse($providerResponse),
                    'external_bank_deposit' => $this->formatDepositResponse($providerResponse),
                    'giftcard' => $this->formatGiftCardResponse($providerResponse),
                    default => null,
                },
                'status' => $this->status,
                'image' => $this->image ?? "",
                'provider' => $this->provider,
                'channel' => $this->channel,
                'currency' => strtoupper($this->currency),
                'type' => $this->type,
                'description' => $this->description,
                'created_at' => $this->created_at,
                'updated_at' => $this->updated_at,
            ],
        ];
    }

    protected function formatUsdtTransaction(): array
    {
        $amount = (float)($this->amount ?? 0);
        $fees = (float)($this->fees ?? 0);
        $amountBefore = (float)($this->amount_before ?? 0);
        $amountAfter = (float)($this->amount_after ?? 0);
        $total = $amount + $fees;

        return [
            'type' => 'Transaction',
            'source' => 'usdt_transaction',
            'id' => $this->id,
            'attributes' => [
                'user_id' => $this->usdtWallet->user_id ?? null,
                'reference' => $this->reference,
                'service_type' => 'USDT_Wallet',
                'amount' => $this->formatDecimal($amount, 8),
                'charges' => $this->formatDecimal($fees, 8),
                'amount_after' => $this->formatDecimal($amountAfter, 8),
                'amount_before' => $this->formatDecimal($amountBefore, 8),
                'total' => $this->formatDecimal($total, 8),
                'payload' => [
                    'hash' => $this->hash,
                    'chain' => $this->chain,
                    'action' => $this->action,
                    'confirmations' => $this->confirmations,
                ],
                'provider_response' => null,
                'status' => 'completed',
                'image' => "",
                'provider' => 'USDT',
                'channel' => $this->channel,
                'currency' => 'USDT',
                'type' => $this->type,
                'description' => $this->description,
                'created_at' => $this->created_at,
                'updated_at' => $this->updated_at,
            ],
        ];
    }

    private function decodeJson($data)
    {
        if (is_string($data)) {
            $decoded = json_decode($data, true);
            return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
        }
        return $data;
    }

    private function formatElectricityPayload(?array $payload): ?array
    {
        if (!$payload) return null;

        return [
            'electricity_type' => $payload['electricity_type'] ?? null,
            'meter_number' => $payload['meter_number'] ?? null,
            'amount' => isset($payload['amount']) ? $this->formatDecimal($payload['amount'], 2) : null,
        ];
    }

    private function formatInternationalAirtimePayload(?array $payload): ?array
    {
        if (!$payload) return null;

        return [
            'phone_number' => $payload['phone_number'] ?? null,
            'description' => $payload['description'] ?? null,
        ];
    }

    private function formatElectricityProviderResponse(?array $response): ?array
    {
        if (!$response) return null;

        // Handle payload nesting whether root, 'transaction', or 'data' is passed
        $tx = $response['data'] ?? $response['transaction'] ?? $response;
        $metadata = $tx['metadata'] ?? [];
        $timestamps = $tx['timestamps'] ?? [];

        $provider = Settings::get("bill_provider");

        // Default values
        $units = null;
        $token = null;

        // =========================
        // 9PSB FORMAT
        // =========================
        if ($provider === "9psb") {
            $data = $response['data'] ?? [];

            $units = !empty($data['otherField'])
                ? str_replace('Units:', '', $data['otherField'])
                : null;

            $token = !empty($data['token'])
                ? str_replace('Token:', '', $data['token'])
                : null;
        }
        // =========================
        // SUGO AFRICA FORMAT
        // =========================
        elseif ($provider === "sugo_africa") {
            $token = $metadata['electricity_token'] ?? null;
            $units = $metadata['electricity_units'] ?? null;
        }
        // =========================
        // DEFAULT PROVIDERS
        // =========================
        else {
            $token = $response['token']
                ?? ($response['purchased_code'] ?? null);

            $units = $response['units'] ?? null;
        }

        return [
            'product_name'     => $metadata['disco'] ?? ($response['content']['transactions']['product_name'] ?? null),
            'unique_element'   => $metadata['meter_number'] ?? ($response['content']['transactions']['unique_element'] ?? null),
            'type'             => $metadata['meter_type'] ?? ($response['content']['transactions']['type'] ?? null),
            'email'            => $response['content']['transactions']['email'] ?? null,
            'purchased_code'   => $token,
            'phone'            => $response['content']['transactions']['phone'] ?? null,
            'CustomerAddress'  => $metadata['address'] ?? ($response['customerAddress'] ?? null),
            'customerName'     => $metadata['customer_name'] ?? ($response['customerName'] ?? null),

            'token'            => $token,
            'units'            => $units,

            'ReceiptNumber'    => $tx['reference'] ?? ($response['ReceiptNumber'] ?? null),
            'transaction_date' => $timestamps['completed_at'] ?? ($response['transaction_date'] ?? now()),
        ];
    }

    private function formatWaecProviderResponse(array $providerResponse): array
    {
        $transaction = $providerResponse['content']['transactions'] ?? [];

        return [
            'product' => $transaction['product_name'] ?? 'WAEC Result Checker PIN',
            'unit_price' => isset($transaction['unit_price']) ? $this->formatDecimal($transaction['unit_price'], 2) : null,
            'quantity' => $transaction['quantity'] ?? null,
            'total_amount' => isset($transaction['total_amount']) ? $this->formatDecimal($transaction['total_amount'], 2) : null,
            'status' => $transaction['status'] ?? null,
            'transaction_date' => $providerResponse['transaction_date'] ?? null,
            'cards' => $providerResponse['cards'] ?? null,
        ];
    }

    private function formatTransferResponse(mixed $providerResponse): array
    {
        $provider = Settings::get("preferred_provider");

        if ($provider === "safehaven") {
            return [
                "accountName" => $providerResponse['accountName'] ?? null,
                "senderName"  => $providerResponse['senderName'] ?? null,
                "sessionId"   => $providerResponse['safehaven_response']['data']['sessionId'] ?? null
            ];
        }

        return [];
    }

    private function formatDepositResponse(mixed $providerResponse): array
    {
        $provider = Settings::get("preferred_provider");

        if ($provider === "safehaven") {
            $innerData = $providerResponse['data']['data'] ?? [];

            return [
                "accountName"   => $innerData['creditAccountName'] ?? null,
                "accountNumber" => $innerData['creditAccountNumber'] ?? null,
                "senderName"    => $innerData['debitAccountName'] ?? null,
                "senderNumber"  => $innerData['debitAccountNumber'] ?? null,
                "sessionId"     => $innerData['sessionId'] ?? null,
                "amount"        => $this->formatDecimal($innerData['amount'] ?? 0, 2),
                "status"        => $innerData['status'] ?? 'unknown'
            ];
        }

        return [];
    }

    private function formatGiftCardResponse(mixed $providerResponse): ?array
    {
        if (!is_array($providerResponse) || empty($providerResponse)) {
            return null;
        }

        $details = $providerResponse['giftcard_details']['data']
            ?? $providerResponse['giftcard_details']
            ?? $providerResponse['data']
            ?? $providerResponse;

        $metadata = $details['metadata'] ?? $providerResponse['metadata'] ?? [];

        $codes = collect($details['gift_card_codes'] ?? $providerResponse['gift_card_codes'] ?? [])
            ->map(fn ($c) => [
                'card_number'     => $c['cardNumber'] ?? $c['card_number'] ?? $c['code'] ?? null,
                'pin'             => $c['pinCode'] ?? $c['pin_code'] ?? $c['pin'] ?? null,
            ])
            ->filter(fn ($c) => $c['card_number'] || $c['pin'])
            ->values()
            ->all();

        return [
            'brand'            => $metadata['brand'] ?? null,
            'face_value'       => isset($metadata['amount']) ? $this->formatDecimal($metadata['amount'], 2) : null,
            'face_currency'    => $metadata['currency'] ?? null,
            'quantity'         => $metadata['quantity'] ?? null,
            'status'           => $details['status']['value'] ?? ($providerResponse['status']['value'] ?? null),
            'failure_reason'   => $details['failure_reason'] ?? ($providerResponse['failure_reason'] ?? null),
            'transaction_date' => $details['timestamps']['completed_at']
                ?? ($providerResponse['timestamps']['completed_at'] ?? null),
            'codes'            => $codes,
        ];
    }
}
