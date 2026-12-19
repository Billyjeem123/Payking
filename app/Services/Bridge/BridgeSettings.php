<?php

namespace App\Services\Bridge;

use App\Models\Settings;
use Illuminate\Support\Arr;

class BridgeSettings
{
    public const FIELDS = ['enabled', 'environment', 'onboarding_enabled', 'receiving_enabled', 'payouts_enabled',
        'usd_enabled', 'eur_enabled', 'gbp_enabled', 'chain', 'asset', 'redirect_uri', 'webhook_public_key',
        'minimum_amount', 'maximum_amount', 'daily_limit', 'developer_fee', 'routes',
        'payout_funding', 'prefunded_account_id', 'treasury_wallet_id', 'treasury_wallet_asset', 'treasury_address', 'treasury_chain', 'treasury_asset', 'payin_destination', 'fx_enabled', 'fx_quote_ttl_seconds', 'fx_max_change_percent'];

    public function values(): array
    {
        $defaults = config('bridge');
        foreach (['usd', 'eur', 'gbp'] as $currency) {
            $defaults[$currency.'_enabled'] = $defaults['routes'][$currency]['enabled'];
        }
        $saved = Arr::only(json_decode(Settings::get('bridge_settings', '{}'), true) ?: [], self::FIELDS);
        $values = array_replace(Arr::only($defaults, self::FIELDS), $saved);
        // Older settings only stored a currency-level enabled flag. Preserve those
        // values while using the default rail/fee catalog for newly added routes.
        $values['routes'] = array_replace_recursive($defaults['routes'], $saved['routes'] ?? []);
        foreach (['usd', 'eur', 'gbp'] as $currency) {
            $values['routes'][$currency]['enabled'] = (bool) ($values[$currency.'_enabled'] ?? $values['routes'][$currency]['enabled']);
            if (!isset($saved['routes'][$currency]['rails'])) {
                // Carry forward the former single-rail/global-fee configuration.
                $defaultRail = $values['routes'][$currency]['rail'];
                $values['routes'][$currency]['rails'][$defaultRail] = [
                    'enabled' => $values['routes'][$currency]['enabled'],
                    'fixed_fee' => (string) ($saved['developer_fee'] ?? $defaults['developer_fee']),
                    'percent_fee' => '0.00',
                ];
            }
        }

        return $values;
    }

    public function apply(): void
    {
        foreach ($this->values() as $key => $value) {
            $path = in_array($key, ['usd_enabled', 'eur_enabled', 'gbp_enabled'], true)
                ? 'routes.'.substr($key, 0, 3).'.enabled' : $key;
            config(['bridge.'.$path => $value]);
        }
    }
}
