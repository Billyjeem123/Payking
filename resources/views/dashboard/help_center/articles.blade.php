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
                            <a href="{{ route('admin.help-center.categories.index') }}" class="btn btn-outline-secondary me-2">
                                <i class="uil-folder me-1"></i> Manage Categories
                            </a>
                            <button type="button" class="btn btn-primary" id="btn-create-article">
                                <i class="uil-plus me-1"></i> New Article
                            </button>
                        </div>
                    </div>

                    <!-- Filter Navigation Tabs -->
                    <div class="row mb-3">
                        <div class="col-12">
                            <ul class="nav nav-pills bg-white p-2 rounded shadow-sm border">
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'all' ? 'active bg-primary' : 'text-dark' }}"
                                       href="{{ route('admin.help-center.articles.index', ['filter' => 'all']) }}">
                                        <i class="uil-list-ul me-1"></i> All Articles ({{ $stats['total'] }})
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'popular' ? 'active bg-warning text-dark fw-bold' : 'text-dark' }}"
                                       href="{{ route('admin.help-center.articles.index', ['filter' => 'popular']) }}">
                                        <i class="uil-star me-1"></i> Popular Articles ({{ $stats['popular'] }})
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'published' ? 'active bg-success text-white fw-bold' : 'text-dark' }}"
                                       href="{{ route('admin.help-center.articles.index', ['filter' => 'published']) }}">
                                        <i class="uil-check-circle me-1"></i> Published ({{ $stats['published'] }})
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'unpublished' ? 'active bg-secondary text-white' : 'text-dark' }}"
                                       href="{{ route('admin.help-center.articles.index', ['filter' => 'unpublished']) }}">
                                        <i class="uil-file-edit-alt me-1"></i> Drafts ({{ $stats['unpublished'] }})
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- DataTable Card -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="help-articles-datatable" class="table table-hover dt-responsive nowrap w-100">
                                    <thead>
                                    <tr>
                                        <th>Article Title</th>
                                        <th>Category</th>
                                        <th>Read Time</th>
                                        <th>Status</th>
                                        <th>Engagement</th>
                                        <th>Last Updated</th>
                                        <th>Actions</th>
                                    </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Create / Edit Article Modal (data-bs-focus="false" prevents Bootstrap 5 from blocking CKEditor popups) -->
                    <div class="modal fade" id="articleFormModal" tabindex="-1" data-bs-focus="false" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <form id="articleForm" class="modal-content">
                                @csrf
                                <input type="hidden" name="id" id="article-id">
                                <div class="modal-header bg-light">
                                    <h4 class="modal-title text-dark" id="articleModalTitle">Create Help Article</h4>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label fw-semibold">Support Category <span class="text-danger">*</span></label>
                                            <select name="help_category_id" id="article-category" class="form-select" required>
                                                <option value="">-- Select Category --</option>
                                                @foreach($categories as $category)
                                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold">Tag / Subtitle</label>
                                            <input type="text" name="subtitle" id="article-subtitle" class="form-control" placeholder="e.g. Transfers">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold">Read Time (Mins)</label>
                                            <input type="number" name="read_time_minutes" id="article-read-time" class="form-control" value="2" min="1" max="60" required>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label fw-semibold">Article Title <span class="text-danger">*</span></label>
                                            <input type="text" name="title" id="article-title" class="form-control" placeholder="e.g. Why is my transfer still pending?" required>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label fw-semibold">Article Body <span class="text-danger">*</span></label>
                                            <textarea name="content" id="article-content" rows="8" class="form-control"></textarea>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="is_popular" id="article-popular" value="1">
                                                <label class="form-check-label fw-semibold" for="article-popular">
                                                    Mark as Popular Article (Pins to Help Center Home)
                                                </label>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="is_published" id="article-published" value="1" checked>
                                                <label class="form-check-label fw-semibold" for="article-published">
                                                    Published (Visible to users)
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-primary" id="saveArticleBtn">Save Article</button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Preview Article Modal (Matches Mobile Article Details Screen) -->
                    <div class="modal fade" id="previewArticleModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-md">
                            <div class="modal-content bg-dark text-white border-secondary">
                                <div class="modal-header border-secondary">
                                    <h6 class="modal-title text-white-50" id="preview-category">Category</h6>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <h4 class="fw-bold text-white mb-1" id="preview-title">-</h4>
                                    <small class="text-muted d-block mb-3" id="preview-meta">Updated - · 2 min read</small>
                                    <div id="preview-body" class="text-light lh-base"></div>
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
    {{-- CKEditor 4 (Remove this CDN line if CKEditor is already loaded globally in dashboard.layout.sms) --}}
    <script src="https://cdn.ckeditor.com/4.22.1/standard/ckeditor.js"></script>

    <script>
        $(document).ready(function () {
            const activeTab = "{{ $active_tab }}";

            // Initialize CKEditor 4 on #article-content
            if (typeof CKEDITOR !== 'undefined' && !CKEDITOR.instances['article-content']) {
                CKEDITOR.replace('article-content', {
                    height: 260,
                    removePlugins: 'elementspath',
                    resize_enabled: true
                });
            }

            var table = $('#help-articles-datatable').DataTable({
                processing: true,
                serverSide: false,
                ajax: {
                    url: "{{ route('admin.help-center.articles.data') }}",
                    data: { filter: activeTab }
                },
                columns: [
                    { data: 'title', name: 'title' },
                    { data: 'category', name: 'category' },
                    { data: 'read_time', name: 'read_time' },
                    { data: 'status', name: 'status' },
                    { data: 'engagement', name: 'engagement' },
                    { data: 'updated_at', name: 'updated_at' },
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        render: function (data, type, row) {
                            const payload = JSON.stringify(row.raw_payload).replace(/'/g, "&apos;");
                            return `
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-outline-info preview-article-btn" data-payload='${payload}' title="Preview">
                                        <i class="uil-eye"></i>
                                    </button>
                                    <button type="button" class="btn btn-outline-primary edit-article-btn" data-payload='${payload}' title="Edit">
                                        <i class="uil-edit"></i>
                                    </button>
                                    <button type="button" class="btn btn-outline-danger delete-article-btn" data-id="${row.id}" title="Delete">
                                        <i class="uil-trash-alt"></i>
                                    </button>
                                </div>`;
                        }
                    },
                ],
                pageLength: 25,
                scrollX: true
            });

            // Open Create Modal
            $('#btn-create-article').on('click', function () {
                $('#articleForm')[0].reset();
                $('#article-id').val('');
                $('#article-published').prop('checked', true);
                $('#article-popular').prop('checked', false);

                if (typeof CKEDITOR !== 'undefined' && CKEDITOR.instances['article-content']) {
                    CKEDITOR.instances['article-content'].setData('');
                }

                $('#articleModalTitle').text('Create Help Article');
                $('#articleFormModal').modal('show');
            });

            // Open Edit Modal
            $('#help-articles-datatable tbody').on('click', '.edit-article-btn', function () {
                const raw = $(this).data('payload');
                $('#article-id').val(raw.id);
                $('#article-category').val(raw.help_category_id);
                $('#article-title').val(raw.title);
                $('#article-subtitle').val(raw.subtitle);
                $('#article-read-time').val(raw.read_time_minutes);
                $('#article-popular').prop('checked', Boolean(raw.is_popular));
                $('#article-published').prop('checked', Boolean(raw.is_published));

                if (typeof CKEDITOR !== 'undefined' && CKEDITOR.instances['article-content']) {
                    CKEDITOR.instances['article-content'].setData(raw.content || '');
                } else {
                    $('#article-content').val(raw.content || '');
                }

                $('#articleModalTitle').text('Edit Help Article');
                $('#articleFormModal').modal('show');
            });

            // Open Preview Modal
            $('#help-articles-datatable tbody').on('click', '.preview-article-btn', function () {
                const raw = $(this).data('payload');
                $('#preview-category').text(raw.category_name);
                $('#preview-title').text(raw.title);
                $('#preview-meta').text(`Updated ${raw.updated_at} · ${raw.read_time_minutes} min read`);
                $('#preview-body').html(raw.content);
                $('#previewArticleModal').modal('show');
            });

            // Submit Create/Update Form
            $('#articleForm').on('submit', function (e) {
                e.preventDefault();

                // Sync CKEditor content back to the underlying textarea before serializing
                if (typeof CKEDITOR !== 'undefined' && CKEDITOR.instances['article-content']) {
                    CKEDITOR.instances['article-content'].updateElement();
                }

                const contentVal = $('#article-content').val().trim();
                if (!contentVal) {
                    alert('Please enter the article body content.');
                    return;
                }

                const btn = $('#saveArticleBtn');
                btn.prop('disabled', true).text('Saving...');

                $.ajax({
                    url: "{{ route('admin.help-center.articles.store') }}",
                    method: "POST",
                    data: $(this).serialize(),
                    success: function (res) {
                        $('#articleFormModal').modal('hide');
                        table.ajax.reload(null, false);
                    },
                    error: function (xhr) {
                        alert(xhr.responseJSON?.message || 'Failed to save article.');
                    },
                    complete: function () {
                        btn.prop('disabled', false).text('Save Article');
                    }
                });
            });

            // Delete Article
            $('#help-articles-datatable tbody').on('click', '.delete-article-btn', function () {
                if (!confirm('Are you sure you want to delete this article?')) return;
                const id = $(this).data('id');

                $.ajax({
                    url: `/admin/help-center/articles/${id}`,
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
