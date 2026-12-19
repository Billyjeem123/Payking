<?php
namespace App\Services;

use App\Models\CryptoProvider;
use App\Models\QuidaxMasterWallet;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;
use Carbon\Carbon;

class QuidaxMasterWalletSyncService
{
    public function __construct(
        private readonly QuidaxService $quidaxService
    ) {}

    public function sync(): int
    {
        $requestUserId = 'me';
        $masterUserId  = 'pbcehjpw';

        if (!is_string($masterUserId) || trim($masterUserId) === '') {
            throw new RuntimeException('Quidax master user ID is missing from configuration.');
        }

        $masterUserId = trim($masterUserId);

        $response = $this->quidaxService->makeApiCall("/users/{$requestUserId}/wallets", [], 'GET');

        if ($response instanceof Response) {
            if ($response->failed()) {
                throw new RuntimeException('Quidax wallet request failed. HTTP status: ' . $response->status());
            }
            $body = $response->json();
        } elseif (is_string($response)) {
            $body = json_decode($response, true);
        } else {
            $body = $response;
        }

        if (!is_array($body) || ($body['success'] ?? false) !== true || !is_array($body['data'] ?? null)) {
            throw new RuntimeException('Quidax wallet API request failed or returned an invalid response.');
        }

        $providerResponse = $body['data'];

        if (($providerResponse['status'] ?? null) !== 'success' || !is_array($providerResponse['data'] ?? null)) {
            throw new RuntimeException('Quidax returned an unsuccessful or invalid wallet response.');
        }

        $wallets = $providerResponse['data'];

        // Validate API response schema and ownership
        foreach ($wallets as $wallet) {
            if (
                !is_array($wallet)
                || !is_string($wallet['id'] ?? null) || trim($wallet['id']) === ''
                || !is_string($wallet['currency'] ?? null) || trim($wallet['currency']) === ''
                || !is_numeric($wallet['balance'] ?? null)
                || !is_array($wallet['user'] ?? null)
                || !is_string($wallet['user']['id'] ?? null)
            ) {
                throw new RuntimeException('Quidax returned a wallet with missing or invalid required fields.');
            }

            if ($wallet['user']['id'] !== $masterUserId) {
                throw new RuntimeException('A returned wallet belongs to an unexpected Quidax user.');
            }
        }

        // 1. Build an allowlist of supported service IDs from config/crypto.php
        $supportedConfigWallets = collect(config('crypto.wallets', []))
            ->keyBy(fn ($item) => strtolower($item['serviceID']));

        $syncedCount = 0;

        DB::transaction(function () use ($wallets, $masterUserId, $supportedConfigWallets, &$syncedCount): void {
            foreach ($wallets as $wallet) {
                $currencySymbol = strtolower(trim($wallet['currency']));
                $depositAddress = $wallet['deposit_address'] ?? null;

                // 2. Always keep full master wallet records updated in QuidaxMasterWallet
                QuidaxMasterWallet::updateOrCreate(
                    [
                        'quidax_wallet_id' => $wallet['id'],
                    ],
                    [
                        'quidax_user_id'      => $masterUserId,
                        'name'                => $wallet['name'] ?? null,
                        'currency'            => $currencySymbol,
                        'balance'             => $wallet['balance'],
                        'locked_balance'      => $wallet['locked'] ?? '0',
                        'staked_balance'      => $wallet['staked'] ?? '0',
                        'converted_balance'   => $wallet['converted_balance'] ?? null,
                        'reference_currency'  => $wallet['reference_currency'] ?? null,
                        'is_crypto'           => $wallet['is_crypto'] ?? false,
                        'blockchain_enabled'  => $wallet['blockchain_enabled'] ?? null,
                        'default_network'     => $wallet['default_network'] ?? null,
                        'networks'            => $wallet['networks'] ?? null,
                        'deposit_address'     => $depositAddress,
                        'destination_tag'     => $wallet['destination_tag'] ?? null,
                        'provider_created_at' => $this->parseTimestamp($wallet['created_at'] ?? null),
                        'provider_updated_at' => $this->parseTimestamp($wallet['updated_at'] ?? null),
                        'raw_payload'          => $wallet,
                    ]
                );

                // 3. Only update crypto_providers IF it exists in config/crypto.php AND has an address
                if ($supportedConfigWallets->has($currencySymbol) && !empty($depositAddress)) {
                    $configItem = $supportedConfigWallets->get($currencySymbol);

                    CryptoProvider::updateOrCreate(
                        [
                            'service_id' => $currencySymbol,
                        ],
                        [
                            'wallet_address' => $depositAddress,
                            // Preserve rates/fees if record already exists, or set defaults on insert
                            'minimum_amount' => 5.0,
                        ]
                    );

                    $syncedCount++;
                }
            }
        });

        return $syncedCount;
    }

    private function parseTimestamp(mixed $value): ?Carbon
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
