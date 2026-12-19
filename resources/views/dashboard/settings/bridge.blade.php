@extends('dashboard.layout.sms')
@section('content')
<div class="wrapper"><div class="content-page"><div class="content"><div class="container-fluid">
    <h2 class="mt-3">Bridge Settings</h2>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form action="{{ route('admin.bridge.settings.update') }}" method="POST" class="card card-body">
        @csrf
        <label for="environment">Environment</label>
        <select id="environment" name="environment" class="form-select mb-3">
            @foreach(['sandbox' => 'Sandbox', 'production' => 'Production'] as $value => $label)
                <option value="{{ $value }}" @selected(old('environment', $settings['environment']) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <p class="text-muted">Use the API key and webhook public key for the selected environment. Pending work is processed only in the selected environment.</p>
        @foreach(['enabled' => 'Enable Bridge', 'onboarding_enabled' => 'Onboarding', 'receiving_enabled' => 'Receiving accounts', 'payouts_enabled' => 'Payouts', 'usd_enabled' => 'USD', 'eur_enabled' => 'EUR', 'gbp_enabled' => 'GBP (British pound)'] as $field => $label)
            <div class="form-check mb-2">
                <input type="hidden" name="{{ $field }}" value="0">
                <input type="checkbox" class="form-check-input" id="{{ $field }}" name="{{ $field }}" value="1" @checked(old($field, $settings[$field]))>
                <label class="form-check-label" for="{{ $field }}">{{ $label }}</label>
            </div>
        @endforeach
        <p class="text-muted">Available to customers in all countries, subject to Bridge verification and payment eligibility.</p>
        @foreach(['chain' => ['solana', 'base', 'ethereum', 'arbitrum', 'optimism', 'polygon'], 'asset' => ['usdc', 'usdb']] as $field => $options)
            <label for="{{ $field }}">Settlement {{ $field }}</label>
            <select class="form-select mb-3" id="{{ $field }}" name="{{ $field }}">
                @foreach($options as $option)<option value="{{ $option }}" @selected(old($field, $settings[$field]) === $option)>{{ strtoupper($option) }}</option>@endforeach
            </select>
        @endforeach
        @foreach(['minimum_amount' => 'Minimum payout (USD)', 'maximum_amount' => 'Maximum payout (USD)', 'daily_limit' => 'Daily payout limit (USD)'] as $field => $label)
            <label for="{{ $field }}">{{ $label }}</label>
            <input class="form-control mb-3" type="number" min="0" step="0.01" id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $settings[$field]) }}" required>
        @endforeach
        <h4 class="mt-3">Treasury and payout funding</h4>
        <p class="text-muted">Customer balances (NGN, USD, EUR, GBP) are held in the internal ledger. Payouts always debit the ledger balance in the payout currency; this setting only controls which Bridge account sends the money.</p>
        <label for="payout_funding">Payout funding source</label>
        <select class="form-select mb-3" id="payout_funding" name="payout_funding">
            @foreach(['customer_wallet' => "Customer's own Bridge wallet", 'treasury_wallet' => 'Platform treasury (Bridge prefunded wallet)', 'prefunded' => 'Bridge prefunded account (deprecated by Bridge)'] as $value => $label)
                <option value="{{ $value }}" @selected(old('payout_funding', $settings['payout_funding']) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <label for="treasury_wallet_id">Treasury Bridge wallet ID (required for treasury wallet funding)</label>
        <input class="form-control mb-1" type="text" id="treasury_wallet_id" name="treasury_wallet_id" value="{{ old('treasury_wallet_id', $settings['treasury_wallet_id']) }}">
        <p class="text-muted mb-2">The Bridge wallet ID of your <strong>prefunded wallet</strong>. A regular Bridge wallet can only pay out on behalf of its own customer, so it cannot fund payouts for all users.</p>
        <label for="treasury_wallet_asset">Treasury wallet payout asset</label>
        <select class="form-select mb-1" id="treasury_wallet_asset" name="treasury_wallet_asset">
            <option value="">Settlement asset ({{ strtoupper($settings['asset']) }})</option>
            @foreach($treasuryAssets as $asset)
                <option value="{{ $asset }}" @selected(old('treasury_wallet_asset', $settings['treasury_wallet_asset']) === $asset)>{{ strtoupper($asset) }}</option>
            @endforeach
        </select>
        <p class="text-muted mb-1">The stablecoin payouts are sent in. The treasury wallet must hold it (e.g. USDT for a Tron wallet); keep it funded.</p>
        <p class="mb-3">
            @if($treasury)
                Last reported treasury balance: <strong>{{ $treasury['balance'] }} {{ strtoupper($treasury['currency']) }}</strong>
                <span class="text-muted">(as of {{ \Illuminate\Support\Carbon::parse($treasury['as_of'])->toDayDateTimeString() }})</span>.
                Payouts larger than this, less payouts still being sent, are refused.
            @else
                <span class="text-muted">No treasury balance reported yet. It updates from Bridge wallet webhooks for the treasury wallet.</span>
            @endif
        </p>
        <label for="prefunded_account_id">Bridge prefunded account ID (deprecated by Bridge; prefer the prefunded wallet above)</label>
        <input class="form-control mb-3" type="text" id="prefunded_account_id" name="prefunded_account_id" value="{{ old('prefunded_account_id', $settings['prefunded_account_id']) }}">
        @php
            $payinMode = old('payin_destination', $settings['payin_destination'] ?? null)
                ?: (($settings['treasury_address'] ?? null) ? 'treasury_address' : 'customer_wallet');
        @endphp
        <label for="payin_destination">Pay-in destination</label>
        <select class="form-select mb-1" id="payin_destination" name="payin_destination">
            @foreach(['treasury_wallet' => 'Treasury prefunded wallet (by wallet ID, recommended)', 'treasury_address' => 'External treasury address', 'customer_wallet' => "Customer's own Bridge wallet"] as $value => $label)
                <option value="{{ $value }}" @selected($payinMode === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <p class="text-muted mb-3">Where deposits into customers' receiving accounts settle. The prefunded wallet option uses the treasury Bridge wallet ID above and the treasury chain and pay-in asset below, so pay-ins and payouts share one balance. Never use the address of a standard Bridge wallet as the external treasury address. After changing this, run <code>php artisan bridge:repoint-virtual-accounts --apply</code> to move existing receiving accounts.</p>
        <label for="treasury_address">External treasury address for pay-ins (only for "External treasury address")</label>
        <input class="form-control mb-3" type="text" id="treasury_address" name="treasury_address" value="{{ old('treasury_address', $settings['treasury_address']) }}">
        <label for="treasury_chain">Treasury chain (required for a treasury pay-in destination)</label>
        <select class="form-select mb-1" id="treasury_chain" name="treasury_chain">
            <option value="">—</option>
            @foreach($chains as $chain)
                <option value="{{ $chain }}" @selected(old('treasury_chain', $settings['treasury_chain']) === $chain)>{{ $chain }}</option>
            @endforeach
        </select>
        <label for="treasury_asset">Treasury pay-in asset</label>
        <select class="form-select mb-1" id="treasury_asset" name="treasury_asset">
            <option value="">Settlement asset ({{ strtoupper($settings['asset']) }})</option>
            @foreach($treasuryAssets as $asset)
                <option value="{{ $asset }}" @selected(old('treasury_asset', $settings['treasury_asset']) === $asset)>{{ strtoupper($asset) }}</option>
            @endforeach
        </select>
        <p class="text-muted">With a treasury pay-in destination, new receiving accounts convert deposits to this stablecoin on this chain and settle them into the treasury instead of the customer's wallet. Tron requires USDT. Existing receiving accounts change only when you run the repoint command.</p>
        <h4 class="mt-3">Currency conversion</h4>
        <div class="form-check mb-2">
            <input type="hidden" name="fx_enabled" value="0">
            <input type="checkbox" class="form-check-input" id="fx_enabled" name="fx_enabled" value="1" @checked(old('fx_enabled', $settings['fx_enabled']))>
            <label class="form-check-label" for="fx_enabled">Enable conversions (rates are managed on the <a href="{{ route('admin.fx.rates') }}">Exchange Rates</a> page)</label>
        </div>
        <label for="fx_quote_ttl_seconds">Conversion quote validity (seconds)</label>
        <input class="form-control mb-3" type="number" min="15" max="600" step="1" id="fx_quote_ttl_seconds" name="fx_quote_ttl_seconds" value="{{ old('fx_quote_ttl_seconds', $settings['fx_quote_ttl_seconds']) }}">
        <label for="fx_max_change_percent">Rate change requiring confirmation (%)</label>
        <input class="form-control mb-3" type="number" min="0.1" max="100" step="0.1" id="fx_max_change_percent" name="fx_max_change_percent" value="{{ old('fx_max_change_percent', $settings['fx_max_change_percent']) }}">
        <h4 class="mt-3">Fiat payout rails and sender fees</h4>
        <p class="text-muted">The entered payout amount goes to the recipient. The configured fixed and percentage fees are added to the sender's total debit and are denominated in the payout currency (e.g. EUR for SEPA). Payout limits above are measured in USD.</p>
        @foreach($settings['routes'] as $currency => $route)
            <div class="card card-body mb-3">
                <h5>{{ strtoupper($currency) }} payout rails</h5>
                @foreach($route['rails'] as $rail => $pricing)
                    <div class="border rounded p-3 mb-2">
                        <div class="form-check mb-2">
                            <input type="hidden" name="routes[{{ $currency }}][rails][{{ $rail }}][enabled]" value="0">
                            <input type="checkbox" class="form-check-input" id="rail_{{ $currency }}_{{ $rail }}" name="routes[{{ $currency }}][rails][{{ $rail }}][enabled]" value="1" @checked(old("routes.{$currency}.rails.{$rail}.enabled", $pricing['enabled']))>
                            <label class="form-check-label" for="rail_{{ $currency }}_{{ $rail }}">{{ strtoupper(str_replace('_', ' ', $rail)) }}</label>
                        </div>
                        <label for="fixed_{{ $currency }}_{{ $rail }}">Fixed fee ({{ strtoupper($currency) }})</label>
                        <input class="form-control mb-2" type="number" min="0" step="0.01" id="fixed_{{ $currency }}_{{ $rail }}" name="routes[{{ $currency }}][rails][{{ $rail }}][fixed_fee]" value="{{ old("routes.{$currency}.rails.{$rail}.fixed_fee", $pricing['fixed_fee']) }}" required>
                        <label for="percent_{{ $currency }}_{{ $rail }}">Percentage fee (%)</label>
                        <input class="form-control" type="number" min="0" max="100" step="0.0001" id="percent_{{ $currency }}_{{ $rail }}" name="routes[{{ $currency }}][rails][{{ $rail }}][percent_fee]" value="{{ old("routes.{$currency}.rails.{$rail}.percent_fee", $pricing['percent_fee']) }}" required>
                    </div>
                @endforeach
            </div>
        @endforeach
        <label for="redirect_uri">Onboarding redirect URL (optional)</label>
        <input class="form-control mb-3" type="url" id="redirect_uri" name="redirect_uri" value="{{ old('redirect_uri', $settings['redirect_uri']) }}">
        <label for="webhook_public_key">Webhook RSA public key</label>
        <textarea class="form-control mb-3" id="webhook_public_key" name="webhook_public_key" rows="8">{{ old('webhook_public_key', $settings['webhook_public_key']) }}</textarea>
        <button class="btn btn-primary" type="submit">Save Bridge settings</button>
    </form>
</div></div></div></div>
@endsection
