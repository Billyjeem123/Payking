@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-3 mt-2">
                        <div class="col-md-12">
                            <h2 class="page-title text-dark">{{ $title }}</h2>
                        </div>
                    </div>

                    <!-- Global Investment KPI Summary Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card shadow-sm border-0 border-start border-4 border-primary">
                                <div class="card-body">
                                    <small class="text-muted text-uppercase fw-bold">Total Investor Accounts</small>
                                    <h3 class="fw-bold text-dark mb-0 mt-1">{{ number_format($stats['total_investors']) }}</h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card shadow-sm border-0 border-start border-4 border-warning">
                                <div class="card-body">
                                    <small class="text-muted text-uppercase fw-bold">Total Locked Capital</small>
                                    <h3 class="fw-bold text-warning mb-0 mt-1">₦{{ number_format($stats['total_locked_capital'], 2) }}</h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card shadow-sm border-0 border-start border-4 border-success">
                                <div class="card-body">
                                    <small class="text-muted text-uppercase fw-bold">Available Yield Balance</small>
                                    <h3 class="fw-bold text-success mb-0 mt-1">₦{{ number_format($stats['total_unlocked_balance'], 2) }}</h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card shadow-sm border-0 border-start border-4 border-info">
                                <div class="card-body">
                                    <small class="text-muted text-uppercase fw-bold">Total ROI Paid Out</small>
                                    <h3 class="fw-bold text-info mb-0 mt-1">₦{{ number_format($stats['total_roi_paid_out'], 2) }}</h3>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- DataTables User Listing -->
                    <div class="row">
                        <div class="col-12">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light">
                                    <h4 class="card-title mb-0">Investors Ledger</h4>
                                </div>
                                <div class="card-body">
                                    <table id="portfolios-datatable" class="table table-hover w-100 align-middle">
                                        <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>Investor</th>
                                            <th>Main Balance</th>
                                            <th>Locked Capital</th>
                                            <th>Available Yield</th>
                                            <th>Total ROI Earned</th>
                                            <th>Plans</th>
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
                $('#portfolios-datatable').DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: '{{ route("admin.users.portfolios.data") }}',
                    columns: [
                        { data: 'DT_RowIndex', name: 'id', orderable: false, searchable: false },
                        { data: 'name', name: 'name' },
                        { data: 'main_balance', name: 'wallet.amount', orderable: false },
                        { data: 'locked_capital', name: 'investmentWallet.locked_balance', orderable: false },
                        { data: 'available_yield', name: 'investmentWallet.balance', orderable: false },
                        { data: 'total_roi', name: 'investmentWallet.total_roi_earned', orderable: false },
                        { data: 'plans_summary', name: 'id', orderable: false, searchable: false },
                        { data: 'action', name: 'action', orderable: false, searchable: false }
                    ]
                });
            });
        </script>
    @endpush
@endsection
