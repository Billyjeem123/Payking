@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Header -->
                    <div class="row mb-3 align-items-center">
                        <div class="col-md-6">
                            <h1 class="page-title text-dark">{{ $page_title ?? 'Passport Services & Rate Settings' }}</h1>
                        </div>
                        <div class="col-md-6 text-end">
                            <button class="btn btn-primary px-3" id="add-passport-type-btn">
                                <i class="uil-plus-circle me-1"></i> Add Passport Service Config
                            </button>
                        </div>
                    </div>

                    <!-- DataTable Card -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="passport-types-datatable" class="table table-hover dt-responsive nowrap w-100">
                                    <thead>
                                    <tr>
                                        <th>Country</th>
                                        <th>Service Category</th>
                                        <th>Passport Type</th>
                                        <th>Pricing & Speed Tiers</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Add/Edit Passport Service Modal -->
                    <div class="modal fade" id="passportTypeModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <form id="passport-type-form">
                                    @csrf
                                    <input type="hidden" name="id" id="passport-type-id">

                                    <div class="modal-header bg-light">
                                        <h4 class="modal-title text-dark" id="modal-title">Configure Passport Service</h4>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>

                                    <div class="modal-body">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label fw-bold">Service Category</label>
                                                <select name="service_category" id="service_category" class="form-select" required>
                                                    <option value="Apply For New Passport">Apply For New Passport</option>
                                                    <option value="Renew Passport">Renew Passport</option>
                                                    <option value="Second Citizenship / Passport">Apply For Another Country's Passport (CBI)</option>
                                                </select>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label fw-bold">Country Name</label>
                                                <input type="text" name="country_name" id="country_name" class="form-control" placeholder="e.g. Nigeria" required>
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label fw-bold">Code</label>
                                                <input type="text" name="country_code" id="country_code" class="form-control" placeholder="NG" maxlength="5" required>
                                            </div>

                                            <div class="col-md-6">
                                                <label class="form-label fw-bold">Passport Type Title</label>
                                                <input type="text" name="passport_type" id="passport_type" class="form-control" placeholder="e.g. Standard Passport" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fw-bold">Page Booklet Options (Comma Separated)</label>
                                                <input type="text" id="page_options_input" class="form-control" placeholder="32 Page, 64 Page">
                                            </div>

                                            <!-- Second Citizenship Specific Fields -->
                                            <div class="col-md-6 second-citizenship-field">
                                                <label class="form-label fw-bold">Target Regions (Comma Separated)</label>
                                                <input type="text" id="target_regions_input" class="form-control" placeholder="United States, Caribbean, Europe">
                                            </div>
                                            <div class="col-md-6 second-citizenship-field">
                                                <label class="form-label fw-bold">Investment Brackets (Comma Separated)</label>
                                                <input type="text" id="investment_brackets_input" class="form-control" placeholder="Under $100k, $100k-$250k, $250k+">
                                            </div>

                                            <div class="col-md-12">
                                                <label class="form-label fw-bold">Required Documents Upload Checklist (Comma Separated)</label>
                                                <input type="text" id="required_documents_input" class="form-control" placeholder="Passport Page, Birth Certificate, Bank Statement">
                                            </div>

                                            <!-- Screening Questions Repeater Section -->
                                            <div class="col-md-12 second-citizenship-field">
                                                <hr class="my-2">
                                                <div class="d-flex justify-content-between align-items-center mb-2">
                                                    <div>
                                                        <h6 class="fw-bold m-0 text-dark">Screening / Eligibility Questions (Screen 6)</h6>
                                                        <small class="text-muted">Dynamic yes/no questions shown during eligibility assessment.</small>
                                                    </div>
                                                    <button type="button" class="btn btn-sm btn-outline-info" id="add-question-btn">
                                                        <i class="uil-plus"></i> Add Question
                                                    </button>
                                                </div>
                                                <div id="questions-wrapper"></div>
                                            </div>

                                            <!-- Pricing Tiers Repeater Section -->
                                            <div class="col-md-12">
                                                <hr class="my-2">
                                                <div class="d-flex justify-content-between align-items-center mb-2">
                                                    <h6 class="fw-bold m-0 text-dark">Processing Fees & Speed Tiers</h6>
                                                    <button type="button" class="btn btn-sm btn-outline-success" id="add-tier-btn">
                                                        <i class="uil-plus"></i> Add Tier
                                                    </button>
                                                </div>
                                                <div id="pricing-tiers-wrapper"></div>
                                            </div>

                                            <div class="col-md-12">
                                                <label class="form-label fw-bold">Status</label>
                                                <select name="is_active" id="is_active" class="form-select">
                                                    <option value="1">Active (Visible on Mobile App)</option>
                                                    <option value="0">Disabled / Draft</option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                        <button type="submit" class="btn btn-primary px-4" id="save-passport-btn">Save Configuration</button>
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
            var table = $('#passport-types-datatable').DataTable({
                processing: true,
                serverSide: false,
                ajax: "{{ route('admin.passport.types.data') }}",
                columns: [
                    { data: 'country', name: 'country' },
                    { data: 'service_category', name: 'service_category' },
                    { data: 'passport_type', name: 'passport_type' },
                    { data: 'pricing_tiers', name: 'pricing_tiers' },
                    { data: 'is_active', name: 'is_active' },
                    { data: 'actions', orderable: false, searchable: false },
                ],
                pageLength: 25,
                scrollX: true,
            });

            // 2. Helper to Render Question Repeater Row
            function renderQuestionRow(questionText = '', rejectIf = '0') {
                const index = $('#questions-wrapper .question-row').length;
                const html = `
                    <div class="row g-2 mb-2 question-row align-items-center border-bottom pb-2">
                        <div class="col-md-8">
                            <input type="text" name="eligibility_questions[${index}][question_text]" class="form-control" placeholder="Question text (e.g. Have you ever been convicted of a serious crime?)" value="${questionText}" required>
                        </div>
                        <div class="col-md-3">
                            <select name="eligibility_questions[${index}][reject_if]" class="form-select">
                                <option value="1" ${rejectIf == '1' ? 'selected' : ''}>Flag if answer is YES</option>
                                <option value="0" ${rejectIf == '0' ? 'selected' : ''}>Info only (No flag)</option>
                            </select>
                        </div>
                        <div class="col-md-1 text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger remove-question-btn"><i class="uil-trash-alt"></i></button>
                        </div>
                    </div>`;
                $('#questions-wrapper').append(html);
            }

            // 3. Helper to Render Pricing Tier Repeater Row
            function renderTierRow(tierName = '', renewalFee = '', processingFee = '', time = '') {
                const index = $('#pricing-tiers-wrapper .tier-row').length;
                const html = `
                    <div class="row g-2 mb-2 tier-row align-items-center">
                        <div class="col-md-3">
                            <input type="text" name="pricing_tiers[${index}][tier_name]" class="form-control" placeholder="Tier Name" value="${tierName}" required>
                        </div>
                        <div class="col-md-3">
                            <input type="number" step="0.01" name="pricing_tiers[${index}][renewal_fee]" class="form-control" placeholder="Govt Fee (₦)" value="${renewalFee}" required>
                        </div>
                        <div class="col-md-3">
                            <input type="number" step="0.01" name="pricing_tiers[${index}][processing_fee]" class="form-control" placeholder="Process Fee (₦)" value="${processingFee}" required>
                        </div>
                        <div class="col-md-2">
                            <input type="text" name="pricing_tiers[${index}][processing_time]" class="form-control" placeholder="Time (e.g. 7-10 Days)" value="${time}" required>
                        </div>
                        <div class="col-md-1 text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger remove-tier-btn"><i class="uil-trash-alt"></i></button>
                        </div>
                    </div>`;
                $('#pricing-tiers-wrapper').append(html);
            }

            // Toggle Citizenship Specific Fields
            function toggleServiceFields() {
                const selectedCat = $('#service_category').val();
                if (selectedCat === "Second Citizenship / Passport") {
                    $('.second-citizenship-field').show();
                } else {
                    $('.second-citizenship-field').hide();
                }
            }

            $('#service_category').on('change', toggleServiceFields);

            // Repeater Click Events
            $('#add-question-btn').on('click', () => renderQuestionRow());
            $('#add-tier-btn').on('click', () => renderTierRow());

            $(document).on('click', '.remove-question-btn', function() {$(this).closest('.question-row').remove();
            });

            $(document).on('click', '.remove-tier-btn', function() {
                if ($('#pricing-tiers-wrapper .tier-row').length > 1) {
                    $(this).closest('.tier-row').remove();
                } else {
                    alert('At least one pricing tier is required.');
                }
            });

            // Open Create Modal
            $('#add-passport-type-btn').on('click', function() {
                $('#passport-type-form')[0].reset();
                $('#passport-type-id').val('');
                $('#modal-title').text('Configure New Passport Service');
                $('#pricing-tiers-wrapper').empty();
                $('#questions-wrapper').empty();

                toggleServiceFields();

                renderTierRow('Standard (32 Page)', '25000', '25000', '10 - 15 Days');
                renderQuestionRow('Have you ever been convicted of a serious criminal offence?', '1');
                renderQuestionRow('Are you currently subject to international sanctions?', '1');
                renderQuestionRow('Do you currently hold a valid passport?', '0');

                $('#passportTypeModal').modal('show');
            });

            // Edit Modal Handler
            $('#passport-types-datatable tbody').on('click', '.edit-passport-type', function() {
                const payload = $(this).data('payload');

                $('#passport-type-id').val(payload.id);
                $('#service_category').val(payload.service_category);
                $('#country_name').val(payload.country_name);
                $('#country_code').val(payload.country_code);
                $('#passport_type').val(payload.passport_type);
                $('#is_active').val(payload.is_active ? '1' : '0');
                $('#modal-title').text(`Edit ${payload.service_category} (${payload.country_name})`);

                toggleServiceFields();

                if (Array.isArray(payload.page_options)) $('#page_options_input').val(payload.page_options.join(', '));
                if (Array.isArray(payload.target_regions)) $('#target_regions_input').val(payload.target_regions.join(', '));
                if (Array.isArray(payload.investment_brackets)) $('#investment_brackets_input').val(payload.investment_brackets.join(', '));
                if (Array.isArray(payload.required_documents)) $('#required_documents_input').val(payload.required_documents.join(', '));

                // Populate Screening Questions Repeater
                $('#questions-wrapper').empty();
                if (payload.eligibility_questions && payload.eligibility_questions.length > 0) {
                    payload.eligibility_questions.forEach(q => {
                        renderQuestionRow(q.question_text, q.reject_if ? '1' : '0');
                    });
                }

                // Populate Pricing Tiers Repeater
                $('#pricing-tiers-wrapper').empty();
                if (payload.pricing_tiers && payload.pricing_tiers.length > 0) {
                    payload.pricing_tiers.forEach(tier => {
                        renderTierRow(tier.tier_name, tier.renewal_fee, tier.processing_fee, tier.processing_time);
                    });
                }

                $('#passportTypeModal').modal('show');
            });

            // Submit Form Handler
            $('#passport-type-form').on('submit', function(e) {
                e.preventDefault();

                let formData = $(this).serializeArray();

                // Explicitly pass comma-separated inputs from text fields
                formData.push({ name: 'page_options', value: $('#page_options_input').val() });
                formData.push({ name: 'target_regions', value: $('#target_regions_input').val() });
                formData.push({ name: 'investment_brackets', value: $('#investment_brackets_input').val() });
                formData.push({ name: 'required_documents', value: $('#required_documents_input').val() });

                $('#save-passport-btn').prop('disabled', true).html('<i class="uil-spinner-alt fa-spin me-1"></i> Saving...');

                $.ajax({
                    url: "{{ route('admin.passport.types.store') }}",
                    type: 'POST',
                    data: formData,
                    success: function(res) {
                        $('#save-passport-btn').prop('disabled', false).text('Save Configuration');
                        $('#passportTypeModal').modal('hide');
                        table.ajax.reload();
                        alert(res.message);
                    },
                    error: function(err) {
                        $('#save-passport-btn').prop('disabled', false).text('Save Configuration');
                        alert(err.responseJSON?.message || 'Error saving passport configuration');
                    }
                });
            });
        });
    </script>
@endpush
