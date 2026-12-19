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
                                <h1 class="page-title text-dark">User Management Dashboard</h1>
                            </div>
                        </div>

                    </div>

                    <!-- Stats -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card stats-card border-left-primary">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Users</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($totalUsers) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-success">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Active Users</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($activeUsers) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-danger">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Blocked Users</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($blockedUsers) }}</div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-3">
                            <div class="card stats-card border-left-danger">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Restricted Users</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($restrictedUsers) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-warning">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">New Signups (7 days)</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ number_format($recentSignups) }}</div>
                                </div>
                            </div>
                        </div>
                    </div>


                    <div class="row mb-4">
                        <div class="col-md-12">
                            <div class="card border-0 shadow-sm">
                                <div class="card-body">
                                    <div class="row align-items-end">
                                        <div class="col-md-4">
                                            <label class="form-label fw-bold">Start Date</label>
                                            <input type="date" id="start_date" class="form-control">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label fw-bold">End Date</label>
                                            <input type="date" id="end_date" class="form-control">
                                        </div>
                                        <div class="col-md-4">
                                            <button id="filter-btn" class="btn btn-primary px-4">Filter</button>
                                            <button id="reset-btn" class="btn btn-light px-4">Reset</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Users Table -->
                    <div class="row mb-3 bg-white">
                        <div class="table-responsive">
                            <table id="sms-datatable" class="table table-hover dt-responsive nowrap w-100 table-centered mb-0">
                                <thead class="table-light">
                                <tr>
                                    <th class="fw-bold text-dark border-0 py-3">User ID</th>
                                    <th class="fw-bold text-dark border-0 py-3">Name</th>
                                    <th class="fw-bold text-dark border-0 py-3">Email</th>
                                    <th class="fw-bold text-dark border-0 py-3">Phone</th>
                                    <th class="fw-bold text-dark border-0 py-3">Status</th>
                                    <th class="fw-bold text-dark border-0 py-3">Registered</th>
                                    <th class="fw-bold text-dark border-0 py-3 text-end">Actions</th>
                                </tr>
                                </thead>
                                <tbody>
                                <!-- DataTables will populate this via AJAX -->
                                </tbody>
                            </table>
                        </div>
                    </div>




                </div>
            </div>
        </div>
    </div>

    <style>
        .stats-card {
            transition: transform 0.2s;
        }

        .stats-card:hover {
            transform: translateY(-2px);
        }

        .border-left-primary {
            border-left: 4px solid #007bff !important;
        }

        .border-left-success {
            border-left: 4px solid #28a745 !important;
        }

        .border-left-warning {
            border-left: 4px solid #ffc107 !important;
        }

        .border-left-danger {
            border-left: 4px solid #dc3545 !important;
        }

        .text-xs {
            font-size: 0.75rem;
        }

        .text-gray-800 {
            color: #5a5c69 !important;
        }
    </style>

        @push('scripts')
            <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
            <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

            <script>
                $(document).ready(function() {
                    console.log('DOM Ready');

                    // 1. Initialize DataTable
                    var table = $('#sms-datatable').DataTable({
                        processing: true,
                        serverSide: true,
                        ajax: {
                            url: '{{ route("users.data") }}',
                            type: 'GET',
                            data: function (d) {
                                // Dynamically grab the current values when the request is made
                                d.start_date = $('#start_date').val();
                                d.end_date = $('#end_date').val();
                            },
                            error: function(xhr, error, code) {
                                console.error('AJAX Error:', error);
                            }
                        },
                        columns: [
                            { data: 'user_id', name: 'id', render: function(data) {
                                    return '<span class="fw-bold text-primary font-monospace">' + data + '</span>';
                                }},
                            { data: 'name', name: 'name', render: function(data) {
                                    return `<div class="d-flex align-items-center">
                                <div class="bg-primary bg-opacity-10 rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 40px; height: 40px;">
                                    <i class="fas fa-user text-primary"></i>
                                </div>
                                <div><span class="fw-bold text-dark">${data.full_name}</span><br><small class="text-muted">ID: ${data.id}</small></div>
                            </div>`;
                                }},
                            { data: 'email', name: 'email', render: function(data) {
                                    return `<span class="text-dark">${data}</span><br><small class="text-muted"><i class="fas fa-envelope me-1"></i>Email verified</small>`;
                                }},
                            { data: 'phone', name: 'phone', render: function(data) {
                                    return data ? `<span class="fw-medium text-dark font-monospace">${data}</span><br><small class="text-muted"><i class="fas fa-phone me-1"></i>Mobile</small>` : 'N/A';
                                }},
                            { data: 'status', name: 'status', render: function(data) {
                                    let badge = data === 'banned' ? 'bg-danger' : (data === 'restricted' ? 'bg-warning text-dark' : 'bg-success');
                                    let icon = data === 'banned' ? 'fa-ban' : (data === 'restricted' ? 'fa-exclamation-triangle' : 'fa-check-circle');
                                    return `<span class="badge ${badge} px-3 py-2 fw-bold"><i class="fas ${icon} me-1"></i>${data.charAt(0).toUpperCase() + data.slice(1)}</span>`;
                                }},
                            { data: 'registered', name: 'created_at', render: function(data) {
                                    return `<span class="fw-bold text-dark">${data.formatted}</span><br><small class="text-muted">${data.human}</small>`;
                                }},
                            { data: 'actions', name: 'actions', orderable: false, searchable: false, render: function(data) {
                                    return `<div class="btn-group"><a href="${data}" class="btn btn-primary btn-sm fw-bold px-3"><i class="fas fa-eye me-1"></i>View Details</a></div>`;
                                }}
                        ],
                        order: [[5, 'desc']],
                        pageLength: 25
                    });

                    // --- IMPORTANT: These MUST be inside $(document).ready() ---

                    // Refresh table when "Filter" is clicked
                    $('#filter-btn').on('click', function(e) {
                        e.preventDefault();
                        console.log("Filter triggered");
                        table.draw(); // This works now because 'table' is in scope
                    });

                    // Reset inputs and refresh table when "Reset" is clicked
                    $('#reset-btn').on('click', function(e) {
                        e.preventDefault();
                        console.log("Reset triggered");
                        $('#start_date').val('');
                        $('#end_date').val('');
                        table.draw();
                    });
                });
            </script>
        @endpush
@endsection

