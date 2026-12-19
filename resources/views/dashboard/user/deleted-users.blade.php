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
                                <h1 class="page-title text-dark">Deleted Users</h1>
                                <p class="text-muted mb-0">Soft-deleted accounts are blocked from logging in and preserved for financial auditing. You can restore any account below.</p>
                            </div>
                        </div>
                    </div>

                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
                            {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    @if(session('error'))
                        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
                            {{ session('error') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    <!-- Summary Card -->
                    <div class="row mb-4">
                        <div class="col-md-4">
                            <div class="card shadow-sm border-0" style="border-left: 4px solid #dc3545 !important;">
                                <div class="card-body">
                                    <div class="text-muted small fw-bold text-uppercase mb-1">Total Soft-Deleted Users</div>
                                    <div class="h4 mb-0 fw-bold text-danger">{{ number_format($count ?? 0) }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Deleted Users Table -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="deleted-users-datatable" class="table table-hover dt-responsive nowrap w-100 align-middle mb-0">
                                    <thead class="table-light">
                                    <tr>
                                        <th>User ID</th>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Phone</th>
                                        <th>Wallet Balance</th>
                                        <th>Deleted At</th>
                                        <th class="text-end">Actions</th>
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
                $('#deleted-users-datatable').DataTable({
                    processing: true,
                    serverSide: true,
                    pageLength: 25,
                    order: [[5, 'desc']],
                    ajax: {
                        url: "{{ route('deleted.users.data') }}",
                        type: 'GET'
                    },
                    columns: [
                        {
                            data: 'user_id',
                            name: 'id',
                            render: function (data) {
                                return `<span class="fw-bold text-danger font-monospace">${data}</span>`;
                            }
                        },
                        {
                            data: 'name',
                            name: 'name',
                            render: function (data) {
                                return `<strong>${data}</strong>`;
                            }
                        },
                        { data: 'email', name: 'email' },
                        { data: 'phone', name: 'phone', defaultContent: 'N/A' },
                        { data: 'wallet_balance', name: 'wallet_balance', orderable: false, searchable: false },
                        {
                            data: 'deleted_at_formatted',
                            name: 'deleted_at',
                            render: function (data) {
                                return `<span>${data.formatted}</span><small class="d-block text-muted">${data.human}</small>`;
                            }
                        },
                        { data: 'actions', name: 'actions', orderable: false, searchable: false, className: 'text-end' },
                    ]
                });
            });
        </script>
    @endpush
@endsection
