@extends('dashboard.layout.sms')

@section('content')
    <style>
        .text-xs { font-size: 11px; }
    </style>

    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid py-3">

                    <div class="row mb-4 align-items-center">
                        <div class="col-md-6">
                            <h1 class="page-title text-dark mb-1">Crypto-to-Cash Revenue</h1>
                            <p class="text-muted mb-0">Platform markup earnings and settlement volume across Sogo Africa &amp; Breet</p>
                        </div>
                        <div class="col-md-6">
                            <form method="GET" action="{{ route('crypto.cash.revenue') }}" class="d-flex flex-wrap gap-2 justify-content-md-end mt-3 mt-md-0">
                                <select name="provider" class="form-select form-select-sm w-auto">
                                    <option value="">All Providers</option>
                                    <option value="breet" {{ $providerFilter === 'breet' ? 'selected' : '' }}>Breet</option>
                                    <option value="sogo" {{ $providerFilter === 'sogo' ? 'selected' : '' }}>Sogo Africa</option>
                                </select>
                                <input type="date" name="from" value="{{ $dateFrom }}" class="form-control form-control-sm w-auto" title="From Date">
                                <input type="date" name="to" value="{{ $dateTo }}" class="form-control form-control-sm w-auto" title="To Date">
                                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                                @if($providerFilter || $dateFrom || $dateTo)
                                    <a href="{{ route('crypto.cash.revenue') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                                @endif
                            </form>
                        </div>
                    </div>

                    <!-- Summary Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card stats-card border-left-success shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Total Revenue Earned</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">₦{{ number_format($totalRevenue, 2) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-primary shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Today's Revenue</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">₦{{ number_format($todayRevenue, 2) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-info shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Total Settled Volume</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">₦{{ number_format($totalVolume, 2) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-warning shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Completed Conversions</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($totalTrades) }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Provider Split & Monthly Trend -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="card shadow-sm h-100">
                                <div class="card-header bg-light"><h5 class="card-title mb-0">Revenue by Provider</h5></div>
                                <div class="card-body p-0">
                                    <table class="table table-striped table-hover mb-0 align-middle">
                                        <thead class="table-light">
                                        <tr>
                                            <th>Provider</th>
                                            <th>Trades</th>
                                            <th>Settled Volume</th>
                                            <th class="text-end">Revenue Earned</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @forelse($byProvider as $row)
                                            <tr>
                                                <td><span class="badge bg-dark fw-bold">{{ strtoupper($row->provider) }}</span></td>
                                                <td>{{ number_format($row->tx_count) }}</td>
                                                <td>₦{{ number_format($row->total_volume, 2) }}</td>
                                                <td class="text-end text-success fw-bold">₦{{ number_format($row->total_profit, 2) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="4" class="text-center text-muted py-3">No completed crypto-to-cash trades yet.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="card shadow-sm h-100">
                                <div class="card-header bg-light"><h5 class="card-title mb-0">Monthly Revenue (Last 6 Months)</h5></div>
                                <div class="card-body p-0">
                                    <table class="table table-hover mb-0 align-middle">
                                        <thead class="table-light">
                                        <tr>
                                            <th>Month</th>
                                            <th>Trades</th>
                                            <th class="text-end">Revenue Earned</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @forelse($monthlyRevenue as $cohort)
                                            <tr>
                                                <td><strong>{{ \Carbon\Carbon::parse($cohort->month . '-01')->format('F Y') }}</strong></td>
                                                <td>{{ number_format($cohort->tx_count) }}</td>
                                                <td class="text-end text-success fw-bold">₦{{ number_format($cohort->earnings, 2) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="3" class="text-center text-muted py-3">No monthly cohorts recorded yet.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Detailed Earnings Ledger -->
                    <div class="row">
                        <div class="col-12">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h5 class="card-title mb-0">Crypto-to-Cash Revenue Ledger</h5>
                                    <span class="badge bg-secondary">{{ number_format($transactions->total()) }} records</span>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table table-striped table-hover mb-0 align-middle">
                                            <thead class="table-light">
                                            <tr>
                                                <th>Reference</th>
                                                <th>User</th>
                                                <th>Provider</th>
                                                <th>Destination</th>
                                                <th>Description</th>
                                                <th>Settled Amount</th>
                                                <th class="text-end">Fee Earned</th>
                                                <th>Date</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            @forelse($transactions as $tx)
                                                <tr>
                                                    <td><small class="text-muted">{{ $tx->transaction_reference }}</small></td>
                                                    <td>
                                                        @if($tx->user)
                                                            <strong>{{ trim($tx->user->first_name . ' ' . $tx->user->last_name) }}</strong>
                                                            <div class="text-xs text-muted">{{ $tx->user->email }}</div>
                                                        @else
                                                            User #{{ $tx->user_id }}
                                                        @endif
                                                    </td>
                                                    <td><span class="badge bg-dark">{{ strtoupper($tx->provider ?? 'N/A') }}</span></td>
                                                    <td>
                                                        @if($tx->category === 'crypto_offramp_bank')
                                                            <span class="badge bg-info text-dark">External Bank</span>
                                                        @else
                                                            <span class="badge bg-primary">In-App Wallet</span>
                                                        @endif
                                                    </td>
                                                    <td>{{ $tx->description }}</td>
                                                    <td>₦{{ number_format($tx->amount, 2) }}</td>
                                                    <td class="text-end text-success fw-bold">₦{{ number_format($tx->charges, 2) }}</td>
                                                    <td><small>{{ optional($tx->created_at)->format('M d, Y H:i') }}</small></td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="8" class="text-center text-muted py-4">No completed crypto-to-cash transactions match this filter.</td></tr>
                                            @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                                @if($transactions->hasPages())
                                    <div class="card-footer bg-white">
                                        {{ $transactions->links() }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
@endsection
