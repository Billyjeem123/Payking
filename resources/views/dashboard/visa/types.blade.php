@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Header -->
                    <div class="row mb-3 align-items-center">
                        <div class="col-md-6">
                            <h1 class="page-title text-dark">{{ $page_title ?? 'Visa Types & Pricing Settings' }}</h1>
                        </div>
                        <div class="col-md-6 text-end">
                            <button class="btn btn-primary px-3" id="add-visa-type-btn">
                                <i class="uil-plus-circle me-1"></i> Add Visa Country/Type
                            </button>
                        </div>
                    </div>

                    <!-- DataTable Card -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="visa-types-datatable" class="table table-hover dt-responsive nowrap w-100">
                                    <thead>
                                    <tr>
                                        <th>Country</th>
                                        <th>Visa Title</th>
                                        <th>Validity / Stay</th>
                                        <th>Pricing Options</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Add/Edit Visa Type Modal -->
                    <div class="modal fade" id="visaTypeModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <form id="visa-type-form">
                                    @csrf
                                    <input type="hidden" name="id" id="visa-type-id">

                                    <div class="modal-header bg-light">
                                        <h4 class="modal-title text-dark" id="modal-title">Configure Visa Type</h4>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>

                                    <div class="modal-body">
                                        <div class="row g-3">
                                            <div class="col-md-4">
                                                <label class="form-label fw-bold">Country Name</label>
                                                <input type="text" name="country_name" id="country_name" class="form-control" placeholder="e.g. United States" required>
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label fw-bold">Code</label>
                                                <input type="text" name="country_code" id="country_code" class="form-control" placeholder="US" maxlength="5" required>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fw-bold">Visa Title</label>
                                                <input type="text" name="visa_name" id="visa_name" class="form-control" placeholder="e.g. US Standard Visitor Visa" required>
                                            </div>

                                            <div class="col-md-4">
                                                <label class="form-label fw-bold">Validity Period</label>
                                                <input type="text" name="validity" id="validity" class="form-control" placeholder="e.g. 6 Months" required>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label fw-bold">Stay Per Entry</label>
                                                <input type="text" name="stay_per_entry" id="stay_per_entry" class="form-control" placeholder="e.g. 180 Days" required>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label fw-bold">Entry Type</label>
                                                <select name="entry_type" id="entry_type" class="form-select" required>
                                                    <option value="Multiple">Multiple Entry</option>
                                                    <option value="Single">Single Entry</option>
                                                </select>
                                            </div>

                                            <div class="col-md-12">
                                                <label class="form-label fw-bold">Required Documents (Comma Separated)</label>
                                                <input type="text" id="required_documents_input" class="form-control" placeholder="Valid passport, Passport photograph, Financial documents, Accommodation Information">
                                                <small class="text-muted">Separate items with commas. These items generate the dynamic checklist on the user's mobile app.</small>
                                            </div>

                                            <!-- Pricing Tiers Repeater -->
                                            <div class="col-md-12">
                                                <hr class="my-2">
                                                <div class="d-flex justify-content-between align-items-center mb-2">
                                                    <h6 class="fw-bold m-0 text-dark">Pricing Tiers & Speed Options</h6>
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
                                        <button type="submit" class="btn btn-primary px-4" id="save-visa-btn">Save Configuration</button>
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
            var table = $('#visa-types-datatable').DataTable({
                processing: true,
                serverSide: true,
                ajax: "{{ route('admin.visa.types.data') }}",
                columns: [
                    { data: 'country', name: 'country' },
                    { data: 'visa_name', name: 'visa_name' },
                    { data: 'validity_info', name: 'validity_info' },
                    { data: 'tiers_count', name: 'tiers_count' },
                    { data: 'is_active', name: 'is_active' },
                    { data: 'actions', orderable: false, searchable: false },
                ],
                pageLength: 25,
                scrollX: true,
            });

            // 2. Render Pricing Tier Row Helper Function
            function renderTierRow(tierName = '', amount = '', time = '') {
                const index = $('#pricing-tiers-wrapper .tier-row').length;
                const html = `
                    <div class="row g-2 mb-2 tier-row align-items-center">
                        <div class="col-md-4">
                            <input type="text" name="pricing_tiers[${index}][tier_name]" class="form-control" placeholder="Tier Name (e.g. Standard)" value="${tierName}" required>
                        </div>
                        <div class="col-md-4">
                            <input type="number" step="0.01" name="pricing_tiers[${index}][amount]" class="form-control" placeholder="Amount (₦)" value="${amount}" required>
                        </div>
                        <div class="col-md-3">
                            <input type="text" name="pricing_tiers[${index}][processing_time]" class="form-control" placeholder="Time (e.g. 10-15 Days)" value="${time}" required>
                        </div>
                        <div class="col-md-1 text-center">
                            <button type="button" class="btn btn-sm btn-outline-danger remove-tier-btn"><i class="uil-trash-alt"></i></button>
                        </div>
                    </div>`;
                $('#pricing-tiers-wrapper').append(html);
            }

            // 3. Dynamic Repeater Events
            $('#add-tier-btn').on('click', function() {
                renderTierRow();
            });

            $(document).on('click', '.remove-tier-btn', function() {
                if ($('#pricing-tiers-wrapper .tier-row').length > 1) {
                    $(this).closest('.tier-row').remove();
                } else {
                    alert('At least one pricing tier is required.');
                }
            });

            // 4. Open Create Modal
            $('#add-visa-type-btn').on('click', function() {
                $('#visa-type-form')[0].reset();
                $('#visa-type-id').val('');
                $('#modal-title').text('Configure New Visa Type');
                $('#pricing-tiers-wrapper').empty();
                $('#required_documents_input').val('');

                // Add default standard tier
                renderTierRow('Standard', '150000', '10 - 15 Days');
                $('#visaTypeModal').modal('show');
            });

            // 5. Open Edit Modal & Populate Form Data
            $('#visa-types-datatable tbody').on('click', '.edit-visa-type', function() {
                const button = $(this);
                const payload = button.data('payload');

                $('#visa-type-id').val(payload.id);
                $('#country_name').val(payload.country_name);
                $('#country_code').val(payload.country_code);
                $('#visa_name').val(payload.visa_name);
                $('#validity').val(payload.validity);
                $('#stay_per_entry').val(payload.stay_per_entry);
                $('#entry_type').val(payload.entry_type);
                $('#is_active').val(payload.is_active ? '1' : '0');
                $('#modal-title').text(`Edit ${payload.country_name} (${payload.visa_name})`);

                // Convert required documents array back to comma-separated text
                if (Array.isArray(payload.required_documents)) {
                    $('#required_documents_input').val(payload.required_documents.join(', '));
                } else {
                    $('#required_documents_input').val('');
                }

                // Populate Pricing Tiers
                $('#pricing-tiers-wrapper').empty();
                if (payload.pricing_tiers && payload.pricing_tiers.length > 0) {
                    payload.pricing_tiers.forEach(tier => {
                        renderTierRow(tier.tier_name, tier.amount, tier.processing_time);
                    });
                } else {
                    renderTierRow('Standard', '150000', '10 - 15 Days');
                }

                $('#visaTypeModal').modal('show');
            });

            // 6. Form Submission (AJAX)
            $('#visa-type-form').on('submit', function(e) {
                e.preventDefault();

                let formData = $(this).serializeArray();

                // Format document input string into array
                const rawDocs = $('#required_documents_input').val().split(',').map(d => d.trim()).filter(d => d.length > 0);
                rawDocs.forEach(doc => {
                    formData.push({ name: 'required_documents[]', value: doc });
                });

                $('#save-visa-btn').prop('disabled', true).html('<i class="uil-spinner-alt fa-spin me-1"></i> Saving...');

                $.ajax({
                    url: "{{ route('admin.visa.types.store') }}",
                    type: 'POST',
                    data: formData,
                    success: function(res) {
                        $('#save-visa-btn').prop('disabled', false).text('Save Configuration');
                        $('#visaTypeModal').modal('hide');
                        table.draw();
                    },
                    error: function(err) {
                        $('#save-visa-btn').prop('disabled', false).text('Save Configuration');
                        alert(err.responseJSON?.message || 'Error saving visa configuration');
                    }
                });
            });
        });
    </script>
@endpush
