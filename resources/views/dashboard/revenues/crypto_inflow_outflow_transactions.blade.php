@extends('dashboard.layout.sms')

@section('content')
    <style>
        .border-left-success { border-left: 4px solid #198754 !important; }
        .border-left-danger { border-left: 4px solid #dc3545 !important; }
        .border-left-warning { border-left: 4px solid #ffc107 !important; }
        .border-left-info { border-left: 4px solid #0dcaf0 !important; }
        pre { background: #212529; color: #f8f9fa; padding: 15px; border-radius: 6px; max-height: 400px; overflow-y: auto; }
    </style>

    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-4">
                        <div class="col-md-12">
                            <h1 class="page-title text-dark">Crypto Pipeline Matrix</h1>
                            <p class="text-muted">Comprehensive tracking of inbound wallet funding deposits, outbound payouts, and platform fee metrics</p>
                        </div>
                    </div>

                    <h5 class="text-uppercase fw-bold text-danger mb-3">Unified Execution Metrics</h5>
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card stats-card border-left-info shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Settled Deposits</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($successfulDepositsCount) }} txns</div>
                                    <small class="text-muted">Completed inbound blockchain deposits</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-success shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Settled Withdrawals</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($successfulWithdrawalsCount) }} txns</div>
                                    <small class="text-muted">Completed outbound payouts</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-warning shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">In-Flight Withdrawals</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($pendingWithdrawalsCount) }} txns</div>
                                    <small class="text-muted">Pending &amp; processing on Quidax</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-danger shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Failed / Reversed</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($failedWithdrawalsCount) }} txns</div>
                                    <small class="text-muted">Rejected or refunded withdrawals</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row mb-4">
                        <div class="col-md-7">
                            <div class="card shadow-sm h-100">
                                <div class="card-header bg-light"><h5 class="card-title mb-0">Asset Inventory Flow Matrix</h5></div>
                                <div class="card-body p-0">
                                    <table class="table table-striped table-hover mb-0 align-middle">
                                        <thead class="table-light">
                                        <tr>
                                            <th>Asset</th>
                                            <th>Flow Target</th>
                                            <th>Total Asset Volume</th>
                                            <th>Markup Earned</th>
                                            <th class="text-end">Log Count</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @forelse($assetMetrics as $asset)
                                            <tr>
                                                <td><span class="badge bg-dark fw-bold">{{ strtoupper($asset->asset) }}</span></td>
                                                <td>
                                                    @if(strtolower($asset->direction) === 'deposit' || strtolower($asset->direction) === 'crypto_deposit')
                                                        <span class="text-success fw-semibold"><i class="mdi mdi-arrow-down-bold"></i> INBOUND</span>
                                                    @else
                                                        <span class="text-danger fw-semibold"><i class="mdi mdi-arrow-up-bold"></i> OUTBOUND</span>
                                                    @endif
                                                </td>
                                                <td><strong>{{ number_format($asset->total_volume, 4) }}</strong> {{ strtoupper($asset->asset) }}</td>
                                                <td class="text-success fw-semibold">
                                                    {{ (float) $asset->total_charges > 0 ? number_format($asset->total_charges, 4) . ' ' . strtoupper($asset->asset) : '—' }}
                                                </td>
                                                <td class="text-end"><span class="badge bg-secondary">{{ $asset->transaction_count }} records</span></td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="text-center text-muted py-3">No active pipeline assets tracked yet.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-5">
                            <div class="card shadow-sm h-100">
                                <div class="card-header bg-light"><h5 class="card-title mb-0">Monthly Revenue Split Tracking</h5></div>
                                <div class="card-body p-0">
                                    <table class="table table-hover mb-0 align-middle">
                                        <thead class="table-light">
                                        <tr>
                                            <th>Timeline Period</th>
                                            <th class="text-end">Accrued Operational Revenue Cut</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @forelse($monthlyEarnings as $cohort)
                                            <tr>
                                                <td><strong>{{ Carbon\Carbon::parse($cohort->month . '-01')->format('F Y') }}</strong></td>
                                                <td class="text-end text-success fw-bold">{{ number_format($cohort->earnings, 4) }} {{ strtoupper($cohort->currency) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="2" class="text-center text-muted py-3">No payout fee historical metrics gathered.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-12">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title mb-0">Crypto Pipeline Core Ledger Logs</h4>
                                    <div class="d-flex gap-2">
                                        <select id="direction-filter" class="form-select form-select-sm w-auto">
                                            <option value="">All Flows (In / Out)</option>
                                            <option value="crypto_deposit">Deposits Only (Inbound)</option>
                                            <option value="crypto_withdrawal">Withdrawals Only (Outbound)</option>
                                        </select>
                                        <select id="currency-filter" class="form-select form-select-sm w-auto">
                                            <option value="">All Currencies</option>
                                            @foreach($availableServices as $wallet)
                                                <option value="{{ strtolower($wallet['serviceID']) }}">
                                                    {{ strtoupper($wallet['name']) }} Only
                                                </option>
                                            @endforeach
                                        </select>
                                        <select id="status-filter" class="form-select form-select-sm w-auto">
                                            <option value="">All Statuses</option>
                                            <option value="successful">Successful</option>
                                            <option value="processing">Processing</option>
                                            <option value="pending">Pending</option>
                                            <option value="failed">Failed</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <table id="crypto-datatable" class="table table-hover w-100">
                                        <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>Reference ID</th>
                                            <th>Account Holder</th>
                                            <th>Transfer Allocation Metrics</th>
                                            <th>Platform Markup Cut</th>
                                            <th>Operation Variant</th>
                                            <th>Network Status</th>
                                            <th>Timestamp</th>
                                            <th>Action</th>
                                        </tr>
                                        </thead>
                                        <tbody></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="payloadModal" data-bs-backdrop="static" tabindex="-1" aria-labelledby="payloadModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title" id="payloadModalLabel">Infrastructure Response Payload Analyzer</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted text-xs">Direct raw execution response parameters caught from server layer response nodes:</p>
                    <pre><code id="payload-json-renderer"></code></pre>
                </div>
                <div class="modal-body bg-light border-top text-end">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close Terminal</button>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
        <script>
            $(document).ready(function() {
                var table = $('#crypto-datatable').DataTable({
                    processing: true,
                    serverSide: true,
                    order: [[7, "desc"]],
                    ajax: {
                        url: '{{ route("crypto-transaction.data") }}',
                        data: function (d) {
                            d.currency = $('#currency-filter').val();
                            d.status = $('#status-filter').val();
                            d.direction = $('#direction-filter').val(); // 🎯 Connects the directional filter to request parameters
                        }
                    },
                    columns: [
                        { data: 'DT_RowIndex', name: 'id', orderable: false, searchable: false },
                        { data: 'transaction_reference', name: 'transaction_reference' },
                        { data: 'user', name: 'user_id' },
                        { data: 'amount', name: 'amount' },
                        { data: 'charges', name: 'charges' },
                        { data: 'category', name: 'category' },
                        { data: 'status', name: 'status' },
                        { data: 'created_at', name: 'created_at' },
                        { data: 'action', name: 'action', orderable: false, searchable: false }
                    ]
                });

                // Re-trigger visual layout draws when changes occur on any of the filters
                $('#currency-filter, #status-filter, #direction-filter').change(function() {
                    table.draw();
                });

                $(document).on('click', '.view-payload-btn', function() {
                    var rawData = $(this).attr('data-payload');
                    try {
                        var parsedData = JSON.parse(rawData);
                        var formattedJson = JSON.stringify(parsedData, null, 4);
                        $('#payload-json-renderer').text(formattedJson);
                    } catch (e) {
                        $('#payload-json-renderer').text(rawData);
                    }
                    var myModal = new bootstrap.Modal(document.getElementById('payloadModal'));
                    myModal.show();
                });
            });
        </script>
    @endpush
@endsection
