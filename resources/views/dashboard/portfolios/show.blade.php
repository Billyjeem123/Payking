@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-3 mt-2">
                        <div class="col-md-12 d-flex justify-content-between align-items-center">
                            <div>
                                <h2 class="page-title text-dark">{{ $user->name }}</h2>
                                <p class="text-muted mb-0">{{ $user->email }} \vert{} Registered: {{$user->created_at->format('M d, Y') }}</p>
                            </div>
                            <a href="{{ route('admin.users.portfolios.index') }}" class="btn btn-secondary btn-sm">
                                <i class="uil-arrow-left me-1"></i> Back to Portfolios
                            </a>
                        </div>
                    </div>

                    <!-- Balance Breakdown Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card shadow-sm border-0 p-3 bg-light">
                                <small class="text-muted fw-bold text-uppercase">Main Wallet Balance</small>
                                <h3 class="fw-bold mb-0 text-dark">₦{{ number_format($mainWallet->amount ?? 0, 2) }}</h3>
                                <small class="text-muted">Liquid operational funds</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card shadow-sm border-0 p-3 bg-warning text-dark">
                                <small class="fw-bold text-uppercase">Locked Capital</small>
                                <h3 class="fw-bold mb-0">₦{{ number_format($invWallet->locked_balance, 2) }}</h3>
                                <small>Tied up in running plans</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card shadow-sm border-0 p-3 bg-success text-white">
                                <small class="fw-bold text-uppercase">Available Yield Balance</small>
                                <h3 class="fw-bold mb-0">₦{{ number_format($invWallet->balance, 2) }}</h3>
                                <small class="text-white-50">Matured yield ready to transfer</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card shadow-sm border-0 p-3 bg-info text-white">
                                <small class="fw-bold text-uppercase">Total Lifetime ROI</small>
                                <h3 class="fw-bold mb-0">₦{{ number_format($invWallet->total_roi_earned, 2) }}</h3>
                                <small class="text-white-50">Cumulative profits earned</small>
                            </div>
                        </div>
                    </div>

                    <!-- Subscriptions Table -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light">
                                    <h4 class="card-title mb-0">Subscribed Plans History</h4>
                                </div>
                                <div class="card-body p-0">
                                    <table class="table table-hover align-middle mb-0">
                                        <thead class="table-light">
                                        <tr>
                                            <th>Reference</th>
                                            <th>Plan</th>
                                            <th>Capital</th>
                                            <th>ROI</th>
                                            <th>Total Payout</th>
                                            <th>Status</th>
                                            <th>Maturity Date</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @forelse($investments as $inv)
                                            <tr>
                                                <td><code>{{ $inv->reference }}</code></td>
                                                <td>{{ $inv->plan->name ?? 'N/A' }}</td>
                                                <td>₦{{ number_format($inv->amount, 2) }}</td>
                                                <td>₦{{ number_format($inv->expected_roi_amount, 2) }} ({{$inv->roi_percentage }}%)</td>
                                                <td class="fw-bold text-success">₦{{ number_format($inv->expected_total_return, 2) }}</td>
                                                <td>
                                                    <span class="badge bg-{{ $inv->status == 'active' ? 'success' : ($inv->status == 'pending' ? 'warning' : 'secondary') }}">
                                                        {{ strtoupper($inv->status) }}
                                                    </span>
                                                </td>
                                                <td>{{ $inv->maturity_date ? $inv->maturity_date->format('Y-m-d H:i') : 'N/A' }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="7" class="text-center py-3 text-muted">No subscriptions found.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Investment Ledger Logs -->
                    <div class="row">
                        <div class="col-md-12">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light">
                                    <h4 class="card-title mb-0">Investment Ledger Logs (`investment_transactions`)</h4>
                                </div>
                                <div class="card-body p-0">
                                    <table class="table table-sm table-hover mb-0">
                                        <thead>
                                        <tr>
                                            <th>Reference</th>
                                            <th>Type</th>
                                            <th>Category</th>
                                            <th>Amount</th>
                                            <th>Before &rarr; After</th>
                                            <th>Date</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @forelse($investmentLogs as $log)
                                            <tr>
                                                <td><code>{{ $log->transaction_reference }}</code></td>
                                                <td><span class="badge bg-{{ $log->type == 'credit' ? 'success' : 'danger' }}">{{ strtoupper($log->type) }}</span></td>
                                                <td><code>{{ $log->category }}</code></td>
                                                <td>₦{{ number_format($log->amount, 2) }}</td>
                                                <td>₦{{ number_format($log->amount_before, 2) }} &rarr; ₦{{ number_format($log->amount_after, 2) }}</td>
                                                <td>{{ $log->created_at->format('Y-m-d H:i') }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="6" class="text-center py-3 text-muted">No investment ledger logs recorded.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
@endsection
