@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-3">
                        <div class="col-12">
                            <div class="page-title-box">
                                <h4 class="page-title mb-1">Crypto Users &amp; Wallets</h4>
                                <p class="text-muted mb-0">Inspect every user's NGN wallet, Quidax crypto wallets (local vs. live provider), and USD virtual cards.</p>
                            </div>
                        </div>
                    </div>

                    <!-- KPI Cards -->
                    <div class="row mb-3">
                        <div class="col-md-3">
                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <div class="text-muted small text-uppercase fw-bold">Total Users</div>
                                    <h3 class="mb-0 mt-1">{{ number_format($stats['total_users']) }}</h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <div class="text-muted small text-uppercase fw-bold">Quidax Mapped Users</div>
                                    <h3 class="mb-0 mt-1 text-primary">{{ number_format($stats['quidax_mapped']) }}</h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <div class="text-muted small text-uppercase fw-bold">Users With Virtual Cards</div>
                                    <h3 class="mb-0 mt-1 text-info">{{ number_format($stats['users_with_vcards']) }}</h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card shadow-sm">
                                <div class="card-body">
                                    <div class="text-muted small text-uppercase fw-bold">Wallets With Drift</div>
                                    <h3 class="mb-0 mt-1 {{ $stats['wallets_with_drift'] > 0 ? 'text-danger' : 'text-success' }}">
                                        {{ number_format($stats['wallets_with_drift']) }}
                                    </h3>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Filter & Users DataTable -->
                    <div class="card shadow-sm">
                        <div class="card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="card-title mb-0">Users &amp; Wallet Overview</h5>
                            <div class="d-flex align-items-center gap-2">
                                <label for="users-wallets-filter" class="form-label mb-0 small text-muted fw-semibold">Filter:</label>
                                <select id="users-wallets-filter" class="form-select form-select-sm" style="width: auto; min-width: 190px;">
                                    <option value="all" {{ $filter === 'all' ? 'selected' : '' }}>All Users</option>
                                    <option value="quidax_only" {{ $filter === 'quidax_only' ? 'selected' : '' }}>Quidax Mapped Only</option>
                                    <option value="with_drift" {{ $filter === 'with_drift' ? 'selected' : '' }}>With Balance Drift</option>
                                </select>
                            </div>
                        </div>

                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="users-wallets-datatable" class="table table-hover dt-responsive nowrap w-100 align-middle">
                                    <thead class="table-light">
                                    <tr>
                                        <th>ID</th>
                                        <th>User</th>
                                        <th>NGN Wallet</th>
                                        <th>Quidax Sub-Account</th>
                                        <th>Quidax Wallets</th>
                                        <th>Virtual Cards / USDT</th>
                                        <th>Crypto-to-Cash</th>
                                        <th class="text-end">Action</th>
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

    @push('scripts')
        <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

        <script>
            $(document).ready(function () {
                const table = $('#users-wallets-datatable').DataTable({
                    processing: true,
                    serverSide: true,
                    pageLength: 25,
                    order: [[0, 'desc']],
                    ajax: {
                        url: "{{ route('crypto.users.wallets.data') }}",
                        type: 'GET',
                        data: function (d) {
                            d.filter = $('#users-wallets-filter').val();
                        }
                    },
                    language: {
                        search: '',
                        searchPlaceholder: 'Search name, email, phone, or Quidax ID...'
                    },
                    columns: [
                        { data: 'id', name: 'users.id' },
                        { data: 'user', name: 'users.first_name', orderable: false },
                        { data: 'ngn_wallet', name: 'ngn_wallet', orderable: false, searchable: false },
                        { data: 'quidax_account', name: 'quidax_account', orderable: false, searchable: false },
                        { data: 'quidax_wallets', name: 'quidax_wallet_count', searchable: false },
                        { data: 'virtual_cards', name: 'virtual_cards_count', searchable: false },
                        { data: 'crypto_to_cash', name: 'crypto_to_cash', orderable: false, searchable: false },
                        { data: 'action', name: 'action', orderable: false, searchable: false, className: 'text-end' },
                    ]
                });

                $('#users-wallets-filter').on('change', function () {
                    table.ajax.reload();
                });
            });
        </script>
    @endpush
@endsection
