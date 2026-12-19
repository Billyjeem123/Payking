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

                    <!-- UNIVERSAL QUESTIONNAIRE BUILDER CARD -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-light">
                            <h5 class="fw-bold text-dark m-0"><i class="uil-check-square text-primary me-1"></i> Universal Eligibility Questionnaire Engine</h5>
                        </div>
                        <div class="card-body">
                            <form id="eligibility-scoring-form">
                                @csrf
                                <div class="row g-3">
                                    <div class="col-md-8">
                                        <label class="form-label fw-bold">Assessment Title / Heading <span class="text-danger">*</span></label>
                                        <input type="text" name="title" id="template_title" class="form-control" placeholder="e.g. Visa Eligibility Assessment" required>
                                    </div>

                                    <div class="col-md-4">
                                        <label class="form-label fw-bold">Passing Score Threshold (%) <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <input type="number" name="pass_score_percentage" id="pass_score_percentage" class="form-control" value="70" min="1" max="100" required>
                                            <span class="input-group-text">%</span>
                                        </div>
                                    </div>

                                    <div class="col-md-12">
                                        <label class="form-label fw-bold">Description / Instructions</label>
                                        <textarea name="description" id="template_description" class="form-control" rows="2" placeholder="Instructions visible to applicants..."></textarea>
                                    </div>

                                    <!-- GRADED QUESTION REPEATER -->
                                    <div class="col-md-12">
                                        <hr class="my-3">
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <h6 class="fw-bold text-dark m-0"><i class="uil-list-ui-alt text-primary me-1"></i> Question Schema Builder</h6>
                                            <button type="button" class="btn btn-sm btn-outline-primary" id="add-question-btn">
                                                <i class="uil-plus-circle me-1"></i> Add Question
                                            </button>
                                        </div>
                                        <div id="questions-repeater-container" class="vstack gap-3"></div>
                                    </div>

                                    <div class="col-md-12 text-end mt-4">
                                        <button type="submit" class="btn btn-primary px-4" id="save-questionnaire-btn">
                                            Save / Update Schema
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
            let questionIdx = 0;

            function addQuestionRow(data = null) {
                const qId = questionIdx++;
                const qText = data ? data.question : '';
                const qPoints = data ? data.points : 30;
                const isCritical = (data && data.is_critical) ? 'checked' : '';
                const correctAnswer = data ? data.correct_answer : '';

                const html = `
                    <div class="card border p-3 bg-light question-row" id="q-row-${qId}">
                        <div class="row g-2 align-items-start">
                            <input type="hidden" name="questions[${qId}][id]" value="q_${qId}">

                            <div class="col-md-6">
                                <label class="small fw-bold text-muted">QUESTION</label>
                                <input type="text" name="questions[${qId}][question]" class="form-control" value="${qText}" placeholder="e.g. What is your primary purpose of travel?" required>
                            </div>

                            <div class="col-md-3">
                                <label class="small fw-bold text-muted">CORRECT ANSWER</label>
                                <select name="questions[${qId}][correct_answer]" class="form-select correct-answer-select" id="correct-ans-${qId}" required>
                                    <option value="">-- Select Correct Option --</option>
                                </select>
                            </div>

                            <div class="col-md-2">
                                <label class="small fw-bold text-muted">POINTS</label>
                                <input type="number" name="questions[${qId}][points]" class="form-control" value="${qPoints}" min="0" required>
                            </div>

                            <div class="col-md-1 text-center">
                                <label class="small fw-bold text-muted d-block">CRITICAL?</label>
                                <input type="checkbox" name="questions[${qId}][is_critical]" value="1" class="form-check-input mt-2" ${isCritical}>
                            </div>

                            <!-- OPTIONS REPEATER -->
                            <div class="col-md-12 mt-3 pt-2 border-top">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="small fw-bold text-secondary"><i class="uil-bars me-1"></i> OPTIONS (Select radio to set Correct Answer)</span>
                                    <button type="button" class="btn btn-xs btn-outline-secondary add-option-btn" data-qid="${qId}">
                                        <i class="uil-plus me-1"></i> Add Option
                                    </button>
                                </div>
                                <div class="options-container vstack gap-2" id="options-container-${qId}"></div>
                            </div>

                            <div class="col-md-12 text-end mt-2">
                                <button type="button" class="btn btn-outline-danger btn-sm remove-q-btn" data-id="${qId}">
                                    <i class="uil-trash-alt me-1"></i> Delete Question
                                </button>
                            </div>
                        </div>
                    </div>`;

                $('#questions-repeater-container').append(html);

                if (data && data.options && data.options.length > 0) {
                    data.options.forEach(opt => addOptionRow(qId, opt, correctAnswer));
                } else {
                    addOptionRow(qId, '', correctAnswer);
                }
            }

            function addOptionRow(qId, value = '', selectedAnswer = '') {
                const container = $(`#options-container-${qId}`);
                const isChecked = (value && value === selectedAnswer) ? 'checked' : '';

                const optHtml = `
        <div class="input-group input-group-sm option-row">
            <div class="input-group-text bg-white">
                <input type="radio" class="form-check-input mt-0 correct-radio" name="radio_correct_${qId}" data-qid="${qId}" ${isChecked} title="Set as correct answer">
            </div>
            <input type="text" name="questions[${qId}][options][]" class="form-control option-input" data-qid="${qId}" value="${value}" placeholder="Option text (leave blank or delete all options for free-text input)">
            <button type="button" class="btn btn-outline-danger remove-opt-btn"><i class="uil-times"></i></button>
        </div>`;

                container.append(optHtml);
                syncCorrectAnswerOptions(qId, selectedAnswer);
            }

            function syncCorrectAnswerOptions(qId, selectedVal = null) {
                const select = $(`#correct-ans-${qId}`);
                let currentVal = selectedVal || select.val();

                select.empty();

                const hasOptions = $(`#options-container-${qId} .option-input`).length > 0;

                if (!hasOptions) {
                    select.append('<option value="">-- Free Text Input (No Correct Answer) --</option>');
                    select.prop('disabled', true);
                    return;
                }

                select.prop('disabled', false);
                select.append('<option value="">-- Select Correct Option --</option>');

                $(`#options-container-${qId} .option-input`).each(function () {
                    const val = $(this).val().trim();
                    if (val !== '') {
                        const isSelected = (val === currentVal) ? 'selected' : '';
                        select.append(`<option value="${val}" ${isSelected}>${val}</option>`);

                        if (isSelected) {
                            $(this).closest('.option-row').find('.correct-radio').prop('checked', true);
                        }
                    }
                });
            }

            // Listeners
            $(document).on('change', '.correct-radio', function () {
                const qId = $(this).data('qid');
                const selectedVal = $(this).closest('.option-row').find('.option-input').val().trim();
                $(`#correct-ans-${qId}`).val(selectedVal);
            });

            $(document).on('input', '.option-input', function () {
                syncCorrectAnswerOptions($(this).data('qid'));
            });

            $(document).on('click', '.add-option-btn', function () {
                addOptionRow($(this).data('qid'));
            });

            $(document).on('click', '.remove-opt-btn', function () {
                const container = $(this).closest('.options-container');
                const qId = container.attr('id').replace('options-container-', '');
                $(this).closest('.option-row').remove();
                syncCorrectAnswerOptions(qId);
            });

            $(document).on('click', '.remove-q-btn', function () {
                $(`#q-row-${$(this).data('id')}`).remove();
            });

            $('#add-question-btn').on('click', function () {
                addQuestionRow();
            });

            // Load Existing Data
            function loadUniversalQuestionnaire() {
                $.get("{{ route('admin.eligibility.questions.fetch') }}", function (res) {
                    $('#questions-repeater-container').empty();
                    questionIdx = 0;

                    if (res.status && res.data) {
                        $('#template_title').val(res.data.title);
                        $('#pass_score_percentage').val(res.data.pass_score_percentage);
                        $('#template_description').val(res.data.description);

                        if (res.data.questions_schema && res.data.questions_schema.length > 0) {
                            res.data.questions_schema.forEach(q => addQuestionRow(q));
                        } else {
                            addQuestionRow();
                        }
                    } else {
                        addQuestionRow();
                    }
                });
            }

            loadUniversalQuestionnaire();

            // Submit Form
            $('#eligibility-scoring-form').on('submit', function (e) {
                e.preventDefault();

                let missingAns = false;
                $('.correct-answer-select').each(function () {
                    if (!$(this).val()) {
                        missingAns = true;
                    }
                });

                if (missingAns) {
                    alert('Please ensure every question has a valid options list and a correct answer selected.');
                    return;
                }

                $('#save-questionnaire-btn').prop('disabled', true).text('Saving Schema...');

                $.ajax({
                    url: "{{ route('admin.eligibility.questions.store') }}",
                    type: 'POST',
                    data: $(this).serialize(),
                    success: function (res) {
                        $('#save-questionnaire-btn').prop('disabled', false).text('Save / Update Schema');
                        alert(res.message);
                    },
                    error: function () {
                        $('#save-questionnaire-btn').prop('disabled', false).text('Save / Update Schema');
                        alert('Failed to save questionnaire schema.');
                    }
                });
            });
        });
    </script>
@endpush
