@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Title Header -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="page-title-box">
                                <h1 class="page-title text-dark">Gift Card Sell Transactions</h1>
                                <p class="text-muted">Monitor and inspect automated provider trades (Sogo)</p>
                            </div>
                        </div>
                    </div>

                    <!-- Stats Cards Row -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card stats-card border-left-info shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Total Submissions</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($total_trades) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-success shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Total Completed Payouts</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">₦{{ number_format($total_payout, 2) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-warning shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Pending Evaluation</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($pending_trades) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-danger shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Declined / Failed</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($failed_trades) }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Date & Status Filter Box -->
                    <div class="row mb-4">
                        <div class="col-md-12">
                            <div class="card border-0 shadow-sm">
                                <div class="card-body">
                                    <div class="row align-items-end">
                                        <div class="col-md-3">
                                            <label class="form-label fw-bold">Start Date</label>
                                            <input type="date" id="start_date" class="form-control">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-bold">End Date</label>
                                            <input type="date" id="end_date" class="form-control">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-bold">Status</label>
                                            <select id="status_filter" class="form-select">
                                                <option value="all">All Statuses</option>
                                                <option value="pending">Pending Evaluation</option>
                                                <option value="completed">Completed / Paid</option>
                                                <option value="failed">Failed / Cancelled</option>
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <button id="filter-btn" class="btn btn-primary px-3"><i class="uil-filter"></i> Filter</button>
                                            <button id="reset-btn" class="btn btn-light px-3"><i class="uil-refresh"></i> Reset</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Gift Cards DataTable -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <table id="gc-datatable" class="table table-hover dt-responsive nowrap w-100">
                                <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>User</th>
                                    <th>Card Details</th>
                                    <th>Face Value</th>
                                    <th>Payout Amount</th>
                                    <th>Status</th>
                                    <th>Submitted Date</th>
                                    <th>Actions</th>
                                </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Audit & Inspection Modal -->
                    <div class="modal fade" id="gcDetailModal" tabindex="-1" role="dialog" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header bg-light">
                                    <h5 class="modal-title text-dark">
                                        <i class="uil-gift text-primary me-1"></i> Trade Inspection & Sogo Payload Logs
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-hidden="true"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="row g-3">
                                        <div class="col-md-6 border-end">
                                            <h6 class="text-primary fw-bold mb-3"><i class="uil-info-circle me-1"></i> Transaction Identifiers</h6>
                                            <p class="mb-2"><strong>Reference:</strong> <span id="modal-ref" class="code bg-light px-2 py-1 rounded"></span></p>
                                            <p class="mb-2"><strong>User:</strong> <span id="modal-user"></span></p>
                                            <p class="mb-2"><strong>Card Brand:</strong> <span id="modal-brand" class="fw-bold"></span></p>
                                            <p class="mb-2"><strong>Card Variant:</strong> <span id="modal-variant"></span></p>
                                            <p class="mb-2"><strong>Calculated Payout:</strong> <span id="modal-payout" class="text-success fw-bold"></span></p>
                                            <p class="mb-2"><strong>Submitted On:</strong> <span id="modal-created"></span></p>
                                        </div>

                                        <div class="col-md-6">
                                            <h6 class="text-primary fw-bold mb-3"><i class="uil-file-shield-alt me-1"></i> Submitted Assets / Code</h6>
                                            <div id="modal-code-container" class="mb-3 d-none">
                                                <label class="form-label fw-bold">E-Code String / Pin:</label>
                                                <div class="input-group">
                                                    <input type="text" id="modal-code-val" class="form-control bg-light" readonly>
                                                </div>
                                            </div>

                                            <div id="modal-image-container" class="d-none">
                                                <label class="form-label fw-bold">Uploaded Card Asset:</label>
                                                <div>
                                                    <a id="modal-image-link" href="#" target="_blank">
                                                        <img id="modal-image-img" src="" class="img-fluid rounded border" style="max-height: 180px;" alt="Card Image">
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <hr class="my-3">

                                    <!-- Provider Response JSON Audit -->
                                    <div class="row">
                                        <div class="col-md-12">
                                            <h6 class="text-dark fw-bold mb-2"><i class="uil-brackets-curly me-1"></i> Provider (Sogo) Raw Payload Log</h6>
                                            <pre id="modal-provider-json" class="bg-dark text-light p-3 rounded" style="max-height: 220px; overflow-y: auto; font-size: 12px;"></pre>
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
        .border-left-danger { border-left: 4px solid #dc3545 !important; }
        .text-xs { font-size: 0.75rem; }
        .text-gray-800 { color: #5a5c69 !important; }
    </style>

    @push('scripts')
        <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

        <script>
            $(document).ready(function () {
                var table = $('#gc-datatable').DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: {
                        url: "{{ route('admin.giftcards.data') }}",
                        type: 'GET',
                        data: function (d) {
                            d.status = $('#status_filter').val();
                            d.start_date = $('#start_date').val();
                            d.end_date = $('#end_date').val();
                        }
                    },
                    order: [[6, 'desc']],
                    columns: [
                        { data: 'transaction_reference', name: 'transaction_reference' },
                        {
                            data: 'user',
                            render: function(data) {
                                return `<strong>${data.name}</strong><br><small class="text-muted">${data.email}</small>`;
                            }
                        },
                        {
                            data: 'card_info',
                            render: function(data) {
                                return `<strong>${data.name}</strong> (${data.country})<br><small class="text-muted">${data.type} - ${data.sub_type}</small>`;
                            }
                        },
                        { data: 'face_value', name: 'payload' },
                        { data: 'amount', name: 'amount' },
                        { data: 'status', name: 'status' },
                        { data: 'created_at', name: 'created_at' },
                        { data: 'actions', orderable: false, searchable: false },
                    ],
                    pageLength: 25,
                    scrollX: true,
                });

                $('#filter-btn').on('click', function(e) { e.preventDefault(); table.draw(); });
                $('#reset-btn').on('click', function(e) {
                    e.preventDefault();
                    $('#start_date').val('');
                    $('#end_date').val('');
                    $('#status_filter').val('all');
                    table.draw();
                });

                $('#gc-datatable tbody').on('click', '.view-gc-details', function () {
                    const btn = $(this);
                    const payload = btn.data('payload') || {};
                    const providerResp = btn.data('providerResponse') || {};

                    $('#modal-ref').text(btn.data('ref'));
                    $('#modal-user').html(`<strong>${btn.data('userName')}</strong> (${btn.data('userEmail')})`);
                    $('#modal-brand').text(providerResp?.data?.card_name || payload?.slug || 'N/A');
                    $('#modal-variant').text(`${payload?.card_type || 'N/A'} - ${payload?.sub_type || 'No Receipt'}`);
                    $('#modal-payout').text(btn.data('payout'));
                    $('#modal-created').text(btn.data('created'));

                    // E-Code Code Rendering
                    if (payload.code) {
                        $('#modal-code-val').val(payload.code);
                        $('#modal-code-container').removeClass('d-none');
                    } else {
                        $('#modal-code-container').addClass('d-none');
                    }

                    // Physical Card Image Rendering
                    const image = btn.data('image');
                    if (image) {
                        const imgUrl = image.startsWith('http') ? image : `/${image}`;
                        $('#modal-image-img').attr('src', imgUrl);
                        $('#modal-image-link').attr('href', imgUrl);
                        $('#modal-image-container').removeClass('d-none');
                    } else {
                        $('#modal-image-container').addClass('d-none');
                    }

                    // Format and render raw JSON provider log
                    $('#modal-provider-json').text(JSON.stringify(providerResp, null, 2));

                    $('#gcDetailModal').modal('show');
                });
            });
        </script>
    @endpush
@endsection
