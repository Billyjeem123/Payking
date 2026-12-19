@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Header -->
                    <div class="row mb-3 align-items-center pt-3">
                        <div class="col-md-6">
                            <h1 class="page-title text-dark">{{ $page_title }}</h1>
                        </div>
                    </div>

                    <!-- Metrics / Stats Cards Bar -->
                    <div class="row mb-3">
                        <div class="col-md-3">
                            <div class="card border-0 shadow-sm bg-success text-white">
                                <div class="card-body p-3">
                                    <h6 class="text-white-50 text-uppercase mt-0">Total Net Profit</h6>
                                    <h3 class="my-1 text-white">₦{{ number_format($total_profit_ngn, 2) }}</h3>
                                    <small class="text-white-50">Total platform markup earned</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card border-0 shadow-sm bg-primary text-white">
                                <div class="card-body p-3">
                                    <h6 class="text-white-50 text-uppercase mt-0">Gross Volume</h6>
                                    <h3 class="my-1 text-white">₦{{ number_format($total_volume_ngn, 2) }}</h3>
                                    <small class="text-white-50">Total charged user purchases</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card border-0 shadow-sm bg-info text-white">
                                <div class="card-body p-3">
                                    <h6 class="text-white-50 text-uppercase mt-0">Successful Orders</h6>
                                    <h3 class="my-1 text-white">{{ number_format($completed_count) }}</h3>
                                    <small class="text-white-50">Delivered gift card orders</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card border-0 shadow-sm bg-danger text-white">
                                <div class="card-body p-3">
                                    <h6 class="text-white-50 text-uppercase mt-0">Refunded Orders</h6>
                                    <h3 class="my-1 text-white">{{ number_format($refunded_count) }}</h3>
                                    <small class="text-white-50">Failed and refunded orders</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Status Filter Navigation Tabs -->
                    <div class="row mb-3">
                        <div class="col-12">
                            <ul class="nav nav-pills bg-white p-2 rounded shadow-sm border">
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'all' ? 'active bg-primary' : 'text-dark' }}"
                                       href="{{ route('admin.buy-gift-cards.index', ['status' => 'all']) }}">
                                        <i class="uil-list-ul me-1"></i> All Purchases ({{ $total_transactions }})
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'completed' ? 'active bg-success text-white fw-bold' : 'text-dark' }}"
                                       href="{{ route('admin.buy-gift-cards.index', ['status' => 'completed']) }}">
                                        <i class="uil-check-circle me-1"></i> Completed ({{ $completed_count }})
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'processing' ? 'active bg-warning text-dark' : 'text-dark' }}"
                                       href="{{ route('admin.buy-gift-cards.index', ['status' => 'processing']) }}">
                                        <i class="uil-clock me-1"></i> Processing ({{ $processing_count }})
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'refunded' ? 'active bg-danger text-white' : 'text-dark' }}"
                                       href="{{ route('admin.buy-gift-cards.index', ['status' => 'refunded']) }}">
                                        <i class="uil-times-circle me-1"></i> Refunded ({{ $refunded_count }})
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>



                    <!-- Header with Action Button -->
                    <div class="row mb-3 align-items-center pt-3">
                        <div class="col-md-6">
                            <h1 class="page-title text-dark">{{ $page_title }}</h1>
                        </div>
                        <div class="col-md-6 text-end">
                            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#setMarkupModal">
                                <i class="uil-percentage me-1"></i> Set Profit Markup %
                            </button>
                        </div>
                    </div>

                    <!-- Set Charge Markup Percentage Modal -->
                    <!-- Set Charge Markup Percentage Modal -->
                    <div class="modal fade" id="setMarkupModal" tabindex="-1" aria-labelledby="setMarkupModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header bg-light">
                                    <h5 class="modal-title text-dark" id="setMarkupModalLabel">
                                        <i class="uil-percentage text-primary me-1"></i> Set Buy GiftCard Markup Rate
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <form action="{{ route('admin.buy-gift-cards.update-markup') }}" method="POST">
                                    @csrf
                                    <div class="modal-body">
                                        <p class="text-muted fs-14 mb-3">
                                            Specify the platform markup percentage to be charged on top of Sogo's base price when users purchase gift cards.
                                        </p>

                                        <div class="mb-3">
                                            <label for="buy_giftcard_markup_price" class="form-label fw-bold text-dark">Markup Percentage (%)</label>
                                            <div class="input-group">
                                                <input type="number"
                                                       step="0.01"
                                                       min="0"
                                                       max="100"
                                                       class="form-control"
                                                       id="buy_giftcard_markup_price"
                                                       name="buy_giftcard_markup_price"
                                                       value="{{ \App\Models\Settings::get('buy_giftcard_markup_price', '2.00') }}"
                                                       placeholder="e.g. 2.00"
                                                       required>
                                                <span class="input-group-text fw-bold">%</span>
                                            </div>
                                            <small class="text-muted">Example: A 2.0% markup on ₦100,000 cost charges the user ₦102,000.</small>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" class="btn btn-primary">
                                            <i class="uil-check-circle me-1"></i> Update Markup
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- DataTable Card -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="buy-giftcards-datatable" class="table table-hover dt-responsive nowrap w-100">
                                    <thead>
                                    <tr>
                                        <th>Reference</th>
                                        <th>Applicant Details</th>
                                        <th>Product Details</th>
                                        <th>Provider Cost</th>
                                        <th>User Charged</th>
                                        <th>Net Profit</th>
                                        <th>Status</th>
                                        <th>Purchased At</th>
                                        <th>Actions</th>
                                    </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Inspect Details Modal -->
                    <div class="modal fade" id="buyDetailsModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header bg-light">
                                    <h4 class="modal-title text-dark" id="modal-card-title">Gift Card Purchase Details</h4>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="p-3 bg-light rounded border mb-3">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <p class="mb-1"><strong>Tx Reference:</strong> <span id="modal-tx-ref">-</span></p>
                                                <p class="mb-1"><strong>Sogo Reference:</strong> <span id="modal-prov-ref">-</span></p>
                                                <p class="mb-0"><strong>Applicant:</strong> <span id="modal-user-info">-</span></p>
                                            </div>
                                            <div class="col-md-6">
                                                <p class="mb-1"><strong>Product:</strong> <span id="modal-product-name">-</span></p>
                                                <p class="mb-1"><strong>Face Value:</strong> <span id="modal-face-value">-</span></p>
                                                <p class="mb-0"><strong>Status:</strong> <span id="modal-status-badge">-</span></p>
                                            </div>
                                        </div>
                                    </div>

                                    <h6 class="fw-bold text-dark mb-2"><i class="uil-bill text-success me-1"></i> Financial Accounting Breakdown</h6>
                                    <div class="table-responsive mb-3">
                                        <table class="table table-sm table-bordered">
                                            <tr class="table-light">
                                                <th>Provider Cost (NGN)</th>
                                                <th>User Charged (NGN)</th>
                                                <th>Applied Markup</th>
                                                <th>Platform Profit (NGN)</th>
                                            </tr>
                                            <tr>
                                                <td id="modal-cost">-</td>
                                                <td id="modal-charged">-</td>
                                                <td id="modal-markup">-</td>
                                                <td id="modal-profit" class="fw-bold text-success">-</td>
                                            </tr>
                                        </table>
                                    </div>

                                    <h6 class="fw-bold text-dark mb-2"><i class="uil-brackets-curly me-1"></i> Raw Provider Response Payload</h6>
                                    <pre id="modal-raw-response" class="bg-dark text-white p-3 rounded" style="max-height: 200px; overflow-y: auto; font-size: 12px;"></pre>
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
            // Initialize DataTable
            var table = $('#buy-giftcards-datatable').DataTable({
                processing: true,
                serverSide: true,
                ajax: {
                    url: "{{ route('admin.buy-gift-cards.data') }}",
                    data: { status: activeTab }
                },
                columns: [
                    { data: 'transaction_reference', name: 'transaction_reference' },
                    { data: 'user_info', name: 'user_info' },
                    { data: 'product_details', name: 'product_details' },
                    { data: 'provider_cost', name: 'provider_cost_ngn' },
                    { data: 'user_charged', name: 'user_charged_ngn' },
                    { data: 'profit_ngn_formatted', name: 'profit_ngn' },
                    { data: 'status', name: 'status' }, // Matches DB column 'status'
                    { data: 'created_at', name: 'created_at' },
                    { data: 'actions', orderable: false, searchable: false },
                ],
                order: [[7, 'desc']],
                pageLength: 25,
                scrollX: true,
            });

            // Inspect Details Click Handler
            $('#buy-giftcards-datatable tbody').on('click', '.view-buy-details-btn', function() {
                const data = $(this).data('payload');

                $('#modal-tx-ref').text(data.ref);
                $('#modal-prov-ref').text(data.prov_ref);
                $('#modal-user-info').text(data.user);
                $('#modal-product-name').text(data.product);
                $('#modal-face-value').text(data.face_value);
                $('#modal-status-badge').text(data.status);

                $('#modal-cost').text(data.cost);
                $('#modal-charged').text(data.charged);
                $('#modal-markup').text(data.markup);
                $('#modal-profit').text(data.profit);

                $('#modal-raw-response').text(data.provider_resp ? JSON.stringify(data.provider_resp, null, 2) : 'No raw response available.');

                $('#buyDetailsModal').modal('show');
            });
        });
    </script>
@endpush
