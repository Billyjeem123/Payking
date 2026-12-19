@extends('dashboard.layout.sms')

@section('content')
    <style>
        .bg-purple { background-color: #6f42c1 !important; }
        pre { background: #212529; color: #f8f9fa; padding: 15px; border-radius: 6px; max-height: 400px; overflow-y: auto; }
        .text-xs { font-size: 11px; }
    </style>

    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-4">
                        <div class="col-md-12">
                            <h1 class="page-title text-dark">Crypto Pipeline Matrix</h1>
                            <p class="text-muted">Unified cross-platform auditing ledger (Korapay NGN Pools ⇄ Quidax Nodes)</p>
                        </div>
                    </div>

                    <!-- Global Financial Summary Cards Section -->
                    <h5 class="text-uppercase fw-bold text-primary mb-3">Revenue & Volume Metrics (True Ledger)</h5>
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <div class="card stats-card border-left-success shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Total Platform Profit (True Margin)</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">₦{{ number_format($totalPlatformEarnings, 2) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card stats-card border-left-info shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Gross Buy Inflow Volume</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">₦{{ number_format($totalBuyVolume, 2) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card stats-card border-left-purple shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Gross Sell Liquidation Volume</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">₦{{ number_format($totalSellVolume, 2) }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row mb-4">
                        <!-- Token Flow Distribution Metrics Table -->
                        <div class="col-md-7">
                            <div class="card shadow-sm h-100">
                                <div class="card-header bg-light"><h5 class="card-title mb-0">Asset Inventory Flow Split</h5></div>
                                <div class="card-body p-0">
                                    <table class="table table-striped table-hover mb-0 align-middle">
                                        <thead class="table-light">
                                        <tr>
                                            <th>Asset</th>
                                            <th>Total Bought</th>
                                            <th>Total Liquidated</th>
                                            <th>Profit Share (fee_charged)</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @forelse($assetMetrics as $asset)
                                            <tr>
                                                <td><span class="badge bg-dark fw-bold">{{ strtoupper($asset->asset) }}</span></td>
                                                <td>{{ number_format($asset->total_bought, 4) }} {{ strtoupper($asset->asset) }}</td>
                                                <td>{{ number_format($asset->total_sold, 4) }} {{ strtoupper($asset->asset) }}</td>
                                                <td class="text-success fw-bold">₦{{ number_format($asset->profit_generated, 2) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="4" class="text-center text-muted py-3">No active crypto records processed yet.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Month-Over-Month Profit Accumulation Trends -->
                        <div class="col-md-5">
                            <div class="card shadow-sm h-100">
                                <div class="card-header bg-light"><h5 class="card-title mb-0">Monthly Revenue Cohorts (True Margin)</h5></div>
                                <div class="card-body p-0">
                                    <table class="table table-hover mb-0 align-middle">
                                        <thead class="table-light">
                                        <tr>
                                            <th>Timeline Period</th>
                                            <th class="text-end">Platform Income Margin</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @forelse($monthlyEarnings as $cohort)
                                            <tr>
                                                <td><strong>{{ Carbon\Carbon::parse($cohort->month . '-01')->format('F Y') }}</strong></td>
                                                <td class="text-end text-success fw-bold">₦{{ number_format($cohort->earnings, 2) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="2" class="text-center text-muted py-3">No historical cohorts gathered.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Main Transaction Logs Ledger Layout -->
                    <div class="row">
                        <div class="col-12">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title mb-0">Crypto Core Transaction Auditing Logs</h4>
                                    <div class="d-flex gap-2">
                                        <select id="trade-type-filter" class="form-select form-select-sm w-auto">
                                            <option value="">All Operation Methods</option>
                                            <option value="buy">Buys Only (Fiat ➔ Crypto)</option>
                                            <option value="sell">Sells Only (Crypto ➔ Fiat)</option>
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
                                            <th>User Paid (Gross)</th>
                                            <th>Platform Profit (Margin)</th> <!-- Column 5 -->
                                            <th>Network Gas Fee</th>         <!-- Column 6 -->
                                            <th>Operation Variant</th>       <!-- Column 7 -->
                                            <th>Network Status</th>          <!-- Column 8 -->
                                            <th>Timestamp</th>               <!-- Column 9 -->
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

    <!-- Raw Payload Inspection Bootstrap Modal Module Component -->
    <div class="modal fade" id="payloadModal" data-bs-backdrop="static" tabindex="-1" aria-labelledby="payloadModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title" id="payloadModalLabel">Infrastructure Response Payload & Pricing Auditor</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 border-end">
                            <h6 class="fw-bold text-primary mb-2">Core API Provider Logging Output</h6>
                            <pre><code id="payload-json-renderer"></code></pre>
                        </div>
                        <div class="col-md-6">
                            <h6 class="fw-bold text-success mb-2">Internal Calculation & Pricing Engine</h6>
                            <pre><code id="pricing-json-renderer"></code></pre>
                        </div>
                    </div>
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
                    order: [[8, "desc"]], // Sorts cleanly by the created_at column index
                    ajax: {
                        url: '{{ route("crypto-exchange.data") }}',
                        data: function (d) {
                            d.trade_type = $('#trade-type-filter').val();
                            d.status = $('#status-filter').val();
                        }
                    },
                    columns: [
                        { data: 'DT_RowIndex', name: 'id', orderable: false, searchable: false },
                        { data: 'transaction_reference', name: 'transaction_reference' },
                        { data: 'user', name: 'user_id' },
                        { data: 'amount', name: 'amount' },
                        { data: 'platform_profit', name: 'platform_profit', orderable: false, searchable: false }, // Dedicated profit markup
                        { data: 'gas_fee', name: 'gas_fee', orderable: false, searchable: false },                 // Dedicated gas fee column
                        { data: 'category', name: 'category' },
                        { data: 'status', name: 'status' },
                        { data: 'created_at', name: 'created_at' },
                        { data: 'action', name: 'action', orderable: false, searchable: false }
                    ]
                });

                // Redraw table when filters are altered
                $('#trade-type-filter, #status-filter').change(function() {
                    table.draw();
                });

                // Decodes the Base64 data-payload payload securely and updates modal elements
                $(document).on('click', '.view-payload-btn', function() {
                    var base64Payload = $(this).attr('data-payload');

                    try {
                        // Decode Base64 string back to valid Unicode/JSON, then parse
                        var jsonString = atob(base64Payload);
                        var parsedData = JSON.parse(jsonString);

                        var ledgerBase = parsedData.ledger_base_log || {};
                        var pricingAudit = parsedData.audit_pricing_metadata || {};

                        // Double-decode safety in case DB parsing saved it nested stringified
                        if (typeof pricingAudit === 'string') {
                            pricingAudit = JSON.parse(pricingAudit);
                        }

                        // Format nicely as indented JSON trees
                        $('#payload-json-renderer').text(JSON.stringify(ledgerBase, null, 4));
                        $('#pricing-json-renderer').text(JSON.stringify(pricingAudit, null, 4));
                    } catch (e) {
                        console.error("Payload compilation error:", e);
                        $('#payload-json-renderer').text(base64Payload);
                        $('#pricing-json-renderer').text("Parsing error encountered: " + e.message);
                    }

                    var myModal = new bootstrap.Modal(document.getElementById('payloadModal'));
                    myModal.show();
                });
            });
        </script>
    @endpush
@endsection
