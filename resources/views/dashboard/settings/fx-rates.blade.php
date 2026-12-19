@extends('dashboard.layout.sms')
@section('content')
<div class="wrapper"><div class="content-page"><div class="content"><div class="container-fluid">
    <h2 class="mt-3">Exchange Rates</h2>
    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @unless($fxEnabled)
        <div class="alert alert-warning">Conversions are currently disabled. Enable them in <a href="{{ route('admin.bridge.settings') }}">Bridge Settings</a>.</div>
    @endunless
    <p class="text-muted">Each direction is configured separately: 1 unit of the source currency converts to <em>rate</em> units of the target currency, rounded down to the cent. A pair that is inactive, expired or never set is not offered to customers. Edit any rows and press <strong>Save all changes</strong>: everything is saved together or nothing is, unchanged rows are skipped, and rows left blank for a pair that was never set are ignored. Changes apply to new quotes; quotes already issued keep their rate until they expire unless the pair is deactivated.</p>

    <form method="POST" action="{{ route('admin.fx.rates.bulk') }}" class="card card-body mb-4">
        @csrf
        <div class="d-flex justify-content-end mb-2"><button class="btn btn-primary" type="submit">Save all changes</button></div>
        <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th>Pair</th><th>Rate</th><th>Min amount</th><th>Max amount</th><th>Expires at</th><th>Active</th><th>Last updated</th></tr></thead>
            <tbody>
            @foreach($pairs as $pair)
                @php
                    $key = $pair['from'].'_'.$pair['to'];
                    $rate = $pair['rate'];
                    $field = "rates[$key]";
                    $value = fn ($name, $default) => old("rates.$key.$name", $default);
                    $invalid = fn ($name) => $errors->has("rates.$key.$name") ? ' is-invalid' : '';
                    $confirm = in_array($key, session('confirm_pairs', []), true);
                @endphp
                <tr @class(['table-warning' => $confirm])>
                    <td class="text-nowrap"><strong>{{ strtoupper($pair['from']) }} → {{ strtoupper($pair['to']) }}</strong></td>
                    <td><input class="form-control{{ $invalid('rate') }}" type="number" step="any" min="0" name="{{ $field }}[rate]" value="{{ $value('rate', $rate ? rtrim(rtrim($rate->rate, '0'), '.') : '') }}" placeholder="Not set"></td>
                    <td><input class="form-control{{ $invalid('min_amount') }}" type="number" step="0.01" min="0" name="{{ $field }}[min_amount]" value="{{ $value('min_amount', $rate->min_amount ?? '0') }}"></td>
                    <td><input class="form-control{{ $invalid('max_amount') }}" type="number" step="0.01" min="0" name="{{ $field }}[max_amount]" value="{{ $value('max_amount', $rate->max_amount ?? '') }}" placeholder="No limit"></td>
                    <td><input class="form-control{{ $invalid('expires_at') }}" type="datetime-local" name="{{ $field }}[expires_at]" value="{{ $value('expires_at', $rate && $rate->expires_at ? $rate->expires_at->format('Y-m-d\TH:i') : '') }}"></td>
                    <td>
                        <input type="hidden" name="{{ $field }}[active]" value="0">
                        <input type="checkbox" class="form-check-input" name="{{ $field }}[active]" value="1" @checked($value('active', $rate->active ?? false))>
                        @if($confirm)
                            <div class="form-check mt-2">
                                <input type="checkbox" class="form-check-input" id="confirm_{{ $key }}" name="{{ $field }}[confirm_large_change]" value="1">
                                <label class="form-check-label text-danger text-nowrap" for="confirm_{{ $key }}">Confirm large change</label>
                            </div>
                        @endif
                    </td>
                    <td class="small text-muted text-nowrap">
                        @if($rate)
                            {{ $rate->updated_at }}
                            @if($rate->expires_at && $rate->expires_at->isPast())<br><span class="text-danger">Expired</span>@endif
                        @else
                            Not set
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <div class="d-flex justify-content-end"><button class="btn btn-primary" type="submit">Save all changes</button></div>
    </form>

    <h4>Customer balances (liabilities)</h4>
    <p class="text-muted">Totals held in the internal ledger. Reconcile these against the treasury. Payouts awaiting settlement: {{ $heldPayouts }}.</p>
    <div class="card card-body mb-4">
        <table class="table">
            <thead><tr><th>Currency</th><th>Total balance</th><th>Held for payouts</th></tr></thead>
            <tbody>
            @foreach(['usd', 'eur', 'gbp'] as $currency)
                <tr><td>{{ strtoupper($currency) }}</td><td>{{ number_format((float) ($liabilities[$currency]->balance ?? 0), 2) }}</td><td>{{ number_format((float) ($liabilities[$currency]->locked ?? 0), 2) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <h4>Recent rate changes</h4>
    <div class="card card-body">
        <div class="table-responsive">
        <table class="table table-sm">
            <thead><tr><th>When</th><th>Pair</th><th>Old rate</th><th>New rate</th><th>Active</th><th>Min / Max</th><th>Admin ID</th></tr></thead>
            <tbody>
            @forelse($changes as $change)
                <tr>
                    <td class="text-nowrap">{{ $change->created_at }}</td>
                    <td>{{ strtoupper($change->from_currency) }} → {{ strtoupper($change->to_currency) }}</td>
                    <td>{{ $change->old_rate ?? '—' }}</td>
                    <td>{{ $change->new_rate }}</td>
                    <td>{{ $change->active ? 'Yes' : 'No' }}</td>
                    <td>{{ $change->min_amount }} / {{ $change->max_amount ?? '∞' }}</td>
                    <td>{{ $change->changed_by ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-muted">No changes yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>
</div></div></div></div>
@endsection
