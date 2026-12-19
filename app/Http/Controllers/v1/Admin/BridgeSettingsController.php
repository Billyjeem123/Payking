<?php

namespace App\Http\Controllers\v1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Settings;
use App\Services\Bridge\BridgeSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BridgeSettingsController extends Controller
{
    /** Chains Bridge settles stablecoins on (virtual-account destination payment rails). */
    public const CHAINS = ['arbitrum', 'avalanche_c_chain', 'base', 'ethereum', 'optimism', 'polygon', 'solana', 'stellar', 'tron'];

    /** USD stablecoins a treasury wallet can receive pay-ins in / pay out from. */
    public const TREASURY_ASSETS = ['usdc', 'usdt', 'usdb'];

    public function index(BridgeSettings $settings)
    {
        $original = config('bridge');
        try {
            $settings->apply();
            $treasury = app(\App\Services\Bridge\BridgeTreasury::class)->snapshot();
        } finally {
            config(['bridge' => $original]);
        }
        return view('dashboard.settings.bridge', ['settings' => $settings->values(), 'chains' => self::CHAINS, 'treasuryAssets' => self::TREASURY_ASSETS,
            'treasury' => $treasury]);
    }

    public function update(Request $request)
    {
        $rules = [
            'environment' => ['required', Rule::in(['sandbox', 'production'])],
            'chain' => ['required', Rule::in(['solana', 'base', 'ethereum', 'arbitrum', 'optimism', 'polygon'])],
            'asset' => ['required', Rule::in(['usdc', 'usdb'])],
            'redirect_uri' => ['nullable', 'url', 'max:2048'],
            'webhook_public_key' => ['nullable', 'string', 'max:10000', function ($attribute, $value, $fail) {
                $key = @openssl_pkey_get_public(str_replace('\\n', "\n", $value));
                if (!$key || openssl_pkey_get_details($key)['type'] !== OPENSSL_KEYTYPE_RSA) {
                    $fail('Enter a valid RSA public key.');
                }
            }],
            'minimum_amount' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'maximum_amount' => ['required', 'numeric', 'gte:minimum_amount', 'decimal:0,2'],
            'daily_limit' => ['required', 'numeric', 'gte:maximum_amount', 'decimal:0,2'],
            'payout_funding' => ['sometimes', Rule::in(['customer_wallet', 'treasury_wallet', 'prefunded'])],
            'prefunded_account_id' => ['nullable', 'required_if:payout_funding,prefunded', 'string', 'max:128', 'regex:/^[A-Za-z0-9_-]+$/D'],
            'payin_destination' => ['sometimes', 'nullable', Rule::in(['customer_wallet', 'treasury_address', 'treasury_wallet'])],
            'treasury_wallet_id' => ['nullable', 'required_if:payout_funding,treasury_wallet', 'required_if:payin_destination,treasury_wallet', 'string', 'max:128', 'regex:/^[A-Za-z0-9_-]+$/D'],
            'treasury_wallet_asset' => ['nullable', Rule::in(self::TREASURY_ASSETS)],
            'treasury_address' => ['nullable', 'required_if:payin_destination,treasury_address', 'string', 'max:128', 'regex:/^[A-Za-z0-9]+$/D'],
            'treasury_chain' => ['nullable', 'required_with:treasury_address', 'required_if:payin_destination,treasury_wallet', Rule::in(self::CHAINS)],
            // Bridge only settles USDT on Tron.
            'treasury_asset' => ['nullable', Rule::in(self::TREASURY_ASSETS),
                Rule::when($request->input('treasury_chain') === 'tron', ['required', Rule::in(['usdt'])])],
            'fx_enabled' => ['sometimes', 'boolean'],
            'fx_quote_ttl_seconds' => ['sometimes', 'integer', 'min:15', 'max:600'],
            'fx_max_change_percent' => ['sometimes', 'numeric', 'min:0.1', 'max:100'],
        ];
        $flags = ['enabled', 'onboarding_enabled', 'receiving_enabled', 'payouts_enabled', 'usd_enabled', 'eur_enabled', 'gbp_enabled'];
        foreach ($flags as $flag) {
            $rules[$flag] = ['required', 'boolean'];
        }
        $routeCatalog = config('bridge.routes');
        foreach ($routeCatalog as $currency => $route) {
            foreach ($route['rails'] as $rail => $pricing) {
                $prefix = "routes.{$currency}.rails.{$rail}";
                $rules[$prefix.'.enabled'] = ['required', 'boolean'];
                $rules[$prefix.'.fixed_fee'] = ['required', 'numeric', 'min:0', 'max:1000000', 'decimal:0,2'];
                $rules[$prefix.'.percent_fee'] = ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,4'];
            }
        }
        $values = $request->validate($rules);
        foreach ($flags as $flag) {
            $values[$flag] = $request->boolean($flag);
        }
        // Funding/treasury/FX fields are optional in the request; keep the saved values when omitted.
        $current = app(BridgeSettings::class)->values();
        foreach (['payout_funding', 'prefunded_account_id', 'treasury_wallet_id', 'treasury_wallet_asset', 'treasury_address', 'treasury_chain', 'treasury_asset', 'payin_destination', 'fx_quote_ttl_seconds', 'fx_max_change_percent'] as $field) {
            $values[$field] = $request->exists($field) ? $values[$field] ?? null : $current[$field];
        }
        $values['fx_enabled'] = $request->exists('fx_enabled') ? $request->boolean('fx_enabled') : (bool) $current['fx_enabled'];
        $values['fx_quote_ttl_seconds'] = (int) $values['fx_quote_ttl_seconds'];
        $values['fx_max_change_percent'] = (string) $values['fx_max_change_percent'];
        $values['routes'] = $routeCatalog;
        foreach ($routeCatalog as $currency => $route) {
            $values['routes'][$currency]['enabled'] = $values[$currency.'_enabled'];
            foreach ($route['rails'] as $rail => $pricing) {
                $submitted = $request->input("routes.{$currency}.rails.{$rail}");
                $values['routes'][$currency]['rails'][$rail] = [
                    'enabled' => (bool) $submitted['enabled'],
                    'fixed_fee' => $submitted['fixed_fee'],
                    'percent_fee' => $submitted['percent_fee'],
                ];
            }
        }
        Settings::set('bridge_settings', json_encode($values, JSON_THROW_ON_ERROR));
        return back()->with('success', 'Bridge settings saved.');
    }
}
