@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-3">
                        <div class="col-md-12">
                            <div class="page-title-box">
                                <h4 class="page-title text-dark">Crypto Sell Reports</h4>
                                <p class="text-muted">Manage and verify crypto-to-naira exchange requests.</p>
                            </div>
                        </div>
                    </div>

                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card stats-card border-left-info shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Volume (USD)</div>
                                    <div class="h4 mb-0 font-weight-bold text-gray-800">${{ number_format($total_amount_usd, 2) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-success shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Approved Payouts</div>
                                    <div class="h4 mb-0 font-weight-bold text-gray-800">₦{{ number_format($total_payout_ngn, 2) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-warning shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Pending Orders</div>
                                    <div class="h4 mb-0 font-weight-bold text-gray-800">{{ number_format($pending_count) }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card border-left-danger shadow-sm">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Declined</div>
                                    <div class="h4 mb-0 font-weight-bold text-gray-800">{{ number_format($declined_count) }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card shadow-sm">
                        <div class="card-body">
                            <table id="crypto-datatable" class="table table-hover dt-responsive nowrap w-100 table-centered">
                                <thead class="table-light">
                                <tr>
                                    <th>Trx ID</th>
                                    <th>User</th>
                                    <th>Asset / Network</th>
                                    <th>USD Amount</th>
                                    <th>Expected Payout</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                    <th>Actions</th>
                                </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="modal fade" id="cryptoDetailModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header bg-light">
                                    <h5 class="modal-title">Crypto Transaction Verification</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="row">
                                        <div class="col-md-6 border-end">
                                            <h6>User Information</h6>
                                            <p class="mb-1"><strong>Name:</strong> <span id="txn-user"></span></p>
                                            <p class="mb-1"><strong>Email:</strong> <span id="txn-email"></span></p>
                                            <hr>
                                            <h6>Order Details</h6>
                                            <p class="mb-1"><strong>Asset:</strong> <span id="txn-asset"></span></p>
                                            <p class="mb-1"><strong>USD Amount:</strong> $<span id="txn-usd"></span></p>
                                            <p class="mb-1"><strong>Admin Rate:</strong> ₦<span id="txn-rate"></span> / $1</p>
                                            <p class="mb-1"><strong>Expected Payout:</strong> <span class="text-success fw-bold">₦</span><span id="txn-naira" class="text-success fw-bold"></span></p>
                                            <p class="mb-1"><strong>Transaction Hash:</strong> <br><small class="text-primary" id="txn-hash"></small></p>
                                            <p class="mb-1 text-danger"><strong>Rejection Reason:</strong> <span id="txn-rejection"></span></p>
                                        </div>


                                        <div class="col-md-6">
                                            <h6>Proof of Payment</h6>
                                            <div id="proof-container" class="text-center bg-dark rounded p-2" style="min-height: 200px;">
                                            </div>
                                            <div class="mt-2 text-center">
                                                <a id="proof-download" href="#" target="_blank" class="btn btn-sm btn-outline-primary">View Full Image</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer bg-light">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                    <div id="action-buttons">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>


                    <div class="modal fade" id="rejectModal" tabindex="-1">
                        <div class="modal-dialog">
                            <form id="rejectForm" method="POST">
                                @csrf
                                <div class="modal-content">
                                    <div class="modal-header">
                                        <h5 class="modal-title">Reject Transaction</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>

                                    <div class="modal-body">
                                        <label>Reason</label>
                                        <textarea name="reason" class="form-control" required></textarea>
                                    </div>

                                    <div class="modal-footer">
                                        <button type="submit" class="btn btn-danger">Reject</button>
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <style>
        .stats-card { border-radius: 8px; border: none; border-left: 4px solid; }
        .border-left-success { border-left-color: #0acf97 !important; }
        .border-left-info { border-left-color: #39afd1 !important; }
        .border-left-warning { border-left-color: #ffbc00 !important; }
        .border-left-danger { border-left-color: #fa5c7c !important; }
        .font-10 { font-size: 10px; }
    </style>
@endsection

@push('scripts')
    <!-- DataTables JS -->
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

    <script>
        $(document).ready(function () {
            var table = $('#crypto-datatable').DataTable({
                processing: true,
                serverSide: true,
                ajax: "{{ route('all.crypto.data') }}",
                order: [[6, 'desc']], // Orders by Created At
                columns: [
                    { data: 'id', name: 'id' }, // Maps to the formatted ID
                    { data: 'user_info', name: 'user_info' }, // Already contains HTML from Controller
                    { data: 'asset', name: 'asset' },         // Already contains HTML from Controller
                    { data: 'amount_usd', name: 'amount_usd' },
                    { data: 'amount_naira', name: 'expected_naira' },
                    { data: 'status_formatted', name: 'status' },
                    { data: 'created_at', name: 'created_at' },
                    { data: 'actions', orderable: false, searchable: false },
                ]
            });

            // Populate Modal
            $('#crypto-datatable tbody').on('click', '.view-transaction', function () {
                const btn = $(this);

                // Mapping the data-attributes from your actions.blade.php
                $('#txn-user').text(btn.data('user'));
                $('#txn-email').text(btn.data('email'));
                $('#txn-asset').text(btn.data('asset'));
                $('#txn-usd').text(btn.data('usd'));
                $('#txn-rate').text(btn.data('rate'));
                $('#txn-naira').text(btn.data('naira'));

                // Clean Rejection Reason Logic
                const reason = btn.data('rejection');
                if (reason && reason !== 'null') {
                    $('#txn-rejection').text(reason);
                    $('#rejection-container').show(); // Ensure you wrap the rejection in this ID
                } else {
                    $('#rejection-container').hide();
                }

                $('#txn-hash').text(btn.data('hash') || 'No hash provided');

                // Image Logic
                const proofUrl = btn.data('proof');
                if(proofUrl) {
                    $('#proof-container').html(`<img src="${proofUrl}" class="img-fluid rounded" style="max-height: 350px; cursor: pointer;" onclick="window.open('${proofUrl}', '_blank')">`);
                    $('#proof-download').attr('href', proofUrl).show();
                } else {
                    $('#proof-container').html('<p class="text-muted">No proof uploaded</p>');
                    $('#proof-download').hide();
                }

                $('#cryptoDetailModal').modal('show');
            });
        });
    </script>




<script>

    let rejectUrlTemplate = "{{ route('crypto.transactions.reject', ':id') }}";
    $(document).on('click', '.open-reject-modal', function () {

        let txnId = $(this).data('id');

        let actionUrl = rejectUrlTemplate.replace(':id', txnId);

        $('#rejectForm').attr('action', actionUrl);

        let modal = new bootstrap.Modal(document.getElementById('rejectModal'));
        modal.show();
    });
</script>
@endpush
