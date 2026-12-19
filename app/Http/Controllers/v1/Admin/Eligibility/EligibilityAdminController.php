<?php

namespace App\Http\Controllers\v1\Admin\Eligibility;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\EligibilityAssessment;
use App\Models\EligibilityQuestion;
use App\Models\EligibilitySetting;
use App\Services\UploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class EligibilityAdminController extends Controller
{
    /**
     * Eligibility Records Dashboard View
     */
    public function index(Request $request)
    {
        $activeTab = $request->get('status', 'all');

        $stats = [
            'total'        => EligibilityAssessment::count(),
            'eligible'     => EligibilityAssessment::where('status', 'eligible')->count(),
            'needs_review' => EligibilityAssessment::where('status', 'needs_review')->count(),
            'ineligible'   => EligibilityAssessment::where('status', 'ineligible')->count(),
        ];

        return view('dashboard.eligibility.index', [
            'page_title' => 'Eligibility Assessment Records',
            'active_tab' => $activeTab,
            'stats'      => $stats,
        ]);
    }


    public function assessmentsData(Request $request): JsonResponse
    {
        $status = $request->get('status', 'all');

        $query = EligibilityAssessment::with([
            'user',
            'citizenshipCountry',
            'destinationCountry'
        ])->latest();

        if (in_array($status, ['eligible', 'needs_review', 'ineligible'])) {
            $query->where('status', $status);
        }

        $assessments = $query->get();

        // Fetch all active question templates mapped by destination country ID or default
        $questionsTemplates = EligibilityQuestion::where('is_active', true)->get();

        $formatted = $assessments->map(function ($item) use ($questionsTemplates) {
            $badgeClass = match($item->status) {
                'eligible'     => 'bg-success',
                'needs_review' => 'bg-warning text-dark',
                'ineligible'   => 'bg-danger',
                default        => 'bg-secondary'
            };

            // Find matching questionnaire schema for this destination country (or fallback template)
            $matchedTemplate = $questionsTemplates->firstWhere('destination_country_id', $item->destination_country_id)
                ?? $questionsTemplates->firstWhere('destination_country_id', null);

            $questionSchema = $matchedTemplate ? $matchedTemplate->questions_schema : [];

            return [
                'id'          => $item->id,
                'reference'   => '<code>' . e($item->reference) . '</code>',
                'applicant'   => '<strong>' . e($item->user->name ?? 'User #' . $item->user_id) . '</strong><br><small class="text-muted">' . e($item->user->email ?? '') . '</small>',
                'route'       => e($item->citizenshipCountry->name ?? 'N/A') . ' ➔ ' . e($item->destinationCountry->name ?? 'N/A'),
                'purpose'     => e($item->travel_purpose) . '<br><small class="text-muted">Travel: ' . \Carbon\Carbon::parse($item->travel_date)->format('Y-m-d') . '</small>',
                'fee'         => '₦' . number_format($item->fee_paid, 2),
                'score'       => '<span class="badge ' . $badgeClass . '">' . $item->calculated_score . '% (' . strtoupper(str_replace('_', ' ', $item->status)) . ')</span>',
                'created_at'  => $item->created_at ? $item->created_at->format('Y-m-d H:i') : 'N/A',
                'raw_payload' => [
                    'id'                  => $item->id,
                    'reference'           => $item->reference,
                    'applicant_name'      => $item->user->name ?? 'User #' . $item->user_id,
                    'applicant_email'     => $item->user->email ?? 'N/A',
                    'citizenship_country' => $item->citizenshipCountry->name ?? 'N/A',
                    'destination_country' => $item->destinationCountry->name ?? 'N/A',
                    'travel_purpose'      => $item->travel_purpose,
                    'travel_date'         => \Carbon\Carbon::parse($item->travel_date)->format('Y-m-d'),
                    'fee_paid'            => '₦' . number_format($item->fee_paid, 2),
                    'calculated_score'    => $item->calculated_score,
                    'status'              => $item->status,
                    'user_answers'        => $item->user_answers,
                    'question_schema'     => $questionSchema, // Pass question schema to match q_0, q_1 keys
                    'created_at'          => $item->created_at ? $item->created_at->format('M d, Y h:i A') : 'N/A',
                ]
            ];
        });

        return response()->json(['data' => $formatted]);
    }
    /**
     * Settings Page & Action handlers
     */
    public function settings()
    {
        $setting = EligibilitySetting::firstOrCreate(['id' => 1], [
            'assessment_fee' => 8900.00,
            'currency'       => 'NGN'
        ]);
        $countries = Country::where('is_active', true)->get();
        $questions = EligibilityQuestion::with('destinationCountry')->latest()->get();

        return view('dashboard.eligibility.settings', [
            'page_title' => 'Eligibility Checker Configuration',
            'setting'    => $setting,
            'countries'  => $countries,
            'questions'  => $questions,
        ]);
    }

    public function updateSetting(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'assessment_fee' => 'required|numeric|min:0',
            'currency'       => 'required|string|max:5',
        ]);

        $setting = EligibilitySetting::first();
        $setting->update($validated);

        return response()->json([
            'status'  => true,
            'message' => 'Eligibility Assessment Fee updated successfully.',
        ]);
    }

    /**
     * Fetch the single universal questionnaire schema.
     */
    public function fetchQuestionnaire(): JsonResponse
    {
        $questionnaire = EligibilityQuestion::whereNull('destination_country_id')->first();

        return response()->json([
            'status' => true,
            'data'   => $questionnaire,
        ]);
    }


    public function storeQuestionnaire(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title'                      => 'required|string|max:255',
            'pass_score_percentage'      => 'required|integer|min:1|max:100',
            'description'                => 'nullable|string',
            'questions'                  => 'required|array|min:1',
            'questions.*.id'             => 'required|string',
            'questions.*.question'       => 'required|string',
            'questions.*.points'         => 'required|integer|min:0',
            'questions.*.is_critical'    => 'nullable|boolean',
            'questions.*.correct_answer' => 'nullable|string',
            'questions.*.options'        => 'nullable|array',
            'questions.*.options.*'      => 'nullable|string',
        ]);

        $formattedQuestions = array_values(array_map(function ($q, $index) {
            // Filter out empty options strings if any
            $rawOptions = $q['options'] ?? [];
            $options = array_values(array_unique(array_filter($rawOptions, fn($opt) => trim($opt) !== '')));

            $correctAnswer = isset($q['correct_answer']) ? trim($q['correct_answer']) : null;

            // If options exist, ensure correct_answer is one of the valid options
            if (count($options) > 0) {
                if (!$correctAnswer || !in_array($correctAnswer, $options, true)) {
                    $correctAnswer = $options[0] ?? null;
                }
            } else {
                // Free-text question: no options and no hardcoded correct answer required
                $options = [];
                $correctAnswer = null;
            }

            return [
                'id'             => "q_{$index}",
                'points'         => (int) $q['points'],
                'question'       => trim($q['question']),
                'is_critical'    => isset($q['is_critical']) && (bool) $q['is_critical'],
                'correct_answer' => $correctAnswer,
                'options'        => $options,
            ];
        }, $validated['questions'], array_keys($validated['questions'])));

        EligibilityQuestion::updateOrCreate(
            ['destination_country_id' => null],
            [
                'title'                 => $validated['title'],
                'description'           => $validated['description'] ?? null,
                'pass_score_percentage' => $validated['pass_score_percentage'],
                'questions_schema'      => $formattedQuestions,
                'is_active'             => true,
            ]
        );

        return response()->json([
            'status'  => true,
            'message' => 'Eligibility questionnaire schema saved successfully.',
        ]);
    }

    public function countries()
    {
        $page_title = 'Country Management';

        $countries = Country::orderBy('name')->get();

        $stats = [
            'total'    => $countries->count(),
            'active'   => $countries->where('is_active', true)->count(),
            'inactive' => $countries->where('is_active', false)->count(),
        ];

        return view('dashboard.eligibility.countries', compact(
            'page_title',
            'countries',
            'stats'
        ));
    }

    public function storeCountry(Request $request, UploadService $uploadService)
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'code' => Str::upper(trim((string) $request->input('code'))),
        ]);

        $validated = $request->validate([
            'name' => 'required|string|max:191|unique:countries,name',
            'code' => 'required|string|size:2|regex:/^[A-Z]{2}$/|unique:countries,code',
            'flag' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'is_active' => 'required|boolean',
        ]);

        try {
            $flagUrl = null;

            if ($request->hasFile('flag')) {
                $uploadedFlag = $uploadService->uploadCountryFlag(
                    $request->file('flag')
                );

                $flagUrl = $uploadedFlag['url'];

                if (strlen($flagUrl) > 191) {
                    throw new \RuntimeException(
                        'Country flag URL exceeds the database column length.'
                    );
                }
            }

            Country::create([
                'name' => $validated['name'],
                'code' => $validated['code'],
                'flag_icon_url' => $flagUrl,
                'is_active' => $validated['is_active'],
            ]);

            return redirect()
                ->route('admin.eligibility.countries')
                ->with('success', 'Country created successfully.');

        } catch (Throwable $e) {
            Log::error('Failed to create country', [
                'name' => $validated['name'],
                'code' => $validated['code'],
                'error' => $e->getMessage(),
            ]);

            return back()
                ->withInput()
                ->with('error', 'Unable to create country. Please try again.');
        }
    }

    public function updateCountry(
        Request $request,
        Country $country,
        UploadService $uploadService
    ) {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'code' => Str::upper(trim((string) $request->input('code'))),
        ]);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:191',
                Rule::unique('countries', 'name')->ignore($country->id),
            ],
            'code' => [
                'required',
                'string',
                'size:2',
                'regex:/^[A-Z]{2}$/',
                Rule::unique('countries', 'code')->ignore($country->id),
            ],
            'flag' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'is_active' => 'required|boolean',
        ]);

        try {
            $flagUrl = $country->flag_icon_url;

            if ($request->hasFile('flag')) {
                $uploadedFlag = $uploadService->uploadCountryFlag(
                    $request->file('flag')
                );

                $flagUrl = $uploadedFlag['url'];

                if (strlen($flagUrl) > 191) {
                    throw new \RuntimeException(
                        'Country flag URL exceeds the database column length.'
                    );
                }
            }

            $country->update([
                'name' => $validated['name'],
                'code' => $validated['code'],
                'flag_icon_url' => $flagUrl,
                'is_active' => $validated['is_active'],
            ]);

            return redirect()
                ->route('admin.eligibility.countries')
                ->with('success', 'Country updated successfully.');

        } catch (Throwable $e) {
            Log::error('Failed to update country', [
                'country_id' => $country->id,
                'error' => $e->getMessage(),
            ]);

            return back()
                ->withInput()
                ->with('error', 'Unable to update country. Please try again.');
        }
    }

    public function deleteCountry(Country $country)
    {
        try {
            $countryName = $country->name;

            $country->delete();

            return redirect()
                ->route('admin.eligibility.countries')
                ->with('success', "{$countryName} deleted successfully.");

        } catch (\Illuminate\Database\QueryException $e) {
            Log::error('Country deletion failed', [
                'country_id' => $country->id,
                'error' => $e->getMessage(),
            ]);

            if (($e->errorInfo[1] ?? null) == 1451) {
                return back()->with(
                    'error',
                    'This country is currently in use and cannot be deleted. Consider deactivating it instead.'
                );
            }

            return back()->with(
                'error',
                'Unable to delete country. Please try again.'
            );

        } catch (Throwable $e) {
            Log::error('Country deletion failed', [
                'country_id' => $country->id,
                'error' => $e->getMessage(),
            ]);

            return back()->with(
                'error',
                'Unable to delete country. Please try again.'
            );
        }
    }
}
