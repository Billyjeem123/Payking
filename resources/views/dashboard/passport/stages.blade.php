@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Header -->
                    <div class="row mb-3 align-items-center">
                        <div class="col-md-6">
                            <h1 class="page-title text-dark">{{ $page_title ?? 'Passport Processing Stages Pipeline' }}</h1>
                        </div>
                        <div class="col-md-6 text-end">
                            <button class="btn btn-primary px-3" id="add-stage-btn">
                                <i class="uil-plus-circle me-1"></i> Add Processing Stage
                            </button>
                        </div>
                    </div>

                    <!-- Filter Bar Card -->
                    <div class="card border-0 shadow-sm mb-3">
                        <div class="card-body p-3">
                            <div class="row align-items-center">
                                <div class="col-md-4">
                                    <label class="form-label fw-bold small text-muted">FILTER BY PASSPORT SERVICE</label>
                                    <select id="filter-service-id" class="form-select">
                                        <option value="">All Services Pipeline</option>
                                        @foreach($services as $svc)
                                            <option value="{{ $svc->id }}">{{ $svc->service_category }} - {{ $svc->passport_type }} ({{$svc->country_name }})</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Stages DataTable Card -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="stages-datatable" class="table table-hover dt-responsive nowrap w-100">
                                    <thead>
                                    <tr>
                                        <th>Order</th>
                                        <th>Passport Service</th>
                                        <th>Passport Specification</th>
                                        <th>Stage Title</th>
                                        <th>Checkpoint Description</th>
                                        <th>Actions</th>
                                    </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Add / Edit Stage Modal -->
                    <div class="modal fade" id="stageModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <form id="stage-form">
                                    @csrf
                                    <input type="hidden" name="id" id="stage-id">

                                    <div class="modal-header bg-light">
                                        <h4 class="modal-title text-dark" id="modal-stage-title">Configure Pipeline Stage</h4>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>

                                    <div class="modal-body">
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Passport Service Category</label>
                                            <select name="passport_service_id" id="modal-service-id" class="form-select" required>
                                                @foreach($services as $svc)
                                                    <option value="{{ $svc->id }}">{{ $svc->service_category }} - {{ $svc->passport_type }} ({{$svc->country_name }})</option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Sequence Order Step</label>
                                            <input type="number" name="sort_order" id="stage-sort-order" class="form-control" placeholder="1" min="1" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Stage Title</label>
                                            <input type="text" name="stage_title" id="stage-title-input" class="form-control" placeholder="e.g. Document Verification" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Stage Description / Notes</label>
                                            <textarea name="stage_description" id="stage-desc-input" class="form-control" rows="3" placeholder="Description visible to applicant in tracking timeline..."></textarea>
                                        </div>
                                    </div>

                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" class="btn btn-primary" id="save-stage-btn">Save Stage</button>
                                    </div>
                                </form>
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
            // 1. Initialize DataTable
            var table = $('#stages-datatable').DataTable({
                processing: true,
                serverSide: false,
                ajax: {
                    url: "{{ route('admin.passport.stages.data') }}",
                    data: function(d) {
                        d.passport_service_id = $('#filter-service-id').val();
                    }
                },
                columns: [
                    { data: 'step_number', name: 'step_number' },
                    { data: 'service_name', name: 'service_name' },
                    { data: 'passport_type', name: 'passport_type' },
                    { data: 'stage_title', name: 'stage_title' },
                    { data: 'description', name: 'description' },
                    { data: 'actions', orderable: false, searchable: false },
                ],
                pageLength: 25,
                scrollX: true,
            });

            // Reload table on service filter change
            $('#filter-service-id').on('change', function() {
                table.ajax.reload();
            });

            // 2. Open Create Modal
            $('#add-stage-btn').on('click', function() {
                $('#stage-form')[0].reset();
                $('#stage-id').val('');
                $('#modal-stage-title').text('Add New Processing Stage');
                $('#stageModal').modal('show');
            });

            // 3. Open Edit Modal
            $('#stages-datatable tbody').on('click', '.edit-stage-btn', function() {
                const serviceId = $(this).data('service-id');
                const step = $(this).data('step');
                const title = $(this).data('title');
                const desc = $(this).data('description');

                $('#modal-service-id').val(serviceId);
                $('#stage-sort-order').val(step);
                $('#stage-title-input').val(title);
                $('#stage-desc-input').val(desc);
                $('#modal-stage-title').text('Edit Pipeline Stage');

                $('#stageModal').modal('show');
            });

            // 4. Save Form
            $('#stage-form').on('submit', function(e) {
                e.preventDefault();
                $('#save-stage-btn').prop('disabled', true).text('Saving...');

                $.ajax({
                    url: "{{ route('admin.passport.stages.store') }}",
                    type: 'POST',
                    data: $(this).serialize(),
                    success: function(res) {
                        $('#save-stage-btn').prop('disabled', false).text('Save Stage');
                        $('#stageModal').modal('hide');
                        table.ajax.reload();
                        alert(res.message);
                    }
                });
            });

            // 5. Delete Stage Handler
            $('#stages-datatable tbody').on('click', '.delete-stage-btn', function() {
                if (confirm('Are you sure you want to delete this stage step from the pipeline?')) {
                    const id = $(this).data('id');$.ajax({
                        url: `/admin/passport/stages/${id}`,
                        type: 'DELETE',
                        data: { _token: "{{ csrf_token() }}" },
                        success: function(res) {
                            table.ajax.reload();
                            alert(res.message);
                        }
                    });
                }
            });
        });
    </script>
@endpush
