@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-3 align-items-center">
                        <div class="col-md-6">
                            <h1 class="page-title text-dark">{{ $page_title }}</h1>
                        </div>
                    </div>

                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <form id="global-request-form">
                                @csrf

                                <div class="row g-3">
                                    <!-- 1. Select Service Module -->
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold">1. Select Service / Feature Module</label>
                                        <select name="module_type" id="select-service-module" class="form-select" required>
                                            <option value="">-- Choose Module --</option>
                                            @foreach($modules as $key =>$label)
                                                <option value="{{ $key }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <!-- 2. Select Target Application -->
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold">2. Select Application File</label>
                                        <select id="select-application-file" class="form-select" required disabled>
                                            <option value="">-- Select Service Module First --</option>
                                        </select>
                                        <!-- Hidden Polymorphic Inputs -->
                                        <input type="hidden" name="requestable_type" id="input-requestable-type">
                                        <input type="hidden" name="requestable_id" id="input-requestable-id">
                                        <input type="hidden" name="user_id" id="input-user-id">
                                    </div>

                                    <div class="col-md-12">
                                        <label class="form-label fw-bold">Request Title / Topic</label>
                                        <input type="text" name="title" class="form-control" placeholder="e.g. Additional Passport Verification & Financial Documents" required>
                                    </div>

                                    <div class="col-md-12">
                                        <label class="form-label fw-bold">Instructions to Applicant</label>
                                        <textarea name="description" class="form-control" rows="2" placeholder="Explain what the applicant needs to do or provide..."></textarea>
                                    </div>

                                    <!-- Dynamic Form Builder Repeater -->
                                    <div class="col-md-12">
                                        <hr class="my-3">
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <h5 class="fw-bold text-dark m-0"><i class="uil-layer-group text-primary me-1"></i> Dynamic Form Builder</h5>
                                            <button type="button" class="btn btn-sm btn-outline-primary" id="add-field-btn">
                                                <i class="uil-plus-circle me-1"></i> Add Dynamic Field
                                            </button>
                                        </div>

                                        <div id="fields-repeater-container" class="vstack gap-3"></div>
                                    </div>

                                    <div class="col-md-12 text-end mt-4">
                                        <button type="submit" class="btn btn-primary px-4" id="submit-request-btn">
                                            <i class="uil-message me-1"></i> Send Action Request
                                        </button>
                                    </div>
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
    <script>
        $(document).ready(function () {
            let fieldIndex = 0;
            let applicationsCache = [];

            // 1. Fetch Applications for Passport or Visa
            $('#select-service-module').on('change', function() {
                const module = $(this).val();
                const $appSelect =$('#select-application-file');

                if (!module) {
                    $appSelect.html('<option value="">-- Select Service Module First --</option>').prop('disabled', true);
                    return;
                }

                $appSelect.prop('disabled', true).html('<option value="">Loading applications...</option>');

                $.get("{{ route('admin.global-requests.applications') }}", { module: module }, function(res) {
                    applicationsCache = res.data;
                    let options = '<option value="">-- Select Application / File --</option>';

                    res.data.forEach((app, idx) => {
                        options += `<option value="${idx}">${app.display_text}</option>`;
                    });

                    $appSelect.html(options).prop('disabled', false);
                });
            });

            // 2. Application Selected -> Populate Hidden Morphic Data
            $('#select-application-file').on('change', function() {
                const idx = $(this).val();
                if (idx !== "") {
                    const selected = applicationsCache[idx];
                    $('#input-requestable-type').val(selected.model_type);
                    $('#input-requestable-id').val(selected.id);
                    $('#input-user-id').val(selected.user_id);
                } else {
                    $('#input-requestable-type').val('');
                    $('#input-requestable-id').val('');
                    $('#input-user-id').val('');
                }
            });

            // 3. Dynamic Field Repeater Row
            function addFieldRow() {
                const rowId = fieldIndex++;
                const html = `
                    <div class="card border p-3 bg-light field-row" id="field-row-${rowId}">
                        <div class="row g-2 align-items-center">
                            <div class="col-md-3">
                                <label class="small fw-bold text-muted">FIELD TYPE</label>
                                <select name="fields[${rowId}][type]" class="form-select field-type-select" data-row="${rowId}" required>
                                    <option value="text">Short Text Input</option>
                                    <option value="textarea">Paragraph Textarea</option>
                                    <option value="file">Document / File Upload</option>
                                    <option value="boolean">Boolean Choice (Yes / No)</option>
                                    <option value="select">Dropdown Choice</option>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="small fw-bold text-muted">FIELD LABEL / QUESTION</label>
                                <input type="text" name="fields[${rowId}][label]" class="form-control" placeholder="e.g. Upload Clear Passport Photo" required>
                            </div>

                            <div class="col-md-3" id="options-container-${rowId}" style="display:none;">
                                <label class="small fw-bold text-muted">DROPDOWN OPTIONS (Comma Separated)</label>
                                <input type="text" name="fields[${rowId}][options_str]" class="form-control" placeholder="Option A, Option B, Option C">
                            </div>

                            <div class="col-md-1 text-center">
                                <label class="small fw-bold text-muted d-block">REQUIRED</label>
                                <input type="checkbox" name="fields[${rowId}][required]" value="1" checked class="form-check-input mt-2">
                            </div>

                            <div class="col-md-1 text-end">
                                <label class="small fw-bold text-muted d-block">&nbsp;</label>
                                <button type="button" class="btn btn-outline-danger btn-sm remove-field-btn" data-row="${rowId}">
                                    <i class="uil-trash-alt"></i>
                                </button>
                            </div>
                        </div>
                    </div>`;

                $('#fields-repeater-container').append(html);
            }

            addFieldRow(); // Default initial field row

            $('#add-field-btn').on('click', addFieldRow);

            $(document).on('change', '.field-type-select', function() {
                const rowId = $(this).data('row');
                if ($(this).val() === 'select') {$(`#options-container-${rowId}`).show();
                } else {
                    $(`#options-container-${rowId}`).hide();
                }
            });

            $(document).on('click', '.remove-field-btn', function() {
                const rowId = $(this).data('row');$(`#field-row-${rowId}`).remove();
            });

            // 4. Submit Action Request Form
            $('#global-request-form').on('submit', function(e) {
                e.preventDefault();
                $('#submit-request-btn').prop('disabled', true).text('Sending Request...');

                $.ajax({
                    url: "{{ route('admin.global-requests.store') }}",
                    type: 'POST',
                    data: $(this).serialize(),
                    success: function(res) {
                        alert(res.message);
                        window.location.reload();
                    },
                    error: function() {
                        $('#submit-request-btn').prop('disabled', false).text('Send Action Request');
                        alert('Failed to send dynamic action request.');
                    }
                });
            });
        });
    </script>
@endpush
