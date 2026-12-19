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

                    <div class="row">
                        <div class="col-12">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title mb-0">Investments Ledger Logs</h4>
                                    <input type="hidden" id="status-filter" value="{{ $filter }}">
                                </div>
                                <div class="card-body">
                                    <table id="investments-datatable" class="table table-hover w-100">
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
                $('#investments-datatable').DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: {
                        url: '{{ route("admin.investments.data") }}',
                        data: function (d) {
                            d.status = $('#status-filter').val();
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
