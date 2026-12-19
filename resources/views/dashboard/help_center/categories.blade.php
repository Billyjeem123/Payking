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
                            <a href="{{ route('admin.help-center.articles.index') }}" class="btn btn-outline-secondary me-2">
                                <i class="uil-file-alt me-1"></i> Back to Articles
                            </a>
                            <button type="button" class="btn btn-primary" id="btn-create-category">
                                <i class="uil-plus me-1"></i> Add Support Category
                            </button>
                        </div>
                    </div>

                    <!-- DataTable Card -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="help-categories-datatable" class="table table-hover dt-responsive nowrap w-100">
                                    <thead>
                                    <tr>
                                        <th>Order</th>
                                        <th>Category Name</th>
                                        <th>Card Subtitle</th>
                                        <th>Articles</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Create / Edit Category Modal -->
                    <div class="modal fade" id="categoryFormModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog">
                            <form id="categoryForm" class="modal-content">
                                @csrf
                                <input type="hidden" name="id" id="category-id">
                                <div class="modal-header bg-light">
                                    <h4 class="modal-title text-dark" id="categoryModalTitle">Add Support Category</h4>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Category Name <span class="text-danger">*</span></label>
                                        <input type="text" name="name" id="category-name" class="form-control" placeholder="e.g. Card Issues" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Card Subtitle</label>
                                        <input type="text" name="subtitle" id="category-subtitle" class="form-control" placeholder="e.g. Declined, blocked or lost">
                                    </div>
                                    <div class="row g-3 mb-3">
                                        <div class="col-md-8">
                                            <label class="form-label fw-semibold">Icon Class (Unicons)</label>
                                            <input type="text" name="icon" id="category-icon" class="form-control" value="uil-question-circle" placeholder="uil-credit-card">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label fw-semibold">Sort Order</label>
                                            <input type="number" name="sort_order" id="category-order" class="form-control" value="0" min="0">
                                        </div>
                                    </div>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="is_active" id="category-active" value="1" checked>
                                        <label class="form-check-label fw-semibold" for="category-active">Active</label>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-primary" id="saveCategoryBtn">Save Category</button>
                                </div>
                            </form>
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
            var table = $('#help-categories-datatable').DataTable({
                processing: true,
                serverSide: false,
                ajax: "{{ route('admin.help-center.categories.data') }}",
                columns: [
                    { data: 'sort_order', name: 'sort_order' },
                    { data: 'name', name: 'name' },
                    { data: 'subtitle', name: 'subtitle' },
                    { data: 'articles_count', name: 'articles_count' },
                    { data: 'status', name: 'status' },
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        render: function (data, type, row) {
                            const payload = JSON.stringify(row.raw_payload).replace(/'/g, "&apos;");
                            return `
                                <button type="button" class="btn btn-sm btn-outline-primary edit-category-btn me-1" data-payload='${payload}'>
                                    <i class="uil-edit"></i> Edit
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger delete-category-btn" data-id="${row.id}">
                                    <i class="uil-trash-alt"></i>
                                </button>`;
                        }
                    },
                ],
                order: [[0, 'asc']]
            });

            $('#btn-create-category').on('click', function () {
                $('#categoryForm')[0].reset();
                $('#category-id').val('');
                $('#category-active').prop('checked', true);
                $('#categoryModalTitle').text('Add Support Category');
                $('#categoryFormModal').modal('show');
            });

            $('#help-categories-datatable tbody').on('click', '.edit-category-btn', function () {
                const raw = $(this).data('payload');
                $('#category-id').val(raw.id);
                $('#category-name').val(raw.name);
                $('#category-subtitle').val(raw.subtitle);
                $('#category-icon').val(raw.icon);
                $('#category-order').val(raw.sort_order);
                $('#category-active').prop('checked', Boolean(raw.is_active));
                $('#categoryModalTitle').text('Edit Support Category');
                $('#categoryFormModal').modal('show');
            });

            $('#categoryForm').on('submit', function (e) {
                e.preventDefault();
                const btn = $('#saveCategoryBtn');
                btn.prop('disabled', true).text('Saving...');

                $.ajax({
                    url: "{{ route('admin.help-center.categories.store') }}",
                    method: "POST",
                    data: $(this).serialize(),
                    success: function () {
                        $('#categoryFormModal').modal('hide');
                        table.ajax.reload(null, false);
                    },
                    error: function (xhr) {
                        alert(xhr.responseJSON?.message || 'Failed to save category.');
                    },
                    complete: function () {
                        btn.prop('disabled', false).text('Save Category');
                    }
                });
            });

            $('#help-categories-datatable tbody').on('click', '.delete-category-btn', function () {
                if (!confirm('Deleting this category will also delete its articles. Continue?')) return;
                const id = $(this).data('id');

                $.ajax({
                    url: `/admin/help-center/categories/${id}`,
                    method: "DELETE",
                    data: { _token: "{{ csrf_token() }}" },
                    success: function () {
                        table.ajax.reload(null, false);
                    }
                });
            });
        });
    </script>
@endpush
