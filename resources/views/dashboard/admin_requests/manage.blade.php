@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Header -->
                    <div class="row mb-3 align-items-center">
                        <div class="col-md-6">
                            <h1 class="page-title text-dark">{{ $page_title }}</h1>
                        </div>
                        <div class="col-md-6 text-end">
                            <a href="{{ route('admin.global-requests.builder') }}" class="btn btn-primary">
                                <i class="uil-plus-circle me-1"></i> Create New Action Request
                            </a>
                        </div>
                    </div>

                    <!-- Status Filter Navigation Tabs -->
                    <div class="row mb-3">
                        <div class="col-12">
                            <ul class="nav nav-pills bg-white p-2 rounded shadow-sm border">
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'all' ? 'active bg-primary' : 'text-dark' }}"
                                       href="{{ route('admin.global-requests.index', ['status' => 'all']) }}">
                                        <i class="uil-list-ul me-1"></i> All Action Requests
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'submitted' ? 'active bg-success text-white fw-bold' : 'text-dark' }}"
                                       href="{{ route('admin.global-requests.index', ['status' => 'submitted']) }}">
                                        <i class="uil-file-check-alt me-1"></i> Submissions To Review
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'pending' ? 'active bg-warning text-dark' : 'text-dark' }}"
                                       href="{{ route('admin.global-requests.index', ['status' => 'pending']) }}">
                                        <i class="uil-clock me-1"></i> Awaiting User Response
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'resolved' ? 'active bg-info text-white' : 'text-dark' }}"
                                       href="{{ route('admin.global-requests.index', ['status' => 'resolved']) }}">
                                        <i class="uil-check-circle me-1"></i> Resolved Requests
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- DataTable Card -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="action-requests-datatable" class="table table-hover dt-responsive nowrap w-100">
                                    <thead>
                                    <tr>
                                        <th>Module</th>
                                        <th>Target Reference</th>
                                        <th>Applicant Details</th>
                                        <th>Request Title</th>
                                        <th>Status</th>
                                        <th>Submitted At</th>
                                        <th>Actions</th>
                                    </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Inspect & Review Modal -->
                    <div class="modal fade" id="reviewResponseModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header bg-light">
                                    <h4 class="modal-title text-dark" id="modal-request-title">Action Request Details & User Responses</h4>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="p-3 bg-light rounded border mb-3">
                                        <p class="mb-1"><strong>Target Reference:</strong> <span id="modal-target-ref">-</span></p>
                                        <p class="mb-1"><strong>Applicant:</strong> <span id="modal-applicant-name">-</span></p>
                                        <p class="mb-0"><strong>Instructions Sent:</strong> <span id="modal-instructions" class="text-muted">-</span></p>
                                    </div>

                                    <h6 class="fw-bold text-dark mb-2"><i class="uil-file-check-alt text-success me-1"></i> Submitted User Responses</h6>
                                    <div id="modal-responses-container" class="vstack gap-2"></div>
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
@endsection

@push('scripts')
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

    <script>
        $(document).ready(function () {
            const activeTab = "{{ $active_tab }}";

            // Initialize DataTable
            var table = $('#action-requests-datatable').DataTable({
                processing: true,
                serverSide: false,
                ajax: {
                    url: "{{ route('admin.global-requests.data') }}",
                    data: { status: activeTab }
                },
                columns: [
                    { data: 'module_type', name: 'module_type' },
                    { data: 'target_ref', name: 'target_ref' },
                    { data: 'applicant', name: 'applicant' },
                    { data: 'title', name: 'title' },
                    { data: 'status', name: 'status' },
                    { data: 'submitted_at', name: 'submitted_at' },
                    { data: 'actions', orderable: false, searchable: false },
                ],
                pageLength: 25,
                scrollX: true,
            });

            // Inspect Responses Click
            $('#action-requests-datatable tbody').on('click', '.view-responses-btn', function() {
                const req = $(this).data('payload');

                $('#modal-request-title').text(req.title);
                $('#modal-target-ref').text(`${req.module_type} - Ref ID: ${req.requestable_id}`);
                $('#modal-applicant-name').text(req.user ? `${req.user.name} (${req.user.email})` : 'User ID #' + req.user_id);
                $('#modal-instructions').text(req.description || 'None provided.');

                // Render dynamic responses & files
                let html = renderUserResponses(req.form_fields, req.user_responses);
                $('#modal-responses-container').html(html);

                $('#reviewResponseModal').modal('show');
            });

            // Mark Resolved Click
            $('#action-requests-datatable tbody').on('click', '.mark-resolved-btn', function() {
                const id = $(this).data('id');

                if (confirm('Mark this request as resolved?')) {
                    $.post("{{ url('admin/global-requests') }}/" + id + "/resolve", { _token: "{{ csrf_token() }}" }, function(res) {
                        table.ajax.reload();
                        alert(res.message);
                    });
                }
            });

            // Helper to format user dynamic field answers & clickable document links
            function renderUserResponses(formFields, userResponses) {
                if (!userResponses || Object.keys(userResponses).length === 0) {
                    return '<div class="alert alert-warning mb-0"><i class="uil-clock me-1"></i> User has not submitted responses yet.</div>';
                }

                let html = '<div class="list-group shadow-sm border">';

                formFields.forEach((field, idx) => {
                    const fieldKey = field.id || `field_${idx}`;
                    const answer = userResponses[fieldKey] || userResponses[field.label] || 'N/A';

                    html += `<div class="list-group-item">
                        <label class="fw-bold text-dark d-block mb-1">${field.label}</label>`;

                    if (field.type === 'file') {
                        if (typeof answer === 'string' && answer.startsWith('http')) {
                            html += `
                                <a href="${answer}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary">
                                    <i class="uil-external-link-alt me-1"></i> Preview Submitted Document
                                </a>`;
                        } else {
                            html += `<span class="badge bg-secondary">${answer}</span>`;
                        }
                    } else if (field.type === 'boolean') {
                        const badge = answer === 'Yes' ? 'bg-success' : 'bg-secondary';
                        html += `<span class="badge ${badge}">${answer}</span>`;
                    } else {
                        html += `<p class="m-0 text-muted">${answer}</p>`;
                    }

                    html += `</div>`;
                });

                html += '</div>';
                return html;
            }
        });
    </script>
@endpush
