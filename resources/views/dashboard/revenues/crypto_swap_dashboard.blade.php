@extends('dashboard.layout.sms')

@section('content')
    <style>
        .border-left-info { border-left: 4px solid #0dcaf0 !important; }
        .border-left-purple { border-left: 4px solid #6f42c1 !important; }
        pre { background: #212529; color: #f8f9fa; padding: 15px; border-radius: 6px; max-height: 400px; overflow-y: auto; }
    </style>

    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-4">
                        <div class="col-md-12">
                            <h1 class="page-title text-dark">Crypto Liquidity Swap Desk</h1>
                            <p class="text-muted">Instant conversion ledger analyzing internal wallet flips across your user base</p>
                        </div>
                    </div>

                    <!-- Financial Summary Sections -->
                    <h5 class="text-uppercase fw-bold text-info mb-3">Swap Metrics Summary</h5>
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="card stats-card border-left-info shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Total Executed Swaps</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($totalSwapsCount) }} conversions completed</div>
                                    <small class="text-muted">Atomic crypto-to-crypto exchanges</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card stats-card border-left-purple shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Active Conversion Route Liquidity</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ $popularPairs->count() }} active routes tracked</div>
                                    <small class="text-muted">Quidax liquidity pool routes utilized</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row mb-4">
                        <!-- Left Panel: Outflow Volumes per Ticker Token Asset -->
                        <div class="col-md-7">
                            <div class="card shadow-sm h-100">
                                <div class="card-header bg-light"><h5 class="card-title mb-0">Asset Source Outflow Metrics</h5></div>
                                <div class="card-body p-0">
                                    <table class="table table-striped table-hover mb-0 align-middle">
                                        <thead class="table-light">
                                        <tr>
                                            <th>Source Asset</th>
                                            <th>Total Liquidated / Swapped Out</th>
                                            <th class="text-end">Times Swapped</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @forelse($assetSwapMetrics as $asset)
                                            <tr>
                                                <td><span class="badge bg-dark fw-bold">{{ strtoupper($asset->asset) }}</span></td>
                                                <td><strong>{{ number_format($asset->total_swapped_out, 4) }}</strong> {{ strtoupper($asset->asset) }}</td>
                                                <td class="text-end"><span class="badge bg-light text-dark border">{{ $asset->operational_count }} orders</span></td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="3" class="text-center text-muted py-3">No asset conversions executed yet.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Right Panel: High Volume Conversion Paths -->
                        <div class="col-md-5">
                            <div class="card shadow-sm h-100">
                                <div class="card-header bg-light"><h5 class="card-title mb-0">Hot Conversion Corridors</h5></div>
                                <div class="card-body p-0">
                                    <table class="table table-hover mb-0 align-middle">
                                        <thead class="table-light">
                                        <tr>
                                            <th>Trade Path Corridor</th>
                                            <th class="text-end">Popularity Volume Index</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @forelse($popularPairs as $pair)
                                            <tr>
                                                <td><strong class="text-primary">{{ $pair->trade_pair }}</strong></td>
                                                <td class="text-end fw-bold">{{ $pair->total_trades }} hits</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="2" class="text-center text-muted py-3">No active paths monitored.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Data Ledger Section -->
                    <div class="row">
                        <div class="col-12">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title mb-0">Core Conversion Swap History Logs</h4>
                                    <div class="d-flex gap-2">
                                        <!-- Dynamic Config Wallet Array Loading Dropdown Filter -->
                                        <select id="source-asset-filter" class="form-select form-select-sm w-auto">
                                            <option value="">All Source Assets</option>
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
                                    <table id="swap-datatable" class="table table-hover w-100">
                                        <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>Reference ID</th>
                                            <th>User Account</th>
                                            <th>Exchange Spread Parameters (From ➔ To)</th>
                                            <th>Operation Class</th>
                                            <th>Execution Status</th>
                                            <th>Date Executed</th>
                                            <th>Action Terminal</th>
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

    <!-- Payload Modal Renderer Module -->
    <div class="modal fade" id="payloadModal" data-bs-backdrop="static" tabindex="-1" aria-labelledby="payloadModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title" id="payloadModalLabel">Quidax Engine Response Payload Terminal</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted text-xs">Direct raw confirmation parameters saved during the exchange broadcast execution:</p>
                    <pre><code id="payload-json-renderer"></code></pre>
                </div>
                <div class="modal-body bg-light border-top text-end">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-with-model="close" data-bs-dismiss="modal">Close Terminal</button>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
        <script>
            $(document).ready(function() {
                var table = $('#swap-datatable').DataTable({
                    processing: true,
                    serverSide: true,
                    order: [[6, "desc"]],
                    ajax: {
                        url: '{{ route("crypto-swap.data") }}', // Standardize this matching route inside web.php
                        data: function (d) {
                            d.source_asset = $('#source-asset-filter').val();
                            d.status = $('#status-filter').val();
                        }
                    },
                    columns: [
                        { data: 'DT_RowIndex', name: 'id', orderable: false, searchable: false },
                        { data: 'transaction_reference', name: 'transaction_reference' },
                        { data: 'user', name: 'user_id' },
                        { data: 'amount', name: 'amount' },
                        { data: 'category', name: 'category' },
                        { data: 'status', name: 'status' },
                        { data: 'created_at', name: 'created_at' },
                        { data: 'action', name: 'action', orderable: false, searchable: false }
                    ]
                });

                $('#source-asset-filter, #status-filter').change(function() {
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
