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
                            <a href="{{ route('admin.eligibility.settings') }}" class="btn btn-primary">
                                <i class="uil-cog me-1"></i> Eligibility Settings & Config
                            </a>
                        </div>
                    </div>

                    <!-- Status Filter Navigation Tabs -->
                    <div class="row mb-3">
                        <div class="col-12">
                            <ul class="nav nav-pills bg-white p-2 rounded shadow-sm border">
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'all' ? 'active bg-primary' : 'text-dark' }}"
                                       href="{{ route('admin.eligibility.index', ['status' => 'all']) }}">
                                        <i class="uil-list-ul me-1"></i> All Assessments ({{ $stats['total'] }})
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'eligible' ? 'active bg-success text-white fw-bold' : 'text-dark' }}"
                                       href="{{ route('admin.eligibility.index', ['status' => 'eligible']) }}">
                                        <i class="uil-check-circle me-1"></i> Eligible ({{ $stats['eligible'] }})
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'needs_review' ? 'active bg-warning text-dark' : 'text-dark' }}"
                                       href="{{ route('admin.eligibility.index', ['status' => 'needs_review']) }}">
                                        <i class="uil-clock me-1"></i> Needs Review ({{ $stats['needs_review'] }})
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link {{ $active_tab === 'ineligible' ? 'active bg-danger text-white' : 'text-dark' }}"
                                       href="{{ route('admin.eligibility.index', ['status' => 'ineligible']) }}">
                                        <i class="uil-times-circle me-1"></i> Ineligible ({{ $stats['ineligible'] }})
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- DataTable Card -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="eligibility-assessments-datatable" class="table table-hover dt-responsive nowrap w-100">
                                    <thead>
                                    <tr>
                                        <th>Reference</th>
                                        <th>Applicant</th>
                                        <th>Route (From ➔ To)</th>
                                        <th>Travel Purpose</th>
                                        <th>Fee Paid</th>
                                        <th>Score / Status</th>
                                        <th>Submitted At</th>
                                        <th>Actions</th>
                                    </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Inspect Answers Modal -->
                    <div class="modal fade" id="reviewAnswersModal" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <div class="modal-header bg-light">
                                    <h4 class="modal-title text-dark">Assessment Details & User Questionnaire Responses</h4>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <!-- Assessment Summary Block -->
                                    <div class="p-3 bg-light rounded border mb-3">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <p class="mb-1"><strong>Reference:</strong> <span id="modal-ref">-</span></p>
                                                <p class="mb-1"><strong>Applicant:</strong> <span id="modal-applicant">-</span></p>
                                                <p class="mb-0"><strong>Route:</strong> <span id="modal-route">-</span></p>
                                            </div>
                                            <div class="col-md-6">
                                                <p class="mb-1"><strong>Travel Purpose:</strong> <span id="modal-purpose">-</span></p>
                                                <p class="mb-1"><strong>Calculated Score:</strong> <span id="modal-score" class="fw-bold">-</span></p>
                                                <p class="mb-0"><strong>Fee Paid:</strong> <span id="modal-fee" class="text-success fw-bold">-</span></p>
                                            </div>
                                        </div>
                                    </div>

                                    <h6 class="fw-bold text-dark mb-2">
                                        <i class="uil-file-check-alt text-success me-1"></i> Submitted Questionnaire Responses (`user_answers`)
                                    </h6>
                                    <div id="modal-answers-container" class="vstack gap-2"></div>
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
            var table = $('#eligibility-assessments-datatable').DataTable({
                processing: true,
                serverSide: false,
                ajax: {
                    url: "{{ route('admin.eligibility.assessments.data') }}",
                    data: { status: activeTab }
                },
                columns: [
                    { data: 'reference', name: 'reference' },
                    { data: 'applicant', name: 'applicant' },
                    { data: 'route', name: 'route' },
                    { data: 'purpose', name: 'purpose' },
                    { data: 'fee', name: 'fee' },
                    { data: 'score', name: 'score' },
                    { data: 'created_at', name: 'created_at' },
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        render: function (data, type, row) {
                            const payload = JSON.stringify(row.raw_payload).replace(/'/g, "&apos;");
                            return `
                                <button type="button" class="btn btn-sm btn-outline-primary view-answers-btn" data-payload='${payload}'>
                                    <i class="uil-eye me-1"></i> View Answers
                                </button>`;
                        }
                    },
                ],
                pageLength: 25,
                scrollX: true,
                order: [[6, 'desc']]
            });

            // Inspect Answers Click Handler
            // Inspect Answers Click Handler
            $('#eligibility-assessments-datatable tbody').on('click', '.view-answers-btn', function() {
                const raw = $(this).data('payload');

                $('#modal-ref').text(raw.reference);
                $('#modal-applicant').text(`${raw.applicant_name} (${raw.applicant_email})`);
                $('#modal-route').text(`${raw.citizenship_country} ➔ ${raw.destination_country}`);
                $('#modal-purpose').text(`${raw.travel_purpose} (Date: ${raw.travel_date})`);
                $('#modal-score').text(`${raw.calculated_score}% (${raw.status.replace('_', ' ').toUpperCase()})`);
                $('#modal-fee').text(raw.fee_paid);

                // Render question text alongside answer
                let html = renderUserAnswers(raw.user_answers, raw.question_schema);
                $('#modal-answers-container').html(html);

                $('#reviewAnswersModal').modal('show');
            });

            // Helper to render user answers JSON cleanly
            // Helper to render user answers alongside the matching question text
            function renderUserAnswers(userAnswers, questionSchema) {
                if (!userAnswers || Object.keys(userAnswers).length === 0) {
                    return '<div class="alert alert-warning mb-0"><i class="uil-exclamation-triangle me-1"></i> No questionnaire answers recorded.</div>';
                }

                // Build lookup map from question_schema array
                let schemaMap = {};
                if (Array.isArray(questionSchema)) {
                    questionSchema.forEach(q => {
                        schemaMap[q.id] = q;
                    });
                }

                let html = '<div class="list-group shadow-sm border rounded">';

                Object.keys(userAnswers).forEach((key, index) => {
                    const userAnswer = userAnswers[key];
                    const matchedQuestion = schemaMap[key] || null;

                    const questionText = matchedQuestion ? matchedQuestion.question : `Question #${index + 1} (${key})`;
                    const correctAnswer = matchedQuestion ? matchedQuestion.correct_answer : null;
                    const isCritical = matchedQuestion ? matchedQuestion.is_critical : false;

                    // Determine badge color
                    let answerBadge = '';
                    if (correctAnswer) {
                        const isMatch = String(userAnswer).toLowerCase() === String(correctAnswer).toLowerCase();
                        answerBadge = isMatch
                            ? `<span class="badge bg-success-lighten text-success border border-success"><i class="uil-check me-1"></i> Matches Target (${correctAnswer})</span>`
                            : `<span class="badge bg-danger-lighten text-danger border border-danger"><i class="uil-times me-1"></i> Target Expected: ${correctAnswer}</span>`;
                    }

                    html += `
            <div class="list-group-item p-3">
                <div class="row align-items-center">
                    <!-- Left Side: Real Question -->
                    <div class="col-md-8">
                        <div class="d-flex align-items-start">
                            <span class="badge bg-primary me-2 mt-1">Q${index + 1}</span>
                            <div>
                                <h6 class="mb-1 text-dark fw-semibold">${questionText}</h6>
                                ${isCritical ? '<span class="badge bg-danger"><i class="uil-exclamation-octagon me-1"></i> Critical Question</span>' : ''}
                            </div>
                        </div>
                    </div>

                    <!-- Right Side: User's Selected Answer -->
                    <div class="col-md-4 text-md-end mt-2 mt-md-0">
                        <div class="d-inline-block text-start text-md-end">
                            <small class="text-muted d-block mb-1">User Selected:</small>
                            <span class="fs-15 fw-bold text-dark me-2">${userAnswer}</span>
                            ${answerBadge}
                        </div>
                    </div>
                </div>
            </div>`;
                });

                html += '</div>';
                return html;
            }
        });
    </script>
@endpush
