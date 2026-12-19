<?php

namespace App\Services\Bridge;

use App\Exceptions\BridgeException;
use App\Models\Bridge\BridgeAccount;
use App\Models\Bridge\BridgeCustomer;
use App\Models\Bridge\BridgeOperation;
use App\Models\Bridge\BridgePayout;
use App\Models\Bridge\BridgeQuote;
use App\Services\Ledger\LedgerService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class BridgeService
{
    private const CALLBACK_TTL_SECONDS = 86400;

    public function __construct(private BridgeClient $client, private BridgeAccess $access)
    {
    }

    public function customerPath(BridgeCustomer $customer): string
    {
        if (!$customer->provider_id) {
            throw new BridgeException('BRIDGE_ONBOARDING_REQUIRED', 'Start and complete Bridge onboarding first.', 403);
        }
        return '/customers/'.$this->client->segment($customer->provider_id);
    }

    public function syncCustomer(BridgeCustomer $customer): BridgeCustomer
    {
        if (!$customer->provider_id && !empty(($customer->data ?? [])['customer_id'])) {
            $customer->update(['provider_id' => $customer->data['customer_id']]);
        }
        if (!$customer->provider_id) {
            if ($customer->kyc_link_id) {
                throw new BridgeException('BRIDGE_LEGACY_KYC_LINK', 'This account has a legacy KYC link without a Bridge customer ID. Restart onboarding to create a current Bridge customer.', 409);
            }
            return $customer;
        }
        $data = $this->client->request('GET', $this->customerPath($customer));
        if (($data['id'] ?? null) !== $customer->provider_id) {
            throw new BridgeException('BRIDGE_RESOURCE_MISMATCH', 'Provider customer did not match.', 502, true);
        }
        $stage = ($data['status'] ?? null) === 'active' ? 'complete' : (data_get($customer->data, 'onboarding_stage') ?? 'kyc');
        $customer->update(['status' => $data['status'] ?? 'unknown',
            'data' => array_merge($data, ['onboarding_stage' => $stage]), 'synced_at' => now()]);
        return $customer;
    }

    public function account(BridgeCustomer $customer, int $id, string $kind): BridgeAccount
    {
        $account = BridgeAccount::where('bridge_customer_id', $customer->id)->where('kind', $kind)->whereKey($id)->firstOrFail();
        if ($account->deleted_at) {
            throw new BridgeException('BRIDGE_ACCOUNT_DELETED', 'This '.($kind === 'beneficiary' ? 'beneficiary' : 'account').' has been deleted.');
        }
        return $account;
    }

    /**
     * Deletes a beneficiary at Bridge (a soft delete there) and hides it locally. The row is kept
     * because quotes and payouts reference it. Refused while a payout to it is still in flight.
     */
    public function deleteBeneficiary(BridgeCustomer $customer, BridgeAccount $account): void
    {
        if ($account->deleted_at) {
            return;
        }
        $inFlight = BridgePayout::whereIn('quote_id', BridgeQuote::where('beneficiary_id', $account->id)->select('id'))
            ->whereNotIn('status', ['processed', 'failed', 'canceled', 'refunded'])->exists();
        if ($inFlight) {
            throw new BridgeException('BRIDGE_BENEFICIARY_IN_USE', 'A payout to this beneficiary is still in progress. Try again once it completes.', 409);
        }
        try {
            $this->client->request('DELETE', $this->customerPath($customer).'/external_accounts/'.$this->client->segment($account->provider_id));
        } catch (BridgeException $exception) {
            // Already deleted at Bridge: finish the local delete.
            if ($exception->errorCode !== 'BRIDGE_HTTP_404') {
                throw $exception;
            }
        }
        // Free the resource key and fingerprint so the same bank details can be added again later.
        $account->update(['deleted_at' => now(), 'active' => false, 'resource_key' => 'deleted:'.$account->id, 'fingerprint' => null]);
    }

    /**
     * Identifies the bank account behind a beneficiary request: routing + account number (USD),
     * sort code + account number (GBP) or IBAN (EUR). Keyed with the app key so stored values
     * can't be brute-forced back into account numbers.
     */
    public static function beneficiaryFingerprint(array $payload): string
    {
        $currency = strtolower((string) ($payload['currency'] ?? ''));
        $clean = fn ($value) => strtoupper(preg_replace('/\s+/', '', (string) $value));
        $parts = match ($currency) {
            'eur' => [$clean(data_get($payload, 'iban.account_number'))],
            'gbp' => [$clean(data_get($payload, 'account.sort_code')), $clean(data_get($payload, 'account.account_number'))],
            default => [$clean(data_get($payload, 'account.routing_number')), $clean(data_get($payload, 'account.account_number'))],
        };
        return hash_hmac('sha256', 'bridge-beneficiary|'.$currency.'|'.implode('|', $parts), (string) config('app.key'));
    }

    public function syncAccount(BridgeCustomer $customer, BridgeAccount $account): BridgeAccount
    {
        $collection = ['wallet' => 'wallets', 'virtual_account' => 'virtual_accounts', 'beneficiary' => 'external_accounts'][$account->kind];
        $data = $this->client->request('GET', $this->customerPath($customer).'/'.$collection.'/'.$this->client->segment($account->provider_id));
        if (($data['id'] ?? null) !== $account->provider_id || (isset($data['customer_id']) && $data['customer_id'] !== $customer->provider_id)) {
            throw new BridgeException('BRIDGE_RESOURCE_MISMATCH', 'Provider account did not match.', 502, true);
        }
        $account->update(['data' => $data, 'active' => $data['active'] ?? !in_array($data['status'] ?? '', ['deactivated', 'disabled', 'deleted'], true), 'synced_at' => now()]);
        return $account;
    }

    public function execute(BridgeOperation $operation): array
    {
        $customer = BridgeCustomer::findOrFail($operation->bridge_customer_id);
        if ($customer->environment !== config('bridge.environment')) {
            throw new BridgeException('BRIDGE_ENVIRONMENT_MISMATCH', 'Operation belongs to another environment.', 503, true);
        }
        $this->access->user($customer->user);
        if ($operation->type === 'onboarding') {
            $this->access->feature('onboarding');
            if ($customer->provider_id) {
                $customer = $this->syncCustomer($customer);
                $query = ['redirect_uri' => $this->kycRedirectUri()];
                $result = $this->client->request('GET', $this->customerPath($customer).'/kyc_link', $query);
                $kycLink = $result['url'] ?? data_get($result, 'data.url');
                if (!$kycLink) {
                    throw new BridgeException('BRIDGE_INVALID_RESPONSE', 'Bridge did not return a hosted KYC link.', 502, true);
                }
                return ['customer_id' => $customer->id, 'provider_id' => $customer->provider_id,
                    'stage' => 'kyc', 'kyc_link' => $kycLink, 'customer_status' => $customer->status];
            }

            $signedAgreementId = $operation->payload['signed_agreement_id'] ?? null;
            if (!$signedAgreementId) {
                // The terms link always returns to our callback, which creates the customer and
                // forwards the browser to hosted KYC. A fresh callback token is issued on every call.
                $savedLink = data_get($customer->data, 'onboarding_stage') === 'awaiting_terms'
                    ? data_get($customer->data, 'tos_link') : null;
                if ($savedLink) {
                    $savedLink = $this->withQueryParameter($savedLink, 'redirect_uri', $this->termsRedirectUri($customer));
                    return ['customer_id' => $customer->id, 'stage' => 'awaiting_terms', 'tos_link' => $savedLink];
                }
                $frozen = $this->freezeRequest($operation, '/customers/tos_links', []);
                $response = $this->client->request('POST', $frozen['path'], $frozen['body'], $operation->provider_key);
                $tosLink = $response['url'] ?? data_get($response, 'data.url');
                if (!$tosLink) {
                    throw new BridgeException('BRIDGE_INVALID_RESPONSE', 'Bridge did not return a hosted terms link.', 502, true);
                }
                $tosLink = $this->withQueryParameter($tosLink, 'redirect_uri', $this->termsRedirectUri($customer));
                $customerData = Arr::except($customer->data ?? [], ['kyc_link', 'kyc_status', 'tos_status', 'tos_link']);
                $customerData['onboarding_stage'] = 'awaiting_terms';
                $customerData['tos_link'] = $tosLink;
                $customer->update(['status' => 'awaiting_terms', 'data' => $customerData, 'synced_at' => now()]);
                return ['customer_id' => $customer->id, 'stage' => 'awaiting_terms', 'tos_link' => $tosLink];
            }

            $user = $customer->user;
            $enabledRoutes = array_filter(config('bridge.routes'), fn ($route) => $route['enabled']);
            $body = [
                'type' => 'individual',
                'first_name' => trim((string) $user->first_name),
                'last_name' => trim((string) $user->last_name),
                'email' => trim((string) $user->email),
                'signed_agreement_id' => $signedAgreementId,
                'endorsements' => array_values(array_unique(array_merge(['base'], array_column($enabledRoutes, 'endorsement')))),
                'client_reference_id' => (string) $customer->id,
            ];
            $frozen = $this->freezeRequest($operation, '/customers', $body);
            $created = $this->client->request('POST', $frozen['path'], $frozen['body'], $operation->provider_key);
            $providerId = $created['id'] ?? data_get($created, 'data.id');
            if (!$providerId) {
                throw new BridgeException('BRIDGE_INVALID_RESPONSE', 'Bridge did not return a customer ID.', 502, true);
            }
            $customer->update(['provider_id' => $providerId, 'kyc_link_id' => null,
                'status' => $created['status'] ?? data_get($created, 'data.status', 'not_started'),
                'data' => $created, 'synced_at' => now()]);

            $query = ['redirect_uri' => $this->kycRedirectUri()];
            $kyc = $this->client->request('GET', $this->customerPath($customer).'/kyc_link', $query);
            $kycLink = $kyc['url'] ?? data_get($kyc, 'data.url');
            if (!$kycLink) {
                throw new BridgeException('BRIDGE_INVALID_RESPONSE', 'Bridge did not return a hosted KYC link.', 502, true);
            }
            $customerData = array_merge(Arr::except($customer->data ?? [], ['tos_link']), ['onboarding_stage' => 'kyc']);
            $customer->update(['data' => $customerData, 'synced_at' => now()]);

            return ['customer_id' => $customer->id, 'provider_id' => $providerId,
                'stage' => 'kyc', 'kyc_link' => $kycLink, 'customer_status' => $customer->status];
        }
        if ($operation->type === 'payout') {
            return $this->submitPayout($customer, $operation);
        }
        $this->syncCustomer($customer);
        if ($operation->type === 'quote') {
            return $this->createQuote($customer, $operation);
        }
        $payload = Arr::except($operation->payload, ['_provider_request']);
        $currency = $payload['currency'] ?? null;
        $this->access->feature($operation->type === 'virtual_account' ? 'receiving' : ($operation->type === 'wallet' ? 'onboarding' : 'payouts'));
        // Provisioning can itself be an outstanding requirement for a payment capability.
        // Require approved identity/endorsements here; Bridge validates provisioning access.
        $this->access->eligible($customer, $currency);
        $kind = $operation->type;
        $resourceKey = match ($kind) {
            'wallet' => (string) config('bridge.chain'),
            'virtual_account' => $currency,
            'beneficiary' => hash('sha256', BridgeOperations::canonical($payload)),
            default => throw new BridgeException('BRIDGE_INVALID_OPERATION', 'Unsupported operation.'),
        };
        // Set once this operation has (possibly) reached Bridge: anything found then may be its own result.
        $submitted = isset($operation->payload['_provider_request']);
        $existing = BridgeAccount::where('bridge_customer_id', $customer->id)->where('kind', $kind)->where('resource_key', $resourceKey)->first();
        if ($existing && ($kind !== 'beneficiary' || $submitted)) {
            return ['account_id' => $existing->id];
        }
        $fingerprint = null;
        if ($kind === 'beneficiary') {
            // One beneficiary per bank account, however the name/address were typed.
            $fingerprint = self::beneficiaryFingerprint($payload);
            $duplicate = BridgeAccount::where('bridge_customer_id', $customer->id)->where('kind', 'beneficiary')
                ->where('fingerprint', $fingerprint)->whereNull('deleted_at')->first();
            if ($duplicate && $submitted) {
                return ['account_id' => $duplicate->id];
            }
            if ($duplicate) {
                $message = 'This bank account is already saved as a beneficiary.';
                throw new BridgeException('BRIDGE_BENEFICIARY_EXISTS', $message, 409, false, ['beneficiary_id' => $duplicate->id],
                    ['message' => $message, 'beneficiary_id' => $duplicate->id]);
            }
        }
        if ($kind === 'wallet') {
            $path = '/wallets';
            $body = ['chain' => config('bridge.chain')];
        } elseif ($kind === 'virtual_account') {
            $wallet = $this->account($customer, $payload['wallet_id'], 'wallet');
            $path = '/virtual_accounts';
            // Pay-ins are credited to the internal ledger from the webhook. With a treasury address
            // configured, the funds themselves settle into the platform treasury (pooled).
            $body = ['source' => ['currency' => $currency], 'destination' => $this->treasuryDestination($wallet->chain)
                ?? ['payment_rail' => $wallet->chain, 'currency' => config('bridge.asset'), 'bridge_wallet_id' => $wallet->provider_id]];
        } else {
            $path = '/external_accounts';
            $name = trim(($customer->data['first_name'] ?? '').' '.($customer->data['last_name'] ?? ''));
            if ($name === '') {
                throw new BridgeException('BRIDGE_CUSTOMER_NAME_REQUIRED', 'Verified customer name is unavailable.', 403);
            }
            $body = $payload + ['account_owner_name' => $name, 'account_type' => $this->access->route($currency)['account_type']];
            if ($currency === 'gbp') {
                $body += ['first_name' => $customer->data['first_name'], 'last_name' => $customer->data['last_name'], 'account_owner_type' => 'individual'];
            }
        }
        // Freeze the complete provider body before the first POST, including server-derived values.
        $body = $this->freezeRequest($operation, $this->customerPath($customer).$path, $body);
        $data = $this->client->request('POST', $body['path'], $body['body'], $operation->provider_key);
        if (empty($data['id']) || (isset($data['customer_id']) && $data['customer_id'] !== $customer->provider_id)) {
            throw new BridgeException('BRIDGE_INVALID_RESPONSE', 'Provider account response could not be verified.', 502, true);
        }
        $account = BridgeAccount::firstOrCreate(['bridge_customer_id' => $customer->id, 'kind' => $kind, 'resource_key' => $resourceKey], [
            'provider_id' => $data['id'], 'currency' => $currency, 'chain' => $kind === 'wallet' ? $body['body']['chain'] : null, 'fingerprint' => $fingerprint,
            'data' => $data, 'active' => $data['active'] ?? true, 'synced_at' => now(),
        ]);
        return ['account_id' => $account->id];
    }

    /** Where virtual-account pay-ins settle: 'customer_wallet', 'treasury_address' or 'treasury_wallet'. */
    public function payinDestinationMode(): string
    {
        $mode = config('bridge.payin_destination');
        if (in_array($mode, ['customer_wallet', 'treasury_address', 'treasury_wallet'], true)) {
            return $mode;
        }
        // Before the explicit setting existed, a treasury address alone switched pay-ins to it.
        return config('bridge.treasury_address') ? 'treasury_address' : 'customer_wallet';
    }

    /**
     * The pooled pay-in destination for virtual accounts, or null when pay-ins settle into the
     * customer's own wallet. 'treasury_wallet' settles into the platform's Bridge prefunded wallet by
     * its wallet ID (the only way Bridge allows one wallet to receive other customers' pay-ins).
     */
    public function treasuryDestination(?string $fallbackChain = null): ?array
    {
        $mode = $this->payinDestinationMode();
        $currency = config('bridge.treasury_asset') ?: config('bridge.asset');
        if ($mode === 'treasury_wallet') {
            $walletId = config('bridge.treasury_wallet_id');
            $chain = config('bridge.treasury_chain');
            if (!$walletId || !$chain) {
                throw new BridgeException('BRIDGE_TREASURY_NOT_CONFIGURED', 'Receiving is not configured.', 503);
            }
            return ['payment_rail' => $chain, 'currency' => $currency, 'bridge_wallet_id' => $walletId];
        }
        if ($mode === 'treasury_address') {
            $address = config('bridge.treasury_address');
            if (!$address) {
                throw new BridgeException('BRIDGE_TREASURY_NOT_CONFIGURED', 'Receiving is not configured.', 503);
            }
            return ['payment_rail' => config('bridge.treasury_chain') ?: $fallbackChain, 'currency' => $currency, 'address' => $address];
        }
        return null;
    }

    /**
     * Points an existing virtual account at the treasury (Bridge PUT; the bank details users pay
     * into do not change). Returns 'unchanged' when it already settles there, otherwise 'updated'.
     */
    public function repointVirtualAccount(BridgeCustomer $customer, BridgeAccount $account, array $destination, bool $apply): string
    {
        // Same rail, asset and target (address or Bridge wallet ID, never a mix of both).
        $matches = fn (array $found) => ($found['payment_rail'] ?? null) === $destination['payment_rail']
            && ($found['currency'] ?? null) === $destination['currency']
            && ($found['address'] ?? null) === ($destination['address'] ?? null)
            && ($found['bridge_wallet_id'] ?? null) === ($destination['bridge_wallet_id'] ?? null);
        if ($matches($account->data['destination'] ?? [])) {
            return 'unchanged';
        }
        if (!$apply) {
            return 'updated';
        }
        $data = $this->client->request('PUT', $this->customerPath($customer).'/virtual_accounts/'.$this->client->segment($account->provider_id),
            ['destination' => $destination]);
        if (($data['id'] ?? null) !== $account->provider_id || !$matches($data['destination'] ?? [])) {
            throw new BridgeException('BRIDGE_INVALID_RESPONSE', 'Bridge did not confirm the new destination.', 502, true);
        }
        $account->update(['data' => $data, 'synced_at' => now()]);
        return 'updated';
    }

    /** Where Bridge sends the browser after the hosted terms page: our callback, bound to this customer. */
    public function termsRedirectUri(BridgeCustomer $customer): string
    {
        return url('/bridge/callback/'.$this->callbackToken($customer));
    }

    /** Where Bridge sends the browser after hosted KYC: the admin-configured URL, else our landing page. */
    public function kycRedirectUri(): string
    {
        return config('bridge.redirect_uri') ?: url('/bridge/callback');
    }

    public function callbackToken(BridgeCustomer $customer): string
    {
        $payload = $customer->id.'.'.now()->addSeconds(self::CALLBACK_TTL_SECONDS)->getTimestamp();
        return $payload.'.'.$this->callbackSignature($payload);
    }

    public function customerFromCallbackToken(string $token): ?BridgeCustomer
    {
        if (!preg_match('/^(\d{1,18})\.(\d{1,12})\.([a-f0-9]{64})$/D', $token, $parts)
            || !hash_equals($this->callbackSignature($parts[1].'.'.$parts[2]), $parts[3])
            || (int) $parts[2] < now()->getTimestamp()) {
            return null;
        }
        return BridgeCustomer::whereKey((int) $parts[1])->where('environment', config('bridge.environment'))->first();
    }

    private function callbackSignature(string $payload): string
    {
        return hash_hmac('sha256', 'bridge-callback|'.$payload, (string) config('app.key'));
    }

    private function freezeRequest(BridgeOperation $operation, string $path, array $body): array
    {
        $payload = $operation->payload;
        if (!isset($payload['_provider_request'])) {
            $payload['_provider_request'] = ['path' => $path, 'body' => $body];
            $operation->update(['payload' => $payload]);
        }
        return $payload['_provider_request'];
    }

    private function withQueryParameter(string $url, string $name, string $value): string
    {
        $parts = parse_url($url);
        if (!$parts || ($parts['scheme'] ?? null) !== 'https' || empty($parts['host'])) {
            throw new BridgeException('BRIDGE_INVALID_RESPONSE', 'Bridge returned an invalid hosted URL.', 502, true);
        }
        parse_str($parts['query'] ?? '', $query);
        $query[$name] = $value;
        $result = 'https://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').($parts['path'] ?? '/');
        $encoded = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        if ($encoded !== '') {
            $result .= '?'.$encoded;
        }
        if (isset($parts['fragment'])) {
            $result .= '#'.$parts['fragment'];
        }
        return $result;
    }

    private function createQuote(BridgeCustomer $customer, BridgeOperation $operation): array
    {
        if ($quote = BridgeQuote::find($operation->id)) {
            return ['quote_id' => $quote->id];
        }
        $this->access->feature('payouts');
        $input = $operation->payload;
        $this->access->eligible($customer, $input['currency'], 'payout_fiat');
        $wallet = $this->syncAccount($customer, $this->account($customer, $input['wallet_id'], 'wallet'));
        $beneficiary = $this->syncAccount($customer, $this->account($customer, $input['beneficiary_id'], 'beneficiary'));
        $route = $this->access->route($input['currency'], $input['payment_rail'] ?? null);
        // Amount, fee and total debit are denominated in the payout currency and debited from the
        // customer's internal ledger balance in that currency.
        $fee = $this->access->payoutFee($input['amount'], $route);
        $totalDebit = bcadd($input['amount'], $fee, 2);
        if (bccomp(app(LedgerService::class)->available($customer->user_id, $input['currency']), $totalDebit, 2) < 0) {
            throw new BridgeException('BRIDGE_INSUFFICIENT_FUNDS', 'Insufficient '.strtoupper($input['currency']).' balance.');
        }
        // Bridge sends from a USD-pegged asset; convert the payout amount at Bridge's rate.
        $sourceRate = $this->sourceRate($input['currency']);
        $sourceAmount = $this->toSource($input['amount'], $sourceRate);
        $sourceFee = bccomp($fee, '0', 2) > 0 ? $this->toSource($fee, $sourceRate) : '0.00';
        $sourceTotal = bcadd($sourceAmount, $sourceFee, 2);
        if (bccomp($sourceAmount, (string) config('bridge.minimum_amount'), 2) < 0
            || bccomp($sourceAmount, (string) config('bridge.maximum_amount'), 2) > 0) {
            throw new BridgeException('BRIDGE_AMOUNT_LIMIT', 'The amount is outside the configured payout limits.');
        }
        $source = $this->payoutSource($wallet);
        if (($source['bridge_wallet_id'] ?? null) === $wallet->provider_id) {
            $this->validateFunding($wallet, $beneficiary, $sourceTotal, $input['currency']);
        } else {
            $this->validateBeneficiary($wallet, $beneficiary, $input['currency']);
            if (app(BridgeTreasury::class)->isTreasuryWallet($source['bridge_wallet_id'] ?? null)) {
                app(BridgeTreasury::class)->ensureCovers($sourceTotal);
            }
        }
        $request = [
            'on_behalf_of' => $customer->provider_id, 'amount' => $sourceAmount, 'developer_fee' => $sourceFee,
            'source' => $source,
            'destination' => ['payment_rail' => $route['rail'], 'currency' => $input['currency'], 'external_account_id' => $beneficiary->provider_id],
        ];
        $frozen = $this->freezeRequest($operation, '/transfers', $request + ['dry_run' => true]);
        $this->client->request('POST', '/transfers', $frozen['body'], $operation->provider_key);
        $request = Arr::except($frozen['body'], ['dry_run']);
        $quote = BridgeQuote::create([
            'id' => $operation->id, 'bridge_customer_id' => $customer->id,
            'wallet_id' => $wallet->id, 'beneficiary_id' => $beneficiary->id,
            'amount' => $input['amount'], 'currency' => $input['currency'], 'payment_rail' => $route['rail'],
            'fee' => $fee, 'total_debit' => $totalDebit,
            'source_amount' => $request['amount'], 'source_fee' => $request['developer_fee'], 'source_total' => bcadd($request['amount'], $request['developer_fee'], 2),
            'data' => ['request' => $request, 'quote_type' => 'route_validation', 'developer_fee' => $request['developer_fee'],
                'source_asset' => $request['source']['currency'], 'amount_currency' => $input['currency'],
                'funding' => $request['source']['payment_rail'], 'source_rate' => $sourceRate,
                'source_amount' => $request['amount'], 'source_total' => bcadd($request['amount'], $request['developer_fee'], 2),
                'payment_rail' => $route['rail'], 'payout_amount' => $input['amount'], 'fee' => $fee,
                'fixed_fee' => $route['fixed_fee'], 'percent_fee' => $route['percent_fee'],
                'total_debit' => $totalDebit, 'debit_currency' => $input['currency'], 'destination_amount' => $input['amount'], 'rate_guaranteed' => false],
            'expires_at' => now()->addSeconds(config('bridge.quote_ttl_seconds')),
        ]);
        return ['quote_id' => $quote->id];
    }

    /** The Bridge transfer source: the customer's own wallet, the platform treasury wallet, or a prefunded account. */
    private function payoutSource(BridgeAccount $wallet): array
    {
        if (config('bridge.payout_funding') === 'treasury_wallet') {
            $treasury = config('bridge.treasury_wallet_id');
            if (!$treasury) {
                throw new BridgeException('BRIDGE_TREASURY_NOT_CONFIGURED', 'Payout funding is not configured.', 503);
            }
            return ['payment_rail' => 'bridge_wallet', 'currency' => config('bridge.treasury_wallet_asset') ?: config('bridge.asset'), 'bridge_wallet_id' => $treasury];
        }
        if (config('bridge.payout_funding') === 'prefunded') {
            $account = config('bridge.prefunded_account_id');
            if (!$account) {
                throw new BridgeException('BRIDGE_TREASURY_NOT_CONFIGURED', 'Payout funding is not configured.', 503);
            }
            return ['payment_rail' => 'prefunded', 'currency' => 'usd', 'prefunded_account_id' => $account];
        }
        return ['payment_rail' => 'bridge_wallet', 'currency' => config('bridge.asset'), 'bridge_wallet_id' => $wallet->provider_id];
    }

    /** Units of the payout currency per 1 USD, from Bridge. USD is 1. The least favourable quoted rate is used. */
    private function sourceRate(string $currency): string
    {
        if ($currency === 'usd') {
            return '1';
        }
        $rates = $this->client->request('GET', '/exchange_rates', ['from' => 'usd', 'to' => $currency]);
        $candidates = array_filter([$rates['midmarket_rate'] ?? null, $rates['buy_rate'] ?? null, $rates['sell_rate'] ?? null],
            fn ($rate) => is_numeric($rate) && (float) $rate > 0);
        if (!$candidates) {
            throw new BridgeException('BRIDGE_RATE_UNAVAILABLE', 'Bridge did not return an exchange rate.', 502, true);
        }
        usort($candidates, fn ($a, $b) => bccomp((string) $a, (string) $b, 10));
        return bcadd((string) $candidates[0], '0', 10);
    }

    /** Converts a payout-currency amount into the USD source amount, rounded up to the cent. */
    private function toSource(string $amount, string $rate): string
    {
        $exact = bcdiv($amount, $rate, 10);
        $cents = bcadd($exact, '0', 2);
        return bccomp($exact, $cents, 10) > 0 ? bcadd($cents, '0.01', 2) : $cents;
    }

    private function validateBeneficiary(BridgeAccount $wallet, BridgeAccount $beneficiary, string $currency): void
    {
        if (!$wallet->active || !$beneficiary->active || $beneficiary->currency !== $currency) {
            throw new BridgeException('BRIDGE_ACCOUNT_UNAVAILABLE', 'Wallet or beneficiary is unavailable for this route.');
        }
    }

    private function validateFunding(BridgeAccount $wallet, BridgeAccount $beneficiary, string $amount, string $currency, ?string $asset = null): void
    {
        $asset ??= config('bridge.asset');
        if (!$wallet->active || !$beneficiary->active || $beneficiary->currency !== $currency) {
            throw new BridgeException('BRIDGE_ACCOUNT_UNAVAILABLE', 'Wallet or beneficiary is unavailable for this route.');
        }
        if (!in_array($asset, ['usdc', 'usdb'], true)) {
            throw new BridgeException('BRIDGE_ASSET_UNSUPPORTED', 'Only configured USD-pegged settlement assets are supported.', 503);
        }
        if (!empty($wallet->data['initiation_required'])) {
            throw new BridgeException('BRIDGE_INITIATION_REQUIRED', 'This wallet requires an additional payment authentication flow.', 403);
        }
        $balance = collect($wallet->data['balances'] ?? [])->first(fn ($balance) => ($balance['currency'] ?? null) === $asset
            && ($balance['chain'] ?? $wallet->chain) === $wallet->chain);
        $available = (string) ($balance['balance'] ?? '0');
        if (!preg_match('/^\d+(\.\d+)?$/D', $available) || bccomp($available, $amount, 18) < 0) {
            throw new BridgeException('BRIDGE_INSUFFICIENT_FUNDS', 'Insufficient funds in your Bridge wallet.');
        }
    }

    private function submitPayout(BridgeCustomer $customer, BridgeOperation $operation): array
    {
        $payout = BridgePayout::findOrFail($operation->id);
        if ($payout->provider_id) {
            $this->syncPayout($payout);
            return ['payout_id' => $payout->id];
        }
        $this->access->feature('payouts');
        $quote = BridgeQuote::findOrFail($payout->quote_id);
        $request = $quote->data['request'];
        if ($operation->attempts === 1) {
            if ($quote->expires_at->isPast()) {
                throw new BridgeException('BRIDGE_QUOTE_EXPIRED', 'Payout preview expired before submission.');
            }
            $this->revalidatePayout($customer, $payout, $quote, $request);
        } elseif (!isset($operation->payload['_provider_request'])) {
            // No provider submission occurred before the crash; revalidate rather than bypassing checks.
            if ($quote->expires_at->isPast()) {
                throw new BridgeException('BRIDGE_QUOTE_EXPIRED', 'Payout preview expired before submission.');
            }
            $this->revalidatePayout($customer, $payout, $quote, $request);
        }
        $frozen = $this->freezeRequest($operation, '/transfers', $request + ['client_reference_id' => $payout->id]);
        $data = $this->client->request('POST', '/transfers', $frozen['body'], $operation->provider_key);
        $this->applyPayout($payout, $data, $customer);
        return ['payout_id' => $payout->id];
    }

    private function revalidatePayout(BridgeCustomer $customer, BridgePayout $payout, BridgeQuote $quote, array $request): void
    {
        $this->syncCustomer($customer);
        $this->access->eligible($customer, $payout->currency, 'payout_fiat');
        $wallet = $this->syncAccount($customer, $this->account($customer, $payout->wallet_id, 'wallet'));
        $beneficiary = $this->syncAccount($customer, $this->account($customer, $quote->beneficiary_id, 'beneficiary'));
        if (($request['source']['bridge_wallet_id'] ?? null) === $wallet->provider_id) {
            // The customer's own provider wallet must cover what Bridge will actually send (USD source amount + fee).
            $this->validateFunding($wallet, $beneficiary, (string) ($payout->source_total ?? $payout->total_debit), $payout->currency, $request['source']['currency']);
        } else {
            $this->validateBeneficiary($wallet, $beneficiary, $payout->currency);
            if (app(BridgeTreasury::class)->isTreasuryWallet($request['source']['bridge_wallet_id'] ?? null)) {
                app(BridgeTreasury::class)->ensureCovers((string) ($payout->source_total ?? $payout->total_debit), $payout->id);
            }
        }
    }

    public function syncPayout(BridgePayout $payout): BridgePayout
    {
        if (!$payout->provider_id) {
            return $payout;
        }
        $customer = BridgeCustomer::findOrFail($payout->bridge_customer_id);
        $data = $this->client->request('GET', '/transfers/'.$this->client->segment($payout->provider_id));
        $this->applyPayout($payout, $data, $customer);
        return $payout->fresh();
    }

    public function applyPayout(BridgePayout $payout, array $data, BridgeCustomer $customer): void
    {
        $quote = BridgeQuote::findOrFail($payout->quote_id);
        $request = $quote->data['request'];
        if (empty($data['id']) || ($data['on_behalf_of'] ?? null) !== $customer->provider_id
            || ($payout->provider_id && $data['id'] !== $payout->provider_id)
            || data_get($data, 'source.bridge_wallet_id') !== ($request['source']['bridge_wallet_id'] ?? null)
            || data_get($data, 'source.payment_rail', $request['source']['payment_rail']) !== $request['source']['payment_rail']
            || (data_get($data, 'source.prefunded_account_id') !== null
                && data_get($data, 'source.prefunded_account_id') !== ($request['source']['prefunded_account_id'] ?? null))
            || data_get($data, 'source.currency') !== $request['source']['currency']
            || data_get($data, 'destination.external_account_id') !== $request['destination']['external_account_id']
            || data_get($data, 'destination.currency') !== $request['destination']['currency']
            || data_get($data, 'destination.payment_rail') !== $request['destination']['payment_rail']
            || (isset($data['developer_fee']) && bccomp((string) $data['developer_fee'], (string) $request['developer_fee'], 2) !== 0)
            || !preg_match('/^\d+(\.\d+)?$/D', (string) ($data['amount'] ?? ''))
            || bccomp((string) $data['amount'], (string) $request['amount'], 18) !== 0) {
            throw new BridgeException('BRIDGE_TRANSFER_MISMATCH', 'Transfer details could not be verified.', 502, true);
        }
        DB::transaction(function () use ($payout, $data) {
            $locked = BridgePayout::whereKey($payout->id)->lockForUpdate()->firstOrFail();
            $previous = $locked->data ?? [];
            if (isset($previous['updated_at'], $data['updated_at']) && strtotime($data['updated_at']) < strtotime($previous['updated_at'])) {
                return;
            }
            $state = $data['state'] ?? 'unknown';
            $progress = ['awaiting_funds' => 1, 'in_review' => 1, 'funds_received' => 2, 'payment_submitted' => 3, 'payment_processed' => 4];
            if (isset($progress[$state]) && $locked->provider_state
                && (!isset($progress[$locked->provider_state]) || $progress[$state] < $progress[$locked->provider_state])) {
                return;
            }
            if ($locked->provider_state === 'refunded' && $state !== 'refunded') {
                return;
            }
            $status = match ($state) {
                'awaiting_funds', 'funds_received', 'payment_submitted', 'in_review' => 'processing',
                'payment_processed' => 'processed',
                'canceled' => 'canceled',
                'refunded' => 'refunded',
                'returned', 'refund_in_flight', 'refund_failed' => 'return_pending',
                default => 'review',
            };
            $locked->update(['provider_id' => $data['id'], 'provider_state' => $state, 'status' => $status,
                'reserved' => !in_array($status, ['processed', 'canceled', 'refunded'], true), 'data' => $data, 'synced_at' => now()]);
        });
        app(BridgeLedger::class)->settlePayout($payout->id);
    }
}
