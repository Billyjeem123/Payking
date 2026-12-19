@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-3">
                        <div class="col-12">
                            <div class="page-title-box d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <h4 class="page-title mb-1">
                                        Wallet Details — {{ trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: $user->email }}
                                    </h4>
                                    <p class="text-muted mb-0">
                                        {{ $user->email }}
                                        @if($user->quidaxAccount)
                                            &nbsp;|&nbsp; Quidax ID: <code>{{ $user->quidaxAccount->quidax_user_id }}</code>
                                        @endif
                                    </p>
                                </div>
                                <div class="d-flex gap-2">
                                    @if($user->quidaxAccount)
                                        <form action="{{ route('crypto.users.wallets.sync', $user->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-primary btn-sm">
                                                <i class="ri-refresh-line me-1"></i> Sync Live Balances from Quidax
                                            </button>
                                        </form>
                                    @endif
                                    <a href="{{ route('user.info', $user->id) }}" class="btn btn-outline-info btn-sm">
                                        Full User Profile
                                    </a>
                                    <a href="{{ route('crypto.users.wallets') }}" class="btn btn-outline-secondary btn-sm">
                                        <i class="ri-arrow-left-line me-1"></i> Back
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif
                    @if(session('error'))
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            {{ session('error') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif

                    <!-- Top Wallet Summary Cards -->
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <div class="card shadow-sm h-100">
                                <div class="card-body">
                                    <div class="text-muted small text-uppercase fw-bold">Platform NGN Wallet</div>
                                    <h3 class="mb-1 mt-1 text-success">₦{{ number_format((float) ($user->wallet->amount ?? 0), 2) }}</h3>
                                    <small class="text-muted">Tier: <strong>{{ strtoupper((string) ($user->account_level ?? 'N/A')) }}</strong></small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card shadow-sm h-100">
                                <div class="card-body">
                                    <div class="text-muted small text-uppercase fw-bold">Virtual Wallet / USD Cards</div>
                                    <h3 class="mb-1 mt-1 text-info">{{ $user->virtual_cards->count() }} {{ Str::plural('Card', $user->virtual_cards->count()) }}</h3>
                                    <small class="text-muted">
                                        USDT Virtual Wallet: <strong>{{ number_format((float) ($user->usdtWallet->balance ?? 0), 4) }} USDT</strong>
                                    </small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card shadow-sm h-100">
                                <div class="card-body">
                                    <div class="text-muted small text-uppercase fw-bold">Crypto-to-Cash Settlement</div>
                                    @php $dest = $user->cryptoSetting->settlement_destination ?? 'in_app'; @endphp
                                    <h4 class="mb-1 mt-1">
                                        <span class="badge bg-{{ $dest === 'external_bank' ? 'info' : 'primary' }}">
                                            {{ $dest === 'external_bank' ? 'External Bank' : 'In-App Wallet' }}
                                        </span>
                                    </h4>
                                    @if($dest === 'external_bank' && $user->cryptoSetting)
                                        <small class="text-muted">
                                            {{ $user->cryptoSetting->bank_name }} · {{ $user->cryptoSetting->account_number }}
                                        </small>
                                    @else
                                        <small class="text-muted">Credits ReonCash NGN Wallet directly</small>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Quidax Crypto Wallets (Local vs Provider + Audited Reconcile) -->
                    <div class="card shadow-sm mb-4">
                        <div class="card-header bg-light d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0"><i class="uil-bitcoin me-1"></i> Quidax Crypto Wallets (Local Platform vs. Live Quidax)</h5>
                            @if(!empty($openQuidaxCurrencies))
                                <span class="badge bg-warning text-dark">
                                    In-Flight Txns: {{ strtoupper(implode(', ', $openQuidaxCurrencies)) }}
                                </span>
                            @endif
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                    <tr>
                                        <th>Asset</th>
                                        <th>Local Platform Balance</th>
                                        <th>Locked</th>
                                        <th>Unswept Platform Fees</th>
                                        <th>Live Quidax Balance (Synced)</th>
                                        <th>True Drift</th>
                                        <th>Last Synced</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @forelse($user->quidaxWallet as $qw)
                                        @php
                                            $currencyKey = strtolower($qw->currency);
                                            $local       = bcadd((string) ($qw->amount ?? '0'), '0', 8);
                                            $unswept     = bcadd((string) ($qw->unswept_platform_fees ?? '0'), '0', 8);
                                            $expected    = bcadd($local, $unswept, 8);
                                            $provider    = $qw->provider_reported_balance !== null ? bcadd((string) $qw->provider_reported_balance, '0', 8) : null;
                                            $diff        = $provider !== null ? bcsub($expected, $provider, 8) : null;
                                            $hasDrift    = $diff !== null && bccomp($diff, '0', 8) !== 0;
                                            $isLocked    = in_array($currencyKey, $openQuidaxCurrencies, true);
                                            $threshold   = bcadd((string) ($feeSweepThresholds[$currencyKey] ?? $feeSweepThresholds['default'] ?? '10'), '0', 8);
                                            $canSweep    = bccomp($unswept, '0', 8) > 0;
                                            $meetsThresh = bccomp($unswept, $threshold, 8) >= 0;
                                            $netTarget   = $provider !== null
                                                ? (bccomp($provider, $unswept, 8) >= 0 ? bcsub($provider, $unswept, 8) : '0.00000000')
                                                : null;
                                        @endphp
                                        <tr>
                                            <td><span class="badge bg-dark fw-bold">{{ strtoupper($qw->currency) }}</span></td>
                                            <td><strong>{{ rtrim(rtrim($local, '0'), '.') ?: '0' }}</strong> {{ strtoupper($qw->currency) }}</td>
                                            <td class="text-muted">{{ rtrim(rtrim(bcadd((string) ($qw->locked_amount ?? '0'), '0', 8), '0'), '.') ?: '0' }}</td>
                                            <td>
                                                @if($canSweep)
                                                    <strong class="{{ $meetsThresh ? 'text-success' : 'text-primary' }}">
                                                        {{ rtrim(rtrim($unswept, '0'), '.') ?: '0' }}
                                                    </strong> {{ strtoupper($qw->currency) }}
                                                    <small class="d-block text-muted">
                                                        Threshold: {{ rtrim(rtrim($threshold, '0'), '.') ?: '0' }}
                                                    </small>
                                                @else
                                                    <span class="text-muted">0</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if($provider !== null)
                                                    <strong>{{ rtrim(rtrim($provider, '0'), '.') ?: '0' }}</strong> {{ strtoupper($qw->currency) }}
                                                @else
                                                    <span class="text-muted">Not synced yet</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if($diff === null)
                                                    <span class="text-muted">—</span>
                                                @elseif(!$hasDrift)
                                                    <span class="badge bg-success">Matched</span>
                                                @else
                                                    <span class="badge bg-danger">{{ \App\Helpers\Utility::formatCrypto($diff) }} {{ strtoupper($qw->currency) }}</span>
                                                @endif
                                            </td>
                                            <td>
                                                <small class="text-muted">
                                                    {{ $qw->provider_synced_at ? \Carbon\Carbon::parse($qw->provider_synced_at)->diffForHumans() : 'Never' }}
                                                </small>
                                            </td>
                                            <td class="text-end">
                                                <div class="d-inline-flex gap-1 align-items-center">
                                                    @if($canSweep && $user->quidaxAccount)
                                                        <form method="POST" action="{{ route('crypto.users.wallets.sweep_fee', $user->id) }}"
                                                              onsubmit="return confirm('Sweep {{ rtrim(rtrim($unswept, '0'), '.') ?: '0' }} {{ strtoupper($qw->currency) }} of accumulated ReonCash platform fees to your master wallet?');">
                                                            @csrf
                                                            <input type="hidden" name="currency" value="{{ $currencyKey }}">
                                                            <button type="submit" class="btn btn-sm {{ $meetsThresh ? 'btn-success' : 'btn-outline-secondary' }}">
                                                                <i class="ri-arrow-up-circle-line me-1"></i> Sweep Fees
                                                            </button>
                                                        </form>
                                                    @endif
                                                    @if($hasDrift && !$isLocked && $user->quidaxAccount)
                                                        <button type="button"
                                                                class="btn btn-sm btn-warning open-reconcile-modal"
                                                                data-currency="{{ $currencyKey }}"
                                                                data-local="{{ $local }}"
                                                                data-provider="{{ $netTarget }}">
                                                            <i class="ri-scales-3-line me-1"></i> Reconcile Local
                                                        </button>
                                                    @elseif($isLocked)
                                                        <span class="badge bg-secondary">Tx In Flight</span>
                                                    @elseif(!$canSweep)
                                                        <span class="text-muted small">—</span>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="8" class="text-center text-muted py-4">
                                                No Quidax crypto wallets recorded locally yet.
                                                @if($user->quidaxAccount)
                                                    Click <strong>Sync Live Balances from Quidax</strong> above to pull balances.
                                                @endif
                                            </td>
                                        </tr>
                                    @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <!-- USD Virtual Cards -->
                        <div class="col-lg-6 mb-4">
                            <div class="card shadow-sm h-100">
                                <div class="card-header bg-light">
                                    <h5 class="card-title mb-0"><i class="uil-credit-card me-1"></i> Virtual Cards</h5>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover align-middle mb-0">
                                            <thead class="table-light">
                                            <tr>
                                                <th>Card ID</th>
                                                <th>Provider</th>
                                                <th>Balance</th>
                                                <th>Status</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            @forelse($user->virtual_cards as $vc)
                                                <tr>
                                                    <td><code class="small">{{ $vc->card_id ?? 'N/A' }}</code></td>
                                                    <td><span class="badge bg-secondary">{{ strtoupper((string) ($vc->provider ?? 'strowallet')) }}</span></td>
                                                    <td><strong>${{ number_format((float) ($vc->balance ?? 0), 2) }}</strong></td>
                                                    <td>
                                                        <span class="badge bg-{{ strtolower((string) ($vc->card_status ?? $vc->status)) === 'active' ? 'success' : 'warning text-dark' }}">
                                                            {{ ucfirst((string) ($vc->card_status ?? $vc->status ?? 'unknown')) }}
                                                        </span>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="4" class="text-center text-muted py-3">No virtual cards found for this user.</td>
                                                </tr>
                                            @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Crypto-to-Cash Deposit Addresses -->
                        <div class="col-lg-6 mb-4">
                            <div class="card shadow-sm h-100">
                                <div class="card-header bg-light">
                                    <h5 class="card-title mb-0"><i class="uil-wallet me-1"></i> Crypto-to-Cash Deposit Addresses</h5>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-hover align-middle mb-0">
                                            <thead class="table-light">
                                            <tr>
                                                <th>Provider</th>
                                                <th>Asset / Net</th>
                                                <th>Address</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            @forelse($depositAddresses as $addr)
                                                <tr>
                                                    <td><span class="badge bg-dark">{{ strtoupper((string) ($addr->provider ?? 'sogo')) }}</span></td>
                                                    <td><strong>{{ strtoupper($addr->asset) }}</strong> <small class="text-muted">{{ strtoupper((string) $addr->network) }}</small></td>
                                                    <td><code class="small">{{ $addr->address }}</code></td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted py-3">No deposit addresses generated.</td>
                                                </tr>
                                            @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    @if($reconciliations->isNotEmpty())
                        <div class="card shadow-sm">
                            <div class="card-header bg-light">
                                <h5 class="card-title mb-0"><i class="ri-history-line me-1"></i> Recent Admin Balance Reconciliations</h5>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive">
                                    <table class="table table-sm table-hover mb-0 align-middle">
                                        <thead class="table-light">
                                        <tr>
                                            <th>Date</th>
                                            <th>Asset</th>
                                            <th>Before → After</th>
                                            <th>Delta</th>
                                            <th>Reason &amp; Admin</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @foreach($reconciliations as $rec)
                                            @php $p = is_array($rec->payload) ? $rec->payload : (json_decode((string) $rec->payload, true) ?: []); @endphp
                                            <tr>
                                                <td><small>{{ $rec->created_at?->format('M d, Y H:i') }}</small></td>
                                                <td><span class="badge bg-dark">{{ $rec->currency }}</span></td>
                                                <td>{{ \App\Helpers\Utility::formatCrypto($rec->amount_before) }} → <strong>{{ \App\Helpers\Utility::formatCrypto($rec->amount_after) }}</strong></td>
                                                <td class="{{ $rec->type === 'credit' ? 'text-success' : 'text-danger' }} fw-bold">
                                                    {{ $rec->type === 'credit' ? '+' : '-' }}{{ \App\Helpers\Utility::formatCrypto($rec->amount) }}
                                                </td>
                                                <td>
                                                    {{ $p['reason'] ?? $rec->description }}
                                                    <small class="text-muted d-block">By: {{ $p['admin_email'] ?? 'admin' }}</small>
                                                </td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    @endif

                </div>
            </div>
        </div>
    </div>

    <!-- Audited Reconcile Modal -->
    <div class="modal fade" id="reconcileModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form action="{{ route('crypto.users.wallets.reconcile', $user->id) }}" method="POST" class="modal-content">
                @csrf
                <input type="hidden" name="currency" id="reconcile_currency">
                <div class="modal-header bg-light border-bottom">
                    <h5 class="modal-title text-dark"><i class="ri-scales-3-line me-1"></i> Reconcile Local Quidax Balance</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">
                        This will re-verify the live balance on Quidax for <strong id="reconcile_currency_label"></strong> and update the user's local spendable balance to match, recording an audit entry in <code>transaction_logs</code>.
                    </p>
                    <div class="alert alert-light border py-2 mb-3 small">
                        Local Balance: <strong id="reconcile_local_val"></strong><br>
                        Last Synced Quidax Balance: <strong id="reconcile_provider_val"></strong>
                    </div>
                    <div class="mb-2">
                        <label class="form-label fw-semibold">Audit Reason (required)</label>
                        <input type="text" name="reason" class="form-control" required minlength="5"
                               placeholder="e.g. Verified missed deposit webhook on Quidax dashboard">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning btn-sm fw-semibold">Confirm &amp; Reconcile</button>
                </div>
            </form>
        </div>
    </div>

    @push('scripts')
        <script>
            document.querySelectorAll('.open-reconcile-modal').forEach(btn => {
                btn.addEventListener('click', function () {
                    const curr = this.dataset.currency;
                    document.getElementById('reconcile_currency').value = curr;
                    document.getElementById('reconcile_currency_label').textContent = curr.toUpperCase();
                    document.getElementById('reconcile_local_val').textContent = this.dataset.local + ' ' + curr.toUpperCase();
                    document.getElementById('reconcile_provider_val').textContent = this.dataset.provider + ' ' + curr.toUpperCase();
                    new bootstrap.Modal(document.getElementById('reconcileModal')).show();
                });
            });
        </script>
    @endpush
@endsection
