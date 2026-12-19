@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page">
            <div class="content">
                <div class="container-fluid">
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="page-title-box">
                                <h1 class="page-title text-dark">Balance Migration Report</h1>
                            </div>
                        </div>
                    </div>

                    <div class="row mb-4">
                        <div class="col-md-4">
                            <div class="card stats-card border-left-success">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Total Refunded</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ $refunded_count }} Users</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card stats-card border-left-warning">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Restricted Accounts</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">{{ $restricted_count }} Users</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="card stats-card border-left-info">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Total Migrated Volume</div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">₦{{ number_format($total_migrated_amount, 2) }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card shadow-sm border-0">
                        <div class="card-body">
                            <table id="migration-datatable" class="table table-hover dt-responsive nowrap w-100">
                                <thead>
                                <tr>
                                    <th>User ID</th>
                                    <th>User Details</th>
                                    <th>Refund Status</th>
                                    <th>Account Status</th>
                                    <th>Amount Sent</th>
                                    <th>Date</th>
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

    @push('scripts')
        <!-- DataTables JS -->
        <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
        <script>
            $(document).ready(function () {
                $('#migration-datatable').DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: "{{ route('balance_migration') }}",
                    columns: [
                        { data: 'user_id', name: 'user_id' },
                        { data: 'name', name: 'user.first_name' }, // Searchable through relationship
                        { data: 'refund_status', name: 'status' },
                        { data: 'account_status', name: 'user.is_account_restricted', searchable: false },
                        { data: 'amount', name: 'amount' },
                        { data: 'date', name: 'created_at' }
                    ],
                    order: [[5, 'desc']]
                });
            });
        </script>
    @endpush
@endsection
