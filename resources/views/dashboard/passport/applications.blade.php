@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Header -->
                    <div class="row mb-3 align-items-center">
                        <div class="col-md-6">
                            <h1 class="page-title text-dark">{{ $page_title ?? 'Passport Applications Management' }}</h1>
                        </div>
                    </div>

                    <!-- Status Filter Navigation Tabs -->
                    <div class="row mb-3">
                        <div class="col-12">
                            <ul class="nav nav-pills bg-white p-2 rounded shadow-sm border">
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'all' ? 'active bg-primary' : 'text-dark' }}"
                                       href="{{ route('admin.passport.all') }}">
                                        <i class="uil-list-ul me-1"></i> All Applications
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'pending' ? 'active bg-warning text-dark fw-bold' : 'text-dark' }}"
                                       href="{{ route('admin.passport.pending') }}">
                                        <i class="uil-clock me-1"></i> Pending Review
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'ongoing' ? 'active bg-info text-white' : 'text-dark' }}"
                                       href="{{ route('admin.passport.ongoing') }}">
                                        <i class="uil-process me-1"></i> Ongoing / Processing
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'action_required' ? 'active bg-danger' : 'text-dark' }}"
                                       href="{{ route('admin.passport.action_required') }}">
                                        <i class="uil-exclamation-triangle me-1"></i> Action Required
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'approved' ? 'active bg-success' : 'text-dark' }}"
                                       href="{{ route('admin.passport.approved') }}">
                                        <i class="uil-check-circle me-1"></i> Approved Passports
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- DataTable Card -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="passport-applications-datatable" class="table table-hover dt-responsive nowrap w-100">
                                    <thead>
                                    <tr>
                                        <th>Reference / Date</th>
                                        <th>Applicant Details</th>
                                        <th>Passport Service</th>
                                        <th>Fee Breakdown</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- View Application & Tracking Stages Modal -->
                    <div class="modal fade" id="viewApplicationModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header bg-light">
                                    <h4 class="modal-title text-dark" id="modal-app-ref">Application Details</h4>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="fw-bold text-muted small">APPLICANT NAME</label>
                                            <p class="fs-5 text-dark fw-bold m-0" id="detail-user-name">-</p>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="fw-bold text-muted small">CONTACT INFORMATION</label>
                                            <p class="m-0" id="detail-user-contact">-</p>
                                        </div>

                                        <div class="col-md-6">
                                            <label class="fw-bold text-muted small">SERVICE CATEGORY</label>
                                            <p class="fw-bold text-primary m-0" id="detail-service">-</p>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="fw-bold text-muted small">PASSPORT SPECIFICATION</label>
                                            <p class="fw-bold m-0" id="detail-spec">-</p>
                                        </div>

                                        <!-- Itemized Fee Breakdown Section -->
                                        <div class="col-md-12">
                                            <div class="p-3 bg-light rounded border">
                                                <label class="fw-bold text-dark mb-2">Payment Breakdown</label>
                                                <div class="d-flex justify-content-between mb-1">
                                                    <span>Government / Renewal Fee:</span>
                                                    <strong id="detail-govt-fee">₦0</strong>
                                                </div>
                                                <div class="d-flex justify-content-between mb-1">
                                                    <span>Service / Processing Fee:</span>
                                                    <strong id="detail-processing-fee">₦0</strong>
                                                </div>
                                                <hr class="my-2">
                                                <div class="d-flex justify-content-between text-success fw-bold fs-5">
                                                    <span>Total Paid Amount:</span>
                                                    <span id="detail-amount">₦0</span>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-12">
                                            <label class="fw-bold text-muted small">CURRENT OVERALL STATUS</label>
                                            <div id="detail-status">-</div>
                                        </div>

                                        <!-- Interactive Stage Progress Tracker -->
                                        <div class="col-md-12">
                                            <hr class="my-2">
                                            <label class="fw-bold text-dark mb-2"><i class="uil-process text-primary"></i> Step-by-Step Processing Pipeline Tracker</label>
                                            <div id="application-stages-list" class="list-group"></div>
                                        </div>

                                        <!-- Second Citizenship Screening Answers Section (Dynamic) -->
                                        <div class="col-md-12" id="cbi-details-container" style="display: none;">
                                            <hr class="my-2">
                                            <h6 class="fw-bold text-dark mb-2"><i class="uil-clipboard-notes text-primary"></i> Second Citizenship Screening Responses</h6>
                                            <div class="p-3 bg-light rounded border">
                                                <p class="mb-1"><strong>Current Citizenship:</strong> <span id="cbi-current-citizenship">-</span></p>
                                                <p class="mb-1"><strong>Holds Dual Citizenship?:</strong> <span id="cbi-dual-citizenship" class="badge bg-secondary">-</span></p>
                                                <p class="mb-1"><strong>Target Region:</strong> <span id="cbi-target-region">-</span></p>
                                                <p class="mb-2"><strong>Investment Budget:</strong> <span id="cbi-budget">-</span></p>
                                                <hr class="my-2">
                                                <label class="fw-bold text-muted small mb-1">ELIGIBILITY CHECK QUESTIONS</label>
                                                <div id="cbi-questions-list"></div>
                                            </div>
                                        </div>

                                        <!-- Document Attachments List -->
                                        <div class="col-md-12">
                                            <hr class="my-2">
                                            <label class="fw-bold text-dark mb-2"><i class="uil-file-alt text-primary me-1"></i> Submitted User Documents</label>
                                            <div id="detail-documents-list" class="list-group"></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Update Status Modal -->
                    <div class="modal fade" id="updateStatusModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <form id="update-status-form">
                                    @csrf
                                    <input type="hidden" name="application_id" id="status-app-id">

                                    <div class="modal-header bg-light">
                                        <h4 class="modal-title text-dark">Update Application Status</h4>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>

                                    <div class="modal-body">
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Select New Status</label>
                                            <select name="status" id="status-select" class="form-select" required>
                                                <option value="pending">Pending Review</option>
                                                <option value="ongoing">Ongoing</option>
                                                <option value="action_required">Action Required (Notify User)</option>
                                                <option value="approved">Approved & Completed</option>
                                            </select>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Admin Remarks / Instructions</label>
                                            <textarea name="remarks" class="form-control" rows="3" placeholder="Optional notes visible to applicant if Action Required is selected..."></textarea>
                                        </div>
                                    </div>

                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" class="btn btn-primary" id="save-status-btn">Update Status</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

    <script>
        $(document).ready(function () {
            const activeTab = "{{ $active_tab }}";

            // Helper to format clean document titles from URLs or key-values
            function formatDocumentTitle(key, url) {
                if (key && isNaN(key)) {
                    return key; // Returns explicit key like "Passport Page" or "Police Clearance Certificate"
                }
                if (!url) return 'Attached Document';

                // Extract filename from URL (e.g. "police_clearance.pdf" -> "Police Clearance")
                const fileName = url.split('/').pop().split('?')[0];
                const cleanName = fileName.replace(/\.[^/.]+$/, "").replace(/[-_]/g, " ");
                return cleanName.replace(/\b\w/g, l => l.toUpperCase());
            }

            // 1. Initialize DataTable
            var table = $('#passport-applications-datatable').DataTable({
                processing: true,
                serverSide: false,
                ajax: {
                    url: "{{ route('admin.passport.data') }}",
                    data: { status: activeTab }
                },
                columns: [
                    { data: 'reference', name: 'reference' },
                    { data: 'applicant', name: 'applicant' },
                    { data: 'service', name: 'service' },
                    { data: 'amount', name: 'amount' },
                    { data: 'status', name: 'status' },
                    { data: 'actions', orderable: false, searchable: false },
                ],
                pageLength: 25,
                scrollX: true,
            });

            // 2. Open Detail View Modal & Render Tracking Stages & Documents
            $('#passport-applications-datatable tbody').on('click', '.view-application', function() {
                const payload = $(this).data('payload');

                $('#modal-app-ref').text(`Application: ${payload.reference}`);
                $('#detail-user-name').text(payload.user_name);
                $('#detail-user-contact').text(`${payload.user_email} | ${payload.user_phone}`);
                $('#detail-service').text(payload.service_category);
                $('#detail-spec').text(`${payload.passport_type} (${payload.processing_type})`);

                // Populate split fees
                $('#detail-govt-fee').text(`₦${payload.government_fee.toLocaleString()}`);
                $('#detail-processing-fee').text(`₦${payload.processing_fee.toLocaleString()}`);
                $('#detail-amount').text(`₦${payload.amount_paid.toLocaleString()}`);

                let statusHtml = '';
                if (payload.status === 'pending') {
                    statusHtml = '<span class="badge bg-warning text-dark"><i class="uil-clock me-1"></i>Pending Review</span>';
                } else if (payload.status === 'ongoing') {
                    statusHtml = '<span class="badge bg-info text-white"><i class="uil-process me-1"></i>In Progress / Ongoing</span>';
                } else if (payload.status === 'action_required') {
                    statusHtml = '<span class="badge bg-danger"><i class="uil-exclamation-triangle me-1"></i>Action Required</span>';
                } else if (payload.status === 'approved') {
                    statusHtml = '<span class="badge bg-success"><i class="uil-check-circle me-1"></i>Approved</span>';
                }
                $('#detail-status').html(statusHtml);

                // Render Step-by-Step Tracking Stages
                let stagesHtml = '';
                if (payload.tracking_stages && payload.tracking_stages.length > 0) {
                    payload.tracking_stages.forEach(stage => {
                        let badgeClass = 'bg-secondary';
                        if (stage.status === 'completed') badgeClass = 'bg-success';
                        if (stage.status === 'in_progress') badgeClass = 'bg-warning text-dark';
                        if (stage.status === 'failed') badgeClass = 'bg-danger';

                        stagesHtml += `
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <strong class="text-dark">${stage.title}</strong>
                                    <br><small class="text-muted">${stage.description || ''}</small>
                                    ${stage.completed_at ? `<br><small class="text-success fw-bold"><i class="uil-check"></i> Completed: ${stage.completed_at}</small>` : ''}
                                </div>
                                <div class="text-end">
                                    <span class="badge ${badgeClass} mb-1 d-inline-block">${stage.status.replace('_', ' ').toUpperCase()}</span>
                                    <br>
                                    <select class="form-select form-select-sm stage-status-change" data-stage-id="${stage.id}">
                                        <option value="pending" ${stage.status === 'pending' ? 'selected' : ''}>Pending</option>
                                        <option value="in_progress" ${stage.status === 'in_progress' ? 'selected' : ''}>In Progress</option>
                                        <option value="completed" ${stage.status === 'completed' ? 'selected' : ''}>Completed</option>
                                        <option value="failed" ${stage.status === 'failed' ? 'selected' : ''}>Failed / Flagged</option>
                                    </select>
                                </div>
                            </div>`;
                    });
                } else {
                    stagesHtml = '<div class="alert alert-secondary mb-0">No processing stages initialized.</div>';
                }
                $('#application-stages-list').html(stagesHtml);

                // Populate CBI Answers if present
                if (payload.cbi_details) {
                    $('#cbi-current-citizenship').text(payload.cbi_details.current_citizenship || '-');
                    $('#cbi-dual-citizenship').text(payload.cbi_details.dual_citizenship_held || 'No');
                    $('#cbi-target-region').text(payload.cbi_details.target_region || '-');
                    $('#cbi-budget').text(payload.cbi_details.investment_budget || '-');

                    let qHtml = '<ul class="list-unstyled mb-0">';
                    if (payload.cbi_details.screening_answers) {
                        for (const [question, answer] of Object.entries(payload.cbi_details.screening_answers)) {
                            const badgeClass = answer === 'Yes' ? 'badge bg-warning text-dark' : 'badge bg-secondary';
                            qHtml += `<li class="mb-1"><i class="uil-angle-right text-primary"></i> ${question} <span class="${badgeClass} ms-1">${answer}</span></li>`;
                        }
                    }
                    qHtml += '</ul>';
                    $('#cbi-questions-list').html(qHtml);
                    $('#cbi-details-container').show();
                } else {
                    $('#cbi-details-container').hide();
                }

                // Render Submitted Documents with Formatted Names & Clickable External Links
                let docsHtml = '';
                const docs = payload.documents;

                if (docs && (Array.isArray(docs) ? docs.length > 0 : Object.keys(docs).length > 0)) {
                    $.each(docs, function(key, docUrl) {
                        const docTitle = formatDocumentTitle(key, docUrl);

                        docsHtml += `
                            <div class="list-group-item d-flex justify-content-between align-items-center">
                                <div>
                                    <i class="uil-file-alt text-primary me-2 fs-5"></i>
                                    <strong class="text-dark">${docTitle}</strong>
                                </div>
                                <a href="${docUrl}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary">
                                    <i class="uil-external-link-alt me-1"></i> Preview Document
                                </a>
                            </div>`;
                    });
                } else {
                    docsHtml = '<div class="alert alert-secondary mb-0">No documents attached to this application.</div>';
                }
                $('#detail-documents-list').html(docsHtml);

                $('#viewApplicationModal').modal('show');
            });

            // 3. Dynamic Handler: Change Stage Status directly inside View Modal
            $(document).on('change', '.stage-status-change', function() {
                const stageId = $(this).data('stage-id');
                const newStatus = $(this).val();

                $.ajax({
                    url: "{{ route('admin.passport.stages.update-single') }}",
                    type: 'POST',
                    data: {
                        _token: "{{ csrf_token() }}",
                        stage_id: stageId,
                        status: newStatus
                    },
                    success: function(res) {
                        table.ajax.reload();
                        alert(res.message);
                    }
                });
            });

            // 4. Open Status Update Modal
            $('#passport-applications-datatable tbody').on('click', '.update-status-btn', function() {
                const id = $(this).data('id');
                const currentStatus = $(this).data('status');

                $('#status-app-id').val(id);
                $('#status-select').val(currentStatus);
                $('#updateStatusModal').modal('show');
            });

            // 5. Submit Status Form
            $('#update-status-form').on('submit', function(e) {
                e.preventDefault();
                $('#save-status-btn').prop('disabled', true).text('Updating...');

                $.ajax({
                    url: "{{ route('admin.passport.update-status') }}",
                    type: 'POST',
                    data: $(this).serialize(),
                    success: function(res) {
                        $('#save-status-btn').prop('disabled', false).text('Update Status');
                        $('#updateStatusModal').modal('hide');
                        table.ajax.reload();
                        alert(res.message);
                    }
                });
            });
        });
    </script>
@endpush
