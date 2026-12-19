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
                                <h1 class="page-title text-dark">{{ $page_title ?? 'Visa Applications' }}</h1>
                            </div>
                        </div>
                    </div>

                    <!-- Stats Cards Row -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card stats-card border-left-success shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Total Applications</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($total_applications) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-info shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Total Fees Revenue</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">₦{{ number_format($total_revenue, 2) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-warning shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Pending Review</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($pending_review) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-danger shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Action Required</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($action_required) }}</div>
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
                                                <option value="payment_pending">Payment Pending</option>
                                                <option value="incomplete">Incomplete</option>
                                                <option value="submitted">Submitted</option>
                                                <option value="in_review">ReonVisa Review</option>
                                                <option value="action_required">Action Required</option>
                                                <option value="government_review">Government Review</option>
                                                <option value="approved">Approved</option>
                                                <option value="rejected">Rejected</option>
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

                    <!-- Applications DataTable -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <table id="visa-datatable" class="table table-hover dt-responsive nowrap w-100">
                                <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>User</th>
                                    <th>Visa Target</th>
                                    <th>Total Fee</th>
                                    <th>Status</th>
                                    <th>Applied Date</th>
                                    <th>Actions</th>
                                </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Application Inspection & Processing Modal -->
                    <div class="modal fade" id="visaDetailModal" tabindex="-1" role="dialog" aria-hidden="true">
                        <div class="modal-dialog modal-xl">
                            <div class="modal-content">
                                <div class="modal-header bg-light">
                                    <h4 class="modal-title text-dark">
                                        <i class="uil-plane-fly text-primary me-1"></i> Visa Application Management & Audit
                                    </h4>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-hidden="true"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="row g-3">
                                        <!-- Left Column: Primary Details -->
                                        <div class="col-md-6 border-end">
                                            <h6 class="text-primary fw-bold mb-3"><i class="uil-info-circle me-1"></i> Application Identifiers</h6>
                                            <table class="table table-sm table-borderless mb-0">
                                                <tr>
                                                    <td width="40%"><strong>Reference:</strong></td>
                                                    <td><span id="modal-ref" class="code bg-light px-2 py-1 rounded fw-bold text-dark"></span></td>
                                                </tr>
                                                <tr>
                                                    <td><strong>User:</strong></td>
                                                    <td><span id="modal-user"></span></td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Target Visa:</strong></td>
                                                    <td><span id="modal-visa"></span></td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Passport Country:</strong></td>
                                                    <td><span id="modal-passport-country" class="text-dark fw-semibold"></span></td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Destination Country:</strong></td>
                                                    <td><span id="modal-destination-country" class="text-dark fw-semibold"></span></td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Total Fee Paid:</strong></td>
                                                    <td><span id="modal-amount" class="text-success fw-bold"></span></td>
                                                </tr>
                                                <tr>
                                                    <td><strong>Submitted On:</strong></td>
                                                    <td><span id="modal-created"></span></td>
                                                </tr>
                                            </table>
                                        </div>

                                        <!-- Right Column: Interactive Status Management Form -->
                                        <div class="col-md-6">
                                            <h6 class="text-primary fw-bold mb-3"><i class="uil-sliders-v-alt me-1"></i> Admin Action & Workflow Update</h6>
                                            <form id="update-visa-status-form">
                                                @csrf
                                                <input type="hidden" id="modal-app-id" name="application_id">

                                                <div class="mb-3">
                                                    <label class="form-label fw-bold">Update Status</label>
                                                    <select name="status" id="modal-status-select" class="form-select">
                                                        <option value="payment_pending">Payment Pending</option>
                                                        <option value="incomplete">Incomplete</option>
                                                        <option value="submitted">Submitted & Paid</option>
                                                        <option value="in_review">ReonVisa Review (In Progress)</option>
                                                        <option value="action_required">Action Required (Notify User)</option>
                                                        <option value="government_review">Government Review</option>
                                                        <option value="approved">Approved</option>
                                                        <option value="rejected">Rejected</option>
                                                    </select>
                                                </div>

                                                <div class="mb-3">
                                                    <label class="form-label fw-bold">Admin Remark / Action Instruction</label>
                                                    <textarea name="admin_action_note" id="modal-admin-note" class="form-control" rows="3" placeholder="If 'Action Required' or 'Rejected', enter detailed instructions for the user..."></textarea>
                                                    <small class="text-muted">This message will be displayed directly on the user's mobile app timeline banner.</small>
                                                </div>

                                                <button type="submit" id="update-status-btn" class="btn btn-primary btn-sm w-100 fw-bold">
                                                    <i class="uil-check-circle me-1"></i> Update Status & Notify User
                                                </button>
                                            </form>
                                        </div>
                                    </div>

                                    <hr class="my-3">

                                    <!-- Dynamic Questionnaire Details Sections -->
                                    <div class="row g-3">
                                        <div class="col-md-4">
                                            <h6 class="text-dark fw-bold mb-2"><i class="uil-briefcase me-1"></i> Employment Info</h6>
                                            <div id="modal-employment-container"></div>
                                        </div>
                                        <div class="col-md-4">
                                            <h6 class="text-dark fw-bold mb-2"><i class="uil-home me-1"></i> Accommodation Info</h6>
                                            <div id="modal-accommodation-container"></div>
                                        </div>
                                        <div class="col-md-4">
                                            <h6 class="text-dark fw-bold mb-2"><i class="uil-plane me-1"></i> Travel Info</h6>
                                            <div id="modal-travel-info-container"></div>
                                        </div>
                                    </div>

                                    <hr class="my-3">

                                    <!-- Registered Travelers -->
                                    <div class="row">
                                        <div class="col-md-12">
                                            <h6 class="text-dark fw-bold mb-2"><i class="uil-users-alt me-1"></i> Registered Travelers</h6>
                                            <div id="modal-travelers-list" class="table-responsive"></div>
                                        </div>
                                    </div>

                                    <hr class="my-3">

                                    <!-- Uploaded Documents -->
                                    <div class="row">
                                        <div class="col-md-12">
                                            <h6 class="text-dark fw-bold mb-2"><i class="uil-file-medical me-1"></i> Uploaded Documents Inspection</h6>
                                            <div id="modal-documents-list" class="d-flex flex-wrap gap-2"></div>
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
                var currentStatus = "{{ $current_status ?? 'all' }}";

                var table = $('#visa-datatable').DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: {
                        url: "{{ route('admin.visa.data') }}",
                        type: 'GET',
                        data: function (d) {
                            d.status = $('#status_filter').val() || currentStatus;
                            d.start_date = $('#start_date').val();
                            d.end_date = $('#end_date').val();
                        }
                    },
                    order: [[5, 'desc']],
                    columns: [
                        { data: 'application_reference', name: 'application_reference' },
                        {
                            data: 'user',
                            render: function(data) {
                                return `<strong>${data.name}</strong><br><small class="text-muted">${data.email}</small>`;
                            }
                        },
                        {
                            data: 'visa_info',
                            render: function(data) {
                                return `<strong>${data.visa_name}</strong><br><small class="text-muted">${data.country_name} (${data.travelers} Travelers)</small>`;
                            }
                        },
                        { data: 'total_amount', name: 'total_amount' },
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

                /**
                 * Dynamically parses unpredictable JSON keys/labels sent by the mobile app.
                 * Accommodates both readable strings (e.g., "Stay Type") and fallback snake_case keys.
                 */
                function renderDynamicQuestionTable(data, emptyMessage) {
                    let parsedData = data;
                    if (typeof data === 'string') {
                        try {
                            parsedData = JSON.parse(data);
                        } catch (e) {
                            parsedData = null;
                        }
                    }

                    if (!parsedData) {
                        return `<span class="text-muted small">${emptyMessage}</span>`;
                    }

                    let html = `<table class="table table-sm table-bordered bg-light mb-0"><tbody>`;

                    if (Array.isArray(parsedData)) {
                        if (parsedData.length === 0) return `<span class="text-muted small">${emptyMessage}</span>`;

                        parsedData.forEach(item => {
                            let label = item.question || item.label || item.title || item.key || 'Field';
                            let value = item.answer !== undefined ? item.answer : (item.value !== undefined ? item.value : 'N/A');

                            if (typeof value === 'object' && value !== null) {
                                value = JSON.stringify(value);
                            }

                            html += `<tr>
                                <td width="50%" class="fw-semibold text-secondary small">${label}</td>
                                <td class="small text-dark fw-medium">${value !== null && value !== '' ? value : 'N/A'}</td>
                            </tr>`;
                        });
                    } else if (typeof parsedData === 'object' && Object.keys(parsedData).length > 0) {
                        for (const [key, value] of Object.entries(parsedData)) {
                            let label = key;
                            // Format snake_case keys if present, but leave full sentences/phrases intact
                            if (key.includes('_') && !key.includes(' ')) {
                                label = key.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
                            }

                            let displayValue = value;
                            if (typeof displayValue === 'object' && displayValue !== null) {
                                displayValue = JSON.stringify(displayValue);
                            }

                            html += `<tr>
                                <td width="50%" class="fw-semibold text-secondary small">${label}</td>
                                <td class="small text-dark fw-medium">${displayValue !== null && displayValue !== '' ? displayValue : 'N/A'}</td>
                            </tr>`;
                        }
                    } else {
                        return `<span class="text-muted small">${emptyMessage}</span>`;
                    }

                    html += `</tbody></table>`;
                    return html;
                }

                // Single Unified Modal Click Handler
                $('#visa-datatable tbody').on('click', '.view-visa-application', function () {
                    const btn = $(this);

                    // Primary Identifiers
                    $('#modal-ref').text(btn.data('reference') || '');
                    $('#modal-user').html(`<strong>${btn.data('userName') || 'N/A'}</strong> (${btn.data('userEmail') || 'N/A'})`);
                    $('#modal-visa').text(`${btn.data('visaName') || 'N/A'} - ${btn.data('country') || 'N/A'}`);
                    $('#modal-passport-country').text(btn.data('passportCountry') || 'N/A');
                    $('#modal-destination-country').text(btn.data('destinationCountry') || 'N/A');
                    $('#modal-amount').text('₦' + (btn.data('amount') || '0.00'));
                    $('#modal-created').text(btn.data('created') || '');

                    // Form Fields
                    $('#modal-app-id').val(btn.data('id') || '');
                    $('#modal-status-select').val(btn.data('status') || '');
                    $('#modal-admin-note').val(btn.data('adminNote') || '');

                    // Fully Dynamic Questionnaire Tables rendering (Works with {"Stay Type": "With Friends & Family"} etc.)
                    $('#modal-employment-container').html(renderDynamicQuestionTable(btn.data('employmentInfo'), 'No employment details provided'));
                    $('#modal-accommodation-container').html(renderDynamicQuestionTable(btn.data('accommodationInfo'), 'No accommodation details provided'));
                    $('#modal-travel-info-container').html(renderDynamicQuestionTable(btn.data('travelInfo'), 'No travel details provided'));

                    // Render Travelers
                    const travelers = btn.data('travelers') || [];
                    if (travelers.length > 0) {
                        let travelersHtml = `<table class="table table-sm table-bordered align-middle mb-0"><thead class="table-light"><tr><th>Name</th><th>Passport No</th><th>DOB</th><th>Gender</th></tr></thead><tbody>`;
                        travelers.forEach(t => {
                            travelersHtml += `<tr><td>${t.first_name || ''} ${t.last_name || ''}</td><td><code>${t.passport_number || 'N/A'}</code></td><td>${t.date_of_birth || 'N/A'}</td><td>${t.gender ? t.gender.toUpperCase() : 'N/A'}</td></tr>`;
                        });
                        travelersHtml += `</tbody></table>`;
                        $('#modal-travelers-list').html(travelersHtml);
                    } else {
                        $('#modal-travelers-list').html('<span class="text-muted small">No traveler details provided</span>');
                    }

                    // Render Uploaded Documents (Fixed absolute/relative URL parsing)
                    const docs = btn.data('documents') || [];
                    let docsHtml = '';
                    docs.forEach(d => {
                        if (!d.file_path) return;
                        let rawPath = String(d.file_path).trim();
                        const isFullUrl = rawPath.startsWith('http://') || rawPath.startsWith('https://');
                        let fileUrl = isFullUrl ? rawPath : `/${rawPath.replace(/^\//, '')}`;
                        fileUrl = fileUrl.replace(/([^:]\/)\/+/g, "$1");

                        const docLabel = (d.document_type || 'Document').replace(/_/g, ' ').toUpperCase();
                        docsHtml += `<a href="${fileUrl}" target="_blank" class="btn btn-outline-secondary btn-sm me-1 mb-1"><i class="uil-file-download-alt me-1"></i> ${docLabel}</a>`;
                    });
                    $('#modal-documents-list').html(docsHtml || '<span class="text-muted small">No documents uploaded</span>');

                    $('#visaDetailModal').modal('show');
                });

                // Submit Status Update Form via AJAX
                $('#update-visa-status-form').on('submit', function (e) {
                    e.preventDefault();
                    const btn = $('#update-status-btn');
                    const originalText = btn.html();

                    btn.prop('disabled', true).html('<i class="uil-spinner-alt fa-spin me-1"></i> Updating...');

                    $.ajax({
                        url: "{{ route('admin.visa.update-status') }}",
                        type: 'POST',
                        data: $(this).serialize(),
                        success: function (res) {
                            btn.prop('disabled', false).html(originalText);
                            $('#visaDetailModal').modal('hide');
                            table.draw(false);
                        },
                        error: function (err) {
                            btn.prop('disabled', false).html(originalText);
                            alert(err.responseJSON?.message || 'Failed to update visa application status');
                        }
                    });
                });
            });
        </script>
    @endpush
@endsection
