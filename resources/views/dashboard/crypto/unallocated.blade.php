@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Header -->
                    <div class="row mb-2 pt-3 align-items-center">
                        <div class="col-md-6">
                            <h1 class="page-title text-dark">{{ $page_title ?? 'Unallocated Crypto Deposits' }}</h1>
                        </div>
                        <div class="col-md-6 text-end">
                            <a href="{{ route('crypto.transactions.all') }}" class="btn btn-outline-primary">
                                <i class="uil-bitcoin me-1"></i> View All Conversions
                            </a>
                        </div>
                    </div>

                    <!-- Summary Stats Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card stats-card border-left-danger shadow-sm">
                                <div class="card-body p-3">
                                    <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Pending Review</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($pending_review) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-warning shadow-sm">
                                <div class="card-body p-3">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Pending NGN Value</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">₦{{ number_format($total_ngn_value, 2) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-success shadow-sm">
                                <div class="card-body p-3">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Manually Resolved</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($manually_resolved) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-primary shadow-sm">
                                <div class="card-body p-3">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Unallocated Records</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($total_unallocated) }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Date & Status Filter Card -->
                    <div class="row mb-4">
                        <div class="col-md-12">
                            <div class="card border-0 shadow-sm">
                                <div class="card-body">
                                    <div class="row align-items-end">
                                        <div class="col-md-3">
                                            <label class="form-label fw-bold">Status Filter</label>
                                            <select id="status_filter" class="form-select">
                                                <option value="all">All Statuses</option>
                                                <option value="pending_review" selected>Pending Review</option>
                                                <option value="manually_resolved">Manually Resolved</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-bold">Start Date</label>
                                            <input type="date" id="start_date" class="form-control">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-bold">End Date</label>
                                            <input type="date" id="end_date" class="form-control">
                                        </div>
                                        <div class="col-md-3">
                                            <button id="filter-btn" class="btn btn-primary px-3 me-1"><i class="uil-filter"></i> Filter</button>
                                            <button id="reset-btn" class="btn btn-light px-3"><i class="uil-refresh"></i> Reset</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Unallocated Deposits Table -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="unallocated-datatable" class="table table-hover dt-responsive nowrap w-100">
                                    <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Event ID</th>
                                        <th>Deposit Tx Hash</th>
                                        <th>Asset & Amount</th>
                                        <th>NGN Settlement</th>
                                        <th>Unallocated Reason</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                        <th>Actions</th>
                                    </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Unallocated Detail Modal -->
                    <div class="modal fade" id="unallocatedModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header bg-light">
                                    <h4 class="modal-title text-dark">
                                        <i class="uil-question-circle text-warning me-1"></i> Unallocated Deposit Inspector
                                    </h4>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="p-3 bg-light rounded border mb-3">
                                        <div class="row">
                                            <div class="col-md-6 border-end">
                                                <p class="mb-1"><strong>Record ID:</strong> <span id="modal-rec-id" class="fw-bold">-</span></p>
                                                <p class="mb-1"><strong>Event ID:</strong> <span id="modal-event-id" class="font-monospace">-</span></p>
                                                <p class="mb-0"><strong>Deposit Tx Hash:</strong> <br><code id="modal-hash" class="text-primary bg-white px-2 py-1 rounded border">-</code></p>
                                            </div>
                                            <div class="col-md-6">
                                                <p class="mb-1"><strong>Asset / Network:</strong> <span id="modal-asset-info" class="badge bg-dark text-white font-weight-bold">-</span></p>
                                                <p class="mb-1"><strong>Net Settlement NGN:</strong> ₦<span id="modal-ngn-amount" class="fw-bold text-success">-</span></p>
                                                <p class="mb-1"><strong>Reason:</strong> <span id="modal-reason" class="badge bg-danger">-</span></p>
                                                <p class="mb-0"><strong>Status:</strong> <span id="modal-status" class="badge bg-secondary">-</span></p>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <p class="mb-1"><strong>Resolved By:</strong> <span id="modal-resolver" class="fw-bold text-dark">N/A</span></p>
                                        <p class="mb-0"><strong>Received Date:</strong> <span id="modal-created">-</span></p>
                                    </div>

                                    <h6 class="fw-bold text-dark mb-2"><i class="uil-brackets-curly text-success me-1"></i> Raw Ingestion Payload (`raw_payload`)</h6>
                                    <pre id="modal-payload-tree" class="p-3 bg-dark text-success rounded font-monospace fs-13 mb-0" style="max-height: 350px; overflow-y: auto;"></pre>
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
    </style>

    @push('scripts')
        <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

        <script>
            $(document).ready(function () {
                var table = $('#unallocated-datatable').DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: {
                        url: "{{ route('crypto.unallocated.data') }}",
                        type: 'GET',
                        data: function (d) {
                            d.status = $('#status_filter').val();
                            d.start_date = $('#start_date').val();
                            d.end_date = $('#end_date').val();
                        }
                    },
                    order: [[7, 'desc']],
                    columns: [
                        { data: 'id', name: 'id' },
                        { data: 'event_id', name: 'event_id' },
                        { data: 'deposit_tx_hash', name: 'deposit_tx_hash' },
                        { data: 'crypto_info', name: 'crypto_info', orderable: false, searchable: false },
                        { data: 'ngn_amount', name: 'ngn_amount' },
                        { data: 'reason', name: 'reason' },
                        { data: 'status', name: 'status' },
                        { data: 'created_at', name: 'created_at' },
                        { data: 'actions', orderable: false, searchable: false },
                    ],
                    pageLength: 25,
                    lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
                    scrollX: true,
                    deferRender: true
                });

                $('#filter-btn').on('click', function (e) {
                    e.preventDefault();
                    table.draw();
                });

                $('#reset-btn').on('click', function (e) {
                    e.preventDefault();
                    $('#status_filter').val('all');
                    $('#start_date').val('');
                    $('#end_date').val('');
                    table.draw();
                });

                $('#unallocated-datatable tbody').on('click', '.view-unallocated', function () {
                    const btn = $(this);

                    $('#modal-rec-id').text('#UNC-' + btn.data('id'));
                    $('#modal-event-id').text(btn.data('eventId'));
                    $('#modal-hash').text(btn.data('hash'));
                    $('#modal-asset-info').text(`${btn.data('cryptoAmount')} ${btn.data('asset')} (${btn.data('network')})`);
                    $('#modal-ngn-amount').text(btn.data('ngnAmount'));
                    $('#modal-reason').text(btn.data('reason'));
                    $('#modal-status').text(btn.data('status').toUpperCase());
                    $('#modal-resolver').text(btn.data('resolver') || 'N/A');
                    $('#modal-created').text(btn.data('created'));

                    let payload = btn.data('payload');
                    try {
                        let parsed = payload;
                        if (typeof parsed === 'string' && parsed.trim() !== '') {
                            parsed = JSON.parse(parsed);
                        }
                        $('#modal-payload-tree').text(JSON.stringify(parsed, null, 4));
                    } catch (e) {
                        $('#modal-payload-tree').text(payload || 'No raw payload available.');
                    }

                    $('#unallocatedModal').modal('show');
                });
            });
        </script>
    @endpush
@endsection
