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
                        <div class="col-md-6 text-end">
                            <a href="{{ route('payment.index') }}" class="btn btn-outline-primary">
                                <i class="uil-credit-card me-1"></i> View Payment Webhooks
                            </a>
                        </div>
                    </div>

                    <!-- Filter Navigation Tabs -->
                    <div class="row mb-3">
                        <div class="col-12">
                            <ul class="nav nav-pills bg-white p-2 rounded shadow-sm border">
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'all' ? 'active bg-primary' : 'text-dark' }}"
                                       href="{{ route('sugo.index', ['status' => 'all']) }}">
                                        <i class="uil-list-ul me-1"></i> All Events ({{ $stats['total'] }})
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'processed' ? 'active bg-success text-white fw-bold' : 'text-dark' }}"
                                       href="{{ route('sugo.index', ['status' => 'processed']) }}">
                                        <i class="uil-check-circle me-1"></i> Processed ({{ $stats['processed'] }})
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'received' ? 'active bg-info text-white' : 'text-dark' }}"
                                       href="{{ route('sugo.index', ['status' => 'received']) }}">
                                        <i class="uil-inbox me-1"></i> Received ({{ $stats['received'] }})
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'failed' ? 'active bg-danger text-white' : 'text-dark' }}"
                                       href="{{ route('sugo.index', ['status' => 'failed']) }}">
                                        <i class="uil-times-circle me-1"></i> Failed ({{ $stats['failed'] }})
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- DataTable Card -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="sugo-webhooks-datatable" class="table table-hover dt-responsive nowrap w-100">
                                    <thead>
                                    <tr>
                                        <th>Event Key</th>
                                        <th>Event Type</th>
                                        <th>Reference</th>
                                        <th>Description</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                        <th>Attempts</th>
                                        <th>Received At</th>
                                        <th>Actions</th>
                                    </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- SUGO Payload Inspector Modal -->
                    <div class="modal fade" id="sugoPayloadInspectModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-xl">
                            <div class="modal-content">
                                <div class="modal-header bg-light">
                                    <h4 class="modal-title text-dark">SUGO Webhook Inspector</h4>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="p-3 bg-light rounded border mb-3">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <p class="mb-1"><strong>Event Key:</strong> <span id="sugo-modal-key" class="font-monospace">-</span></p>
                                                <p class="mb-1"><strong>Event Type:</strong> <span id="sugo-modal-type" class="fw-bold text-primary">-</span></p>
                                                <p class="mb-0"><strong>Reference:</strong> <span id="sugo-modal-ref" class="font-monospace">-</span></p>
                                            </div>
                                            <div class="col-md-6">
                                                <p class="mb-1"><strong>Status:</strong> <span id="sugo-modal-status" class="fw-bold">-</span></p>
                                                <p class="mb-1"><strong>Attempts:</strong> <span id="sugo-modal-attempts">-</span></p>
                                                <p class="mb-0"><strong>Received At:</strong> <span id="sugo-modal-created">-</span></p>
                                            </div>
                                        </div>
                                    </div>

                                    <div id="sugo-modal-error-wrapper" class="mb-3 d-none">
                                        <h6 class="fw-bold text-danger"><i class="uil-bug me-1"></i> Exception Error Detail</h6>
                                        <pre id="sugo-modal-error-content" class="p-3 bg-dark text-danger rounded font-monospace fs-12 mb-0" style="max-height: 150px; overflow-y: auto; white-space: pre-wrap;"></pre>
                                    </div>

                                    <h6 class="fw-bold text-dark mb-2"><i class="uil-brackets-curly text-success me-1"></i> Full Webhook JSON (`payload`)</h6>
                                    <pre id="sugo-modal-json-tree" class="p-3 bg-dark text-success rounded font-monospace fs-13 mb-0" style="max-height: 400px; overflow-y: auto;"></pre>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-warning replay-sugo-btn me-auto" id="sugo-modal-replay-btn">
                                        <i class="uil-sync me-1"></i> Queue Replay Event
                                    </button>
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

            var table = $('#sugo-webhooks-datatable').DataTable({
                processing: true,
                serverSide: false,
                ajax: {
                    url: "{{ route('sugo.data') }}",
                    data: { status: activeTab }
                },
                columns: [
                    { data: 'event_key', name: 'event_key' },
                    { data: 'event_type', name: 'event_type' },
                    { data: 'reference', name: 'reference' },
                    { data: 'description', name: 'description' },
                    { data: 'amount', name: 'amount' },
                    { data: 'status', name: 'status' },
                    { data: 'attempts', name: 'attempts' },
                    { data: 'created_at', name: 'created_at' },
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        render: function (data, type, row) {
                            const payload = JSON.stringify(row.raw_payload).replace(/'/g, "&apos;");
                            return `
                                <button type="button" class="btn btn-sm btn-outline-primary view-sugo-payload-btn" data-payload='${payload}'>
                                    <i class="uil-eye me-1"></i> Inspect
                                </button>`;
                        }
                    },
                ],
                pageLength: 25,
                scrollX: true,
                order: [[7, 'desc']]
            });

            // Inspect SUGO Event Click Handler
            $('#sugo-webhooks-datatable tbody').on('click', '.view-sugo-payload-btn', function() {
                const raw = $(this).data('payload');

                $('#sugo-modal-key').text(raw.event_key);
                $('#sugo-modal-type').text(raw.event_type);
                $('#sugo-modal-ref').text(raw.reference);
                $('#sugo-modal-status').html(raw.status.toUpperCase());
                $('#sugo-modal-attempts').text(raw.attempts);
                $('#sugo-modal-created').text(raw.created_at || 'N/A');

                if (raw.last_error) {
                    $('#sugo-modal-error-content').text(raw.last_error);
                    $('#sugo-modal-error-wrapper').removeClass('d-none');
                } else {
                    $('#sugo-modal-error-wrapper').addClass('d-none');
                }

                $('#sugo-modal-json-tree').text(JSON.stringify(raw.payload, null, 4));
                $('#sugo-modal-replay-btn').data('id', raw.id);

                $('#sugoPayloadInspectModal').modal('show');
            });

            // Replay SUGO Event Handler
            $('#sugo-modal-replay-btn').on('click', function() {
                const id = $(this).data('id');
                if (!id) return;

                if (!confirm("Are you sure you want to reset and replay this SUGO webhook event?")) {
                    return;
                }

                const $btn = $(this);
                $btn.prop('disabled', true).html('<i class="uil-sync spin me-1"></i> Queueing...');

                $.ajax({
                    url: "{{ url('sugo/replay') }}/" + id,
                    type: "POST",
                    data: {
                        _token: "{{ csrf_token() }}"
                    },
                    success: function(res) {
                        alert(res.message || "SUGO event queued for replay.");
                        $('#sugoPayloadInspectModal').modal('hide');
                        table.ajax.reload(null, false);
                    },
                    error: function(err) {
                        alert(err.responseJSON?.message || "Replay failed.");
                    },
                    complete: function() {
                        $btn.prop('disabled', false).html('<i class="uil-sync me-1"></i> Queue Replay Event');
                    }
                });
            });
        });
    </script>
@endpush
