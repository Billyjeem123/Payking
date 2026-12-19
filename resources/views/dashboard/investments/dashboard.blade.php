@extends('dashboard.layout.sms')

@section('content')
    <style>
        .border-left-success { border-left: 4px solid #198754 !important; }
        .border-left-danger { border-left: 4px solid #dc3545 !important; }
        .border-left-warning { border-left: 4px solid #ffc107 !important; }
        .border-left-info { border-left: 4px solid #0dcaf0 !important; }
        .border-left-primary { border-left: 4px solid #0d6efd !important; }
        .border-left-secondary { border-left: 4px solid #6c757d !important; }
    </style>

    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Header -->
                    <div class="row mb-4 mt-2">
                        <div class="col-md-12 d-flex justify-content-between align-items-center">
                            <div>
                                <h1 class="page-title text-dark">Investment Portfolio Metrics</h1>
                                <p class="text-muted mb-0">Overview of active subscriptions, total locked capital, pending approvals, and ROI obligations</p>
                            </div>
                            <div>
                                <a href="{{ route('admin.investment-plans.index') }}" class="btn btn-outline-primary me-2">
                                    <i class="uil-setting"></i> Manage Plans
                                </a>
                                <a href="{{ route('pending.investments') }}" class="btn btn-warning">
                                    <i class="uil-clock"></i> Pending Requests ({{ $stats['pending_count'] }})
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Metrics Grid -->
                    <h5 class="text-uppercase fw-bold text-muted mb-3">Portfolio Performance & Capital Metrics</h5>
                    <div class="row mb-4">

                        <!-- Total Active/Matured Capital Invested -->
                        <div class="col-md-3 mb-3">
                            <div class="card stats-card border-left-success shadow-sm h-100">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Total Active/Completed Capital</div>
                                    <div class="h3 mb-0 font-weight-bold text-gray-800">₦{{ number_format($stats['total_amount_invested'], 2) }}</div>
                                    <small class="text-muted">Principal invested across active & matured subscriptions</small>
                                </div>
                            </div>
                        </div>

                        <!-- Expected Total ROI Gain -->
                        <div class="col-md-3 mb-3">
                            <div class="card stats-card border-left-info shadow-sm h-100">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Expected Portfolio ROI</div>
                                    <div class="h3 mb-0 font-weight-bold text-gray-800">₦{{ number_format($stats['total_expected_roi'], 2) }}</div>
                                    <small class="text-muted">Total yield obligation payable to investors</small>
                                </div>
                            </div>
                        </div>

                        <!-- Pending Approval Backlog -->
                        <div class="col-md-3 mb-3">
                            <div class="card stats-card border-left-warning shadow-sm h-100">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Pending Approval Requests</div>
                                    <div class="h3 mb-0 font-weight-bold text-gray-800">{{ $stats['pending_count'] }}</div>
                                    <small class="text-muted">Awaiting manual admin verification</small>
                                </div>
                            </div>
                        </div>

                        <!-- Total Investments Count -->
                        <div class="col-md-3 mb-3">
                            <div class="card stats-card border-left-primary shadow-sm h-100">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Subscriptions</div>
                                    <div class="h3 mb-0 font-weight-bold text-gray-800">{{ $stats['total_investments'] }}</div>
                                    <small class="text-muted">Cumulative user investments created</small>
                                </div>
                            </div>
                        </div>

                    </div>

                    <!-- Secondary Status Distribution Row -->
                    <div class="row mb-4">
                        <div class="col-md-4 mb-3">
                            <div class="card border-left-info shadow-sm h-100">
                                <div class="card-body d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="text-xs font-weight-bold text-info text-uppercase">Active Investments</div>
                                        <div class="h4 mb-0 font-weight-bold text-gray-800">{{ $stats['active_count'] }}</div>
                                    </div>
                                    <a href="{{ route('active.investments') }}" class="btn btn-sm btn-outline-info">View Active</a>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-4 mb-3">
                            <div class="card border-left-success shadow-sm h-100">
                                <div class="card-body d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="text-xs font-weight-bold text-success text-uppercase">Matured / Paid Out</div>
                                        <div class="h4 mb-0 font-weight-bold text-gray-800">{{ $stats['matured_count'] }}</div>
                                    </div>
                                    <a href="{{ route('matured.investments') }}" class="btn btn-sm btn-outline-success">View Matured</a>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-4 mb-3">
                            <div class="card border-left-danger shadow-sm h-100">
                                <div class="card-body d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="text-xs font-weight-bold text-danger text-uppercase">Cancelled / Rejected</div>
                                        <div class="h4 mb-0 font-weight-bold text-gray-800">{{ $stats['cancelled_count'] }}</div>
                                    </div>
                                    <a href="{{ route('cancelled.investments') }}" class="btn btn-sm btn-outline-danger">View Cancelled</a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Subscriptions DataTable -->
                    <div class="row">
                        <div class="col-12">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h5 class="card-title mb-0">Recent Investment Activity</h5>
                                    <a href="{{ route('all.investments') }}" class="btn btn-sm btn-dark">View All Subscriptions &rarr;</a>
                                </div>
                                <div class="card-body">
                                    <table id="dashboard-investments-datatable" class="table table-hover w-100">
                                        <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>Reference</th>
                                            <th>User</th>
                                            <th>Plan</th>
                                            <th>Capital</th>
                                            <th>Expected Return</th>
                                            <th>Status</th>
                                            <th>Submitted At</th>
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

    @push('scripts')
        <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
        <script>
            $(document).ready(function() {
                $('#dashboard-investments-datatable').DataTable({
                    processing: true,
                    serverSide: true,
                    pageLength: 10,
                    ajax: {
                        url: '{{ route("admin.investments.data") }}',
                        data: function (d) {
                            d.status = 'all';
                        }
                    },
                    columns: [
                        { data: 'DT_RowIndex', name: 'id', orderable: false, searchable: false },
                        { data: 'reference', name: 'reference' },
                        { data: 'user', name: 'user_id' },
                        { data: 'plan', name: 'investment_plan_id' },
                        { data: 'amount', name: 'amount' },
                        { data: 'expected_total_return', name: 'expected_total_return' },
                        { data: 'status', name: 'status' },
                        { data: 'created_at', name: 'created_at' },
                        { data: 'action', name: 'action', orderable: false, searchable: false }
                    ]
                });
            });
        </script>
    @endpush
@endsection
