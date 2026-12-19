<?php

namespace App\Services\Bridge;

use App\Exceptions\BridgeException;
use App\Models\Bridge\BridgeCustomer;
use App\Models\User;

class BridgeAccess
{
    public function user(User $user): void
    {
        if ($user->is_ban || $user->is_account_restricted || $user->trashed()) {
            throw new BridgeException('BRIDGE_ACCOUNT_RESTRICTED', 'Your account cannot initiate Bridge operations.', 403);
        }
    }

    public function feature(string $feature): void
    {
        if (!config('bridge.enabled') || !config('bridge.'.$feature.'_enabled')) {
            throw new BridgeException('BRIDGE_FEATURE_DISABLED', 'This Bridge feature is currently disabled.', 503);
        }
    }

    public function route(string $currency, ?string $rail = null): array
    {
        $route = config('bridge.routes.'.$currency);
        if (!$route || !$route['enabled']) {
            throw new BridgeException('BRIDGE_ROUTE_DISABLED', 'This currency route is not enabled.');
        }

        $rails = $route['rails'] ?? [];
        if ($rail === null) {
            $default = $route['rail'] ?? null;
            $rail = isset($rails[$default]) && $rails[$default]['enabled'] ? $default : null;
            if ($rail === null) {
                foreach ($rails as $candidate => $settings) {
                    if ($settings['enabled']) {
                        $rail = $candidate;
                        break;
                    }
                }
            }
        }
        if (!$rail || !isset($rails[$rail]) || !$rails[$rail]['enabled']) {
            throw new BridgeException('BRIDGE_RAIL_DISABLED', 'This payment rail is not enabled for the selected currency.');
        }

        return array_merge($route, $rails[$rail], ['rail' => $rail, 'currency' => $currency]);
    }

    public function payoutFee(string $amount, array $route): string
    {
        $fixed = (string) ($route['fixed_fee'] ?? '0.00');
        $percent = (string) ($route['percent_fee'] ?? '0.00');
        $percentageFee = bcdiv(bcmul($amount, $percent, 6), '100', 6);
        // Round the percentage component half-up to cents, then add the fixed fee.
        $percentageFee = bcadd($percentageFee, '0.005', 3);
        $percentageFee = bcadd($percentageFee, '0', 2);

        return bcadd($fixed, $percentageFee, 2);
    }

    public function eligible(BridgeCustomer $customer, ?string $currency = null, ?string $capability = null): void
    {
        $this->user($customer->user);
        $data = $customer->data ?? [];
        if ($customer->status !== 'active' || empty($data['has_accepted_terms_of_service'])) {
            throw new BridgeException('BRIDGE_KYC_REQUIRED', 'Complete Bridge verification and terms acceptance first.', 403);
        }
        $required = $currency ? $this->route($currency)['endorsement'] : 'base';
        $endorsement = collect($data['endorsements'] ?? [])->firstWhere('name', $required);
        if (($endorsement['status'] ?? null) !== 'approved' || ($capability && data_get($data, 'capabilities.'.$capability) !== 'active')) {
            throw new BridgeException('BRIDGE_NOT_ELIGIBLE', 'Bridge has not enabled the required payment capability.', 403);
        }
    }
}
