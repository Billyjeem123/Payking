@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-3">
                        <div class="col-12">
                            <div class="page-title-box d-flex justify-content-between align-items-center">
                                <div>
                                    <h4 class="page-title mb-1">Naira Card Transactions</h4>
                                    <p class="text-muted mb-0">Real-time authorization holds, settled POS/ATM/online spend, and card refunds.</p>
                                </div>
                                <div class="d-flex gap-2">
                                    <a href="{{ route('naira-cards.index') }}" class="btn btn-outline-secondary btn-sm">
                                        <i class="ri-bank-card-line me-1"></i> All Naira Cards
                                    </a>
                                    <a href="{{ route('naira-cards.settings') }}" class="btn btn-primary btn-sm">
                                        <i class="ri-settings-3-line me-1"></i> Fees &amp; Config
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Stats Cards -->
                    <div class="row mb-3">
                        <div class="col-md-6 col-xl-3">
                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <h6 class="text-muted fw-normal mb-0">Total Transactions</h6>
                                        <i class="ri-exchange-line text-primary" style="font-size: 1.4rem;"></i>
                                    </div>
                                    <h3 class="mb-0">{{ number_format($stats['total'] ?? 0) }}</h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 col-xl-3">
                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <h6 class="text-muted fw-normal mb-0">Completed</h6>
                                        <i class="ri-checkbox-circle-line text-success" style="font-size: 1.4rem;"></i>
                                    </div>
                                    <h3 class="mb-0 text-success">{{ number_format($stats['completed'] ?? 0) }}</h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 col-xl-3">
                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <h6 class="text-muted fw-normal mb-0">Pending Holds</h6>
                                        <i class="ri-time-line text-warning" style="font-size: 1.4rem;"></i>
                                    </div>
                                    <h3 class="mb-0 text-warning">{{ number_format($stats['pending'] ?? 0) }}</h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 col-xl-3">
                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <h6 class="text-muted fw-normal mb-0">Completed Volume</h6>
                                        <i class="ri-money-dollar-circle-line text-info" style="font-size: 1.4rem;"></i>
                                    </div>
                                    <h3 class="mb-0">₦{{ number_format((float) ($stats['total_amount'] ?? 0), 2) }}</h3>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Filters & Ledger Table -->
                    <div class="card shadow-sm">
                        <div class="card-header bg-light">
                            <form method="GET" action="{{ route('naira-cards.transactions') }}" class="row g-2 align-items-center">
                                <div class="col-md-4">
                                    <input type="text" name="search" value="{{ request('search') }}"
                                           class="form-control form-control-sm"
                                           placeholder="Search transaction ID, merchant, user name or email...">
                                </div>
                                <div class="col-md-2">
                                    <select name="status" class="form-select form-select-sm">
                                        <option value="">All Statuses</option>
                                        <option value="completed" {{ request('status') === 'completed' ? 'selected' : '' }}>Completed</option>
                                        <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending Hold</option>
                                        <option value="refunded" {{ request('status') === 'refunded' ? 'selected' : '' }}>Refunded</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <select name="type" class="form-select form-select-sm">
                                        <option value="">All Types</option>
                                        <option value="purchase" {{ request('type') === 'purchase' ? 'selected' : '' }}>Purchase</option>
                                        <option value="refund" {{ request('type') === 'refund' ? 'selected' : '' }}>Refund</option>
                                    </select>
                                </div>
                                <div class="col-md-4 d-flex gap-2">
                                    <button type="submit" class="btn btn-primary btn-sm">
                                        <i class="ri-search-line me-1"></i> Filter
                                    </button>
                                    <a href="{{ route('naira-cards.transactions') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                                </div>
                            </form>
                        </div>

                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                    <tr>
                                        <th>Reference / Auth ID</th>
                                        <th>Cardholder</th>
                                        <th>Card</th>
                                        <th>Merchant &amp; Channel</th>
                                        <th>Amount / Fee</th>
                                        <th>Total</th>
                                        <th>Type</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                        <th class="text-end">Payload</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @forelse($transactions as $txn)
                                        <tr>
                                            <td>
                                                <code class="small d-block">{{ $txn->transaction_id ?? '—' }}</code>
                                                @if($txn->authorization_id)
                                                    <small class="text-muted">Auth: {{ $txn->authorization_id }}</small>
                                                @endif
                                            </td>
                                            <td>
                                                @if($txn->user)
                                                    <strong>{{ $txn->user->first_name }} {{ $txn->user->last_name }}</strong>
                                                    <small class="text-muted d-block">{{ $txn->user->email }}</small>
                                                @else
                                                    <span class="text-muted">User #{{ $txn->user_id }}</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if($txn->card)
                                                    <a href="{{ route('naira-cards.show', $txn->card->id) }}" class="fw-semibold text-primary">
                                                        {{ $txn->card->mask ?? $txn->card_id }}
                                                    </a>
                                                    <small class="text-muted d-block">{{ ucfirst($txn->card->type ?? '') }} {{ $txn->card->brand ?? '' }}</small>
                                                @else
                                                    <code class="small">{{ $txn->card_id }}</code>
                                                @endif
                                            </td>
                                            <td>
                                                <span class="fw-semibold d-block">{{ $txn->merchant_name ?? 'N/A' }}</span>
                                                <small class="text-muted text-uppercase">{{ $txn->channel ?? 'CARD' }}</small>
                                            </td>
                                            <td>
                                                <span>₦{{ number_format((float) $txn->amount, 2) }}</span>
                                                @if((float) $txn->fee > 0)
                                                    <small class="text-muted d-block">Fee: ₦{{ number_format((float) $txn->fee, 2) }}</small>
                                                @endif
                                            </td>
                                            <td><strong>₦{{ number_format((float) $txn->total_amount, 2) }}</strong></td>
                                            <td>
                                                <span class="badge bg-{{ $txn->type === 'refund' ? 'info text-dark' : 'primary' }}">
                                                    {{ ucfirst($txn->type ?? 'purchase') }}
                                                </span>
                                            </td>
                                            <td>
                                                @php
                                                    $statusBadge = match (strtolower((string) $txn->status)) {
                                                        'completed' => 'bg-success',
                                                        'pending'   => 'bg-warning text-dark',
                                                        'refunded'  => 'bg-secondary',
                                                        default     => 'bg-danger',
                                                    };
                                                @endphp
                                                <span class="badge {{ $statusBadge }}">{{ ucfirst($txn->status) }}</span>
                                            </td>
                                            <td><small>{{ $txn->created_at?->format('M d, Y H:i') ?? 'N/A' }}</small></td>
                                            <td class="text-end">
                                                <button type="button"
                                                        class="btn btn-outline-dark btn-sm py-0 px-2 view-txn-payload-btn"
                                                        data-payload="{{ base64_encode(json_encode($txn->payload ?? ['message' => 'No payload recorded'])) }}">
                                                    <i class="ri-eye-line"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="10" class="text-center text-muted py-4">
                                                No Naira card transactions recorded yet.
                                            </td>
                                        </tr>
                                    @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        @if($transactions->hasPages())
                            <div class="card-footer bg-white">
                                {{ $transactions->withQueryString()->links() }}
                            </div>
                        @endif
                    </div>

                </div>
            </div>
        </div>
    </div>

    <!-- Payload Modal -->
    <div class="modal fade" id="txnPayloadModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title"><i class="ri-code-s-slash-line me-1"></i> Card Transaction Webhook Payload</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <pre id="txn-payload-json" class="bg-dark text-light p-3 rounded mb-0" style="max-height: 420px; overflow-y: auto;"></pre>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            document.querySelectorAll('.view-txn-payload-btn').forEach(btn => {
                btn.addEventListener('click', function () {
                    const encoded = this.getAttribute('data-payload');
                    const pre = document.getElementById('txn-payload-json');
                    try {
                        const parsed = JSON.parse(atob(encoded));
                        pre.textContent = JSON.stringify(parsed, null, 2);
                    } catch (e) {
                        pre.textContent = encoded;
                    }
                    new bootstrap.Modal(document.getElementById('txnPayloadModal')).show();
                });
            });
        </script>
    @endpush
@endsection
