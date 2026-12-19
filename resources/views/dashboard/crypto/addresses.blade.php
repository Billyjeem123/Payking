@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="page-title-box">
                                <h1 class="page-title text-dark">Crypto Deposit Addresses</h1>
                            </div>
                        </div>
                    </div>

                    <div id="address-alert-container"></div>

                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <table id="addresses-datatable" class="table table-hover dt-responsive nowrap w-100">
                                <thead>
                                <tr>
                                    <th>User</th>
                                    <th>Provider</th>
                                    <th>Asset</th>
                                    <th>Network</th>
                                    <th>Address</th>
                                    <th>Status</th>
                                    <th>Created At</th>
                                    <th>Actions</th>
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
        <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
        <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

        <script>
            $(document).ready(function () {
                const table = $('#addresses-datatable').DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: {
                        url: "{{ route('crypto.deposit.addresses.data') }}",
                        type: 'GET'
                    },
                    order: [[6, 'desc']],
                    columns: [
                        {
                            data: 'user',
                            render: function(data) {
                                return `<strong>${data.name}</strong><br><small class="text-muted">${data.email}</small>`;
                            }
                        },
                        { data: 'provider', name: 'provider' },
                        { data: 'asset', name: 'asset' },
                        { data: 'network', name: 'network' },
                        {
                            data: 'address',
                            render: function(data) {
                                return `<code class="bg-light text-dark px-2 py-1 rounded">${data}</code>`;
                            }
                        },
                        { data: 'is_active', name: 'is_active' },
                        { data: 'created_at', name: 'created_at' },
                        { data: 'actions', name: 'actions', orderable: false, searchable: false },
                    ]
                });

                function showAlert(type, message) {
                    const html = `
                        <div class="alert alert-${type} alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
                            ${message}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>`;
                    $('#address-alert-container').html(html);
                }

                $('#addresses-datatable').on('click', '.delete-address-btn', function () {
                    const btn = $(this);
                    const url = btn.data('url');
                    const address = btn.data('address');

                    if (!confirm(`Are you sure you want to delete this deposit address?\n\n${address}`)) {
                        return;
                    }

                    btn.prop('disabled', true);

                    fetch(url, {
                        method: 'DELETE',
                        headers: {
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                    .then(async res => {
                        const data = await res.json().catch(() => ({}));
                        if (res.ok && data.status) {
                            showAlert('success', data.message || 'Deposit address deleted successfully.');
                            table.ajax.reload(null, false);
                        } else {
                            showAlert('danger', data.message || 'Failed to delete deposit address.');
                            btn.prop('disabled', false);
                        }
                    })
                    .catch(() => {
                        showAlert('danger', 'Network error while deleting deposit address.');
                        btn.prop('disabled', false);
                    });
                });
            });
        </script>
    @endpush
@endsection
