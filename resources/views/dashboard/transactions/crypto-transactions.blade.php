@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Header -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="page-title-box">
                                <h1 class="page-title text-dark">{{ $page_title ?? 'Crypto-to-Cash Conversions' }}</h1>
                            </div>
                        </div>
                    </div>

                    <!-- Enhanced Summary Stats Cards -->
                    <div class="row mb-4">
                        <div class="col-md-20 col-lg-2">
                            <div class="card stats-card border-left-success shadow-sm">
                                <div class="card-body p-3">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Successful Liquidations</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($total_conversions) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-20 col-lg-2">
                            <div class="card stats-card border-left-info shadow-sm">
                                <div class="card-body p-3">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Total Net Payout</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">₦{{ number_format($total_net_payout, 2) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-20 col-lg-2">
                            <div class="card stats-card border-left-warning shadow-sm">
                                <div class="card-body p-3">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Platform Revenue (Charges)</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">₦{{ number_format($total_charges_earned, 2) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-20 col-lg-3">
                            <div class="card stats-card border-left-primary shadow-sm">
                                <div class="card-body p-3">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Settlement Routes</div>
                                    <div class="small text-muted mt-1">
                                        <i class="uil-bank text-info"></i> Bank: <strong>₦{{ number_format($total_external_bank, 2) }}</strong><br>
                                        <i class="uil-wallet text-primary"></i> Wallet: <strong>₦{{ number_format($total_inapp_wallet, 2) }}</strong>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-20 col-lg-3">
                            <div class="card stats-card border-left-danger shadow-sm">
                                <div class="card-body p-3">
                                    <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Pending / Flagged / Failed</div>
                                    <div class="small text-muted mt-1">
                                        Pending: <strong>{{ number_format($pending_count) }}</strong> &nbsp;|&nbsp;
                                        <a href="{{ route('crypto.transactions.flagged') }}" class="text-warning fw-bold">Flagged: {{ number_format($flagged_count ?? 0) }}</a><br>
                                        Failed/Refunded: <strong>{{ number_format($failed_count) }}</strong>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Date Filter Card -->
                    <div class="row mb-4">
                        <div class="col-md-12">
                            <div class="card border-0 shadow-sm">
                                <div class="card-body">
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-2">
                                            <label class="form-label fw-bold">Start Date</label>
                                            <input type="date" id="start_date" class="form-control">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label fw-bold">End Date</label>
                                            <input type="date" id="end_date" class="form-control">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label fw-bold">Settlement Route</label>
                                            <select id="route_filter" class="form-select">
                                                <option value="all">All Routes</option>
                                                <option value="crypto_offramp_bank">External Bank</option>
                                                <option value="crypto_offramp">In-App Wallet</option>
                                            </select>
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label fw-bold">Provider</label>
                                            <select id="provider_filter" class="form-select">
                                                <option value="all">All Providers</option>
                                                <option value="breet">Breet</option>
                                                <option value="sogo">Sogo Africa</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <button id="filter-btn" class="btn btn-primary px-4"><i class="uil-filter"></i> Filter</button>
                                            <button id="reset-btn" class="btn btn-light px-4"><i class="uil-refresh"></i> Reset</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Crypto Transactions Table -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <table id="crypto-datatable" class="table table-hover dt-responsive nowrap w-100">
                                <thead>
                                <tr>
                                    <th>Transaction ID</th>
                                    <th>User</th>
                                    <th>Asset Deposited</th>
                                    <th>Financial Breakdown</th>
                                    <th>Settlement Route</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                    <th>Actions</th>
                                </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Enhanced Transaction Detail Modal -->
                    <div class="modal fade" id="transactionDetailModal" tabindex="-1" role="dialog"
                         aria-labelledby="transactionDetailModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header bg-light">
                                    <h4 class="modal-title text-dark" id="transactionDetailModalLabel">
                                        <i class="uil-bitcoin-circle text-warning me-1"></i> Crypto Conversion Audit Details
                                    </h4>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-hidden="true"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="row">
                                        <!-- Left Column: Identifiers & Route -->
                                        <div class="col-md-6 border-end">
                                            <h6 class="text-primary font-weight-bold">Transaction Overview</h6>
                                            <hr class="mt-1 mb-2">
                                            <p><strong>Transaction ID:</strong> <span id="txn-id" class="text-muted"></span></p>
                                            <p><strong>Tx Reference / Hash:</strong> <br><code id="txn-ref" class="text-dark bg-light px-2 py-1 rounded"></code></p>
                                            <p><strong>User:</strong> <span id="txn-user"></span></p>
                                            <p><strong>Email:</strong> <span id="txn-email"></span></p>
                                            <p><strong>Provider:</strong> <span id="txn-provider" class="badge bg-secondary"></span></p>
                                            <p><strong>Settlement Channel:</strong> <span id="txn-route-badge"></span></p>
                                            <div id="fallback-warning-box" class="d-none alert alert-warning py-1 px-2 mt-2">
                                                <small><i class="uil-exclamation-triangle me-1"></i> <strong>Fallback Triggered:</strong> External bank transfer failed; funds were credited to user's internal wallet.</small>
                                            </div>
                                        </div>

                                        <!-- Right Column: Financial Breakdown -->
                                        <div class="col-md-6">
                                            <h6 class="text-primary font-weight-bold">Financial & Revenue Breakdown</h6>
                                            <hr class="mt-1 mb-2">
                                            <p><strong>Asset Deposited:</strong> <span id="txn-asset-info" class="badge bg-dark text-white font-weight-bold"></span></p>
                                            <p><strong>Network:</strong> <span id="txn-network" class="badge bg-info"></span></p>
                                            <p><strong>Gross NGN Equivalent:</strong> ₦<span id="txn-gross" class="fw-bold"></span></p>
                                            <p><strong>Platform Fee (Charges):</strong> <span class="text-danger fw-bold">-₦<span id="txn-charges"></span></span></p>
                                            <p><strong>Net User Payout:</strong> <span class="text-success fw-bold">₦<span id="txn-net"></span></span></p>
                                            <hr class="my-2">
                                            <p><strong>Wallet Before:</strong> ₦<span id="txn-before"></span></p>
                                            <p><strong>Wallet After:</strong> ₦<span id="txn-after"></span></p>
                                            <p><strong>Status:</strong> <span class="badge" id="txn-status-badge"></span></p>
                                        </div>
                                    </div>

                                    <div class="row mt-3">
                                        <div class="col-12">
                                            <p><strong>Description:</strong> <span id="txn-description"></span></p>
                                            <p><strong>Created:</strong> <span id="txn-created"></span> | <strong>Updated:</strong> <span id="txn-updated"></span></p>
                                        </div>
                                    </div>

                                    <!-- Provider Response Section -->
                                    <div class="row mt-3">
                                        <div class="col-12">
                                            <h6 class="text-dark"><strong>Webhook / Provider Payload:</strong></h6>
                                            <div class="bg-dark text-light p-3 rounded">
                                                <pre class="text-success m-0" style="white-space: pre-wrap; font-size: 0.85rem;"><code id="txn-response"></code></pre>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <style>
        .stats-card { transition: transform 0.2s; }
        .stats-card:hover { transform: translateY(-2px); }
        .border-left-success { border-left: 4px solid #28a745 !important; }
        .border-left-info { border-left: 4px solid #17a2b8 !important; }
        .border-left-warning { border-left: 4px solid #ffc107 !important; }
        .border-left-primary { border-left: 4px solid #007bff !important; }
        .border-left-danger { border-left: 4px solid #dc3545 !important; }
        .text-xs { font-size: 0.75rem; }
        .text-gray-800 { color: #5a5c69 !important; }
        @media (min-width: 992px) {
            .col-lg-20 { flex: 0 0 20%; max-width: 20%; }
        }
    </style>

    @push('scripts')
        <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

        <script>
            $(document).ready(function () {
                var currentStatus = "{{ $current_status ?? 'all' }}";

                var table = $('#crypto-datatable').DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: {
                        url: "{{ route('crypto.transactions.data') }}",
                        type: 'GET',
                        data: function (d) {
                            d.status = currentStatus;
                            d.start_date = $('#start_date').val();
                            d.end_date = $('#end_date').val();
                            d.route = $('#route_filter').val();
                            d.provider = $('#provider_filter').val();
                        }
                    },
                    order: [[6, 'desc']],
                    columns: [
                        { data: 'id', name: 'id' },
                        {
                            data: 'user',
                            render: function(data) {
                                return `<strong>${data.name}</strong><br><small class="text-muted">${data.email}</small>`;
                            }
                        },
                        {
                            data: 'crypto_details',
                            render: function(data) {
                                const usdLine = data.amount_usd ? ` · <span class="text-success">$${data.amount_usd}</span>` : '';
                                return `<span class="fw-semibold text-dark font-monospace">${data.crypto_amount}</span> <span class="badge bg-dark">${data.asset}</span>
                                    <small class="d-block text-muted">Net: ${data.network}${usdLine}</small>`;
                            }
                        },
                        {
                            data: 'amount_formatted',
                            render: function(data) {
                                return `<div>
                                    <span class="text-muted small">Gross: ₦${data.gross}</span><br>
                                    <span class="text-danger small">Fee: -₦${data.charges}</span><br>
                                    <strong class="text-success">Net: ₦${data.net}</strong>
                                </div>`;
                            }
                        },
                        {
                            data: 'payout_route',
                            render: function(data) {
                                let html = `<span class="badge ${data.badge}"><i class="${data.icon} me-1"></i> ${data.type}</span>`;
                                if (data.bank) {
                                    const bankLabel = data.bank_name ? `${data.bank_name} · ${data.bank}` : data.bank;
                                    html += `<small class="d-block text-muted mt-1">${bankLabel}</small>`;
                                }
                                return html;
                            }
                        },
                        { data: 'status', name: 'status' },
                        { data: 'created_at', name: 'created_at' },
                        { data: 'actions', orderable: false, searchable: false },
                    ],
                    pageLength: 25,
                    lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
                    deferRender: true,
                    scrollX: true,
                    language: {
                        processing: '<i class="fas fa-spinner fa-spin fa-2x"></i>',
                        emptyTable: '<div class="text-muted py-5 text-center"><h5>No crypto conversions found</h5></div>'
                    }
                });

                $('#filter-btn').on('click', function(e) {
                    e.preventDefault();
                    table.draw();
                });

                $('#reset-btn').on('click', function(e) {
                    e.preventDefault();
                    $('#start_date').val('');
                    $('#end_date').val('');
                    $('#route_filter').val('all');
                    $('#provider_filter').val('all');
                    table.draw();
                });

                $('#crypto-datatable tbody').on('click', '.view-transaction', function () {
                    const button = $(this);

                    $('#txn-id').text('#TXN' + button.data('id'));
                    $('#txn-ref').text(button.data('txHash') || button.data('reference'));
                    $('#txn-user').text(button.data('user'));
                    $('#txn-email').text(button.data('email'));
                    $('#txn-provider').text(button.data('provider'));

                    $('#txn-gross').text(button.data('gross'));
                    $('#txn-charges').text(button.data('charges'));
                    $('#txn-net').text(button.data('net'));

                    $('#txn-before').text(button.data('before'));
                    $('#txn-after').text(button.data('after'));
                    $('#txn-description').text(button.data('description'));
                    $('#txn-created').text(button.data('created'));
                    $('#txn-updated').text(button.data('updated'));

                    $('#txn-asset-info').text(`${button.data('cryptoAmount')} ${button.data('asset')}`);
                    $('#txn-network').text(button.data('network'));

                    // Route Badge & Fallback Warning
                    const isFallback = button.data('fallback') === 'yes';
                    const category = button.data('category');
                    const routeBadge = $('#txn-route-badge');

                    if (isFallback) {
                        routeBadge.attr('class', 'badge bg-warning text-dark').text('In-App Wallet (Fallback)');
                        $('#fallback-warning-box').removeClass('d-none');
                    } else if (category === 'crypto_offramp_bank') {
                        routeBadge.attr('class', 'badge bg-info').text('External Bank Payout');
                        $('#fallback-warning-box').addClass('d-none');
                    } else {
                        routeBadge.attr('class', 'badge bg-primary').text('In-App Wallet Credit');
                        $('#fallback-warning-box').addClass('d-none');
                    }

                    // Status Badge Styling
                    const statusBadge = $('#txn-status-badge');
                    const status = (button.data('status') || '').toLowerCase();
                    statusBadge.text(status.charAt(0).toUpperCase() + status.slice(1));
                    statusBadge.removeClass('bg-success bg-warning bg-danger text-dark');

                    if (status === 'successful' || status === 'completed') {
                        statusBadge.addClass('bg-success');
                    } else if (status === 'pending' || status === 'flagged') {
                        statusBadge.addClass('bg-warning text-dark');
                    } else {
                        statusBadge.addClass('bg-danger');
                    }

                    // Raw Provider JSON
                    let response = button.data('providerResponse');
                    try {
                        let parsed = response;
                        if (typeof parsed === 'string' && parsed.trim() !== '') {
                            parsed = JSON.parse(parsed);
                            if (typeof parsed === 'string') parsed = JSON.parse(parsed);
                        }
                        if (typeof parsed === 'object' && parsed !== null) {
                            $('#txn-response').text(JSON.stringify(parsed, null, 4));
                        } else {
                            $('#txn-response').text(parsed || 'No provider response recorded.');
                        }
                    } catch (e) {
                        $('#txn-response').text(response || 'No provider response recorded.');
                    }

                    $('#transactionDetailModal').modal('show');
                });

                $(document).on('click', '.resolve-flagged-btn', function () {
                    const btn = $(this);
                    const url = btn.data('url');
                    const ref = btn.data('ref');

                    if (!confirm(`Pay Breet's resolution fee to release flagged deposit ${ref} immediately?`)) {
                        return;
                    }

                    btn.prop('disabled', true).text('Resolving...');

                    fetch(url, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                        .then(res => res.json())
                        .then(data => {
                            alert(data.message || (data.success ? 'Resolved successfully.' : 'Failed to resolve.'));
                            if (data.success) {
                                $('#crypto-datatable').DataTable().ajax.reload(null, false);
                            } else {
                                btn.prop('disabled', false).html('<i class="uil-check-circle"></i> Resolve w/ Fee');
                            }
                        })
                        .catch(err => {
                            alert('Error resolving deposit: ' + err.message);
                            btn.prop('disabled', false).html('<i class="uil-check-circle"></i> Resolve w/ Fee');
                        });
                });
            });
        </script>
    @endpush
@endsection
