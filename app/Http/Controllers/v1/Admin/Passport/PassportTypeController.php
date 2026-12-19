<?php

namespace App\Http\Controllers\v1\Admin\Passport;

use App\Http\Controllers\Controller;
use App\Models\PassportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PassportTypeController extends Controller
{
    /**
     * Render Passport Configurations Dashboard View
     */
    public function index()
    {
        return view('dashboard.passport.types', [
            'page_title' => 'Passport Services & Rate Settings',
        ]);
    }

    /**
     * DataTables AJAX Endpoint returning fully detailed static data for all 3 passport flows
     */
    public function getPassportTypesData(): JsonResponse
    {
        $passportTypes = PassportService::with(['pricingTiers', 'eligibilityQuestions'])->latest()->get();

        return response()->json([
            'draw' => 1,
            'recordsTotal' => $passportTypes->count(),
            'recordsFiltered' => $passportTypes->count(),
            'data' => $passportTypes->map(function ($row) {
                // Format Pricing Badges
                $tiersHtml = $row->pricingTiers->map(function ($tier) {
                    return sprintf(
                        '<div class="mb-1"><span class="badge bg-light text-dark border">%s | Govt: ₦%s + Process: ₦%s = <strong>Total: ₦%s</strong> (%s)</span></div>',
                        e($tier->tier_name),
                        number_format($tier->renewal_fee),
                        number_format($tier->processing_fee),
                        number_format($tier->total_amount),
                        e($tier->processing_time)
                    );
                })->implode('');

                // Format Screening Questions Meta
                $extraMetaHtml = '';
                if ($row->eligibilityQuestions->isNotEmpty()) {
                    $qCount = $row->eligibilityQuestions->count();
                    $extraMetaHtml .= sprintf('<br><small class="text-info"><i class="uil-clipboard-notes"></i> %d Screening Rules</small>', $qCount);
                }

                return [
                    'id' => $row->id,
                    'country' => sprintf('<strong>%s</strong> (%s)', e($row->country_name), e($row->country_code)),
                    'service_category' => sprintf('<span class="fw-bold text-primary">%s</span>%s', e($row->service_category), $extraMetaHtml),
                    'passport_type' => e($row->passport_type),
                    'pricing_tiers' => $tiersHtml,
                    'is_active' => $row->is_active
                        ? '<span class="badge bg-success">Active</span>'
                        : '<span class="badge bg-secondary">Disabled</span>',
                    'actions' => sprintf(
                        '<button type="button" class="btn btn-sm btn-warning edit-passport-type" data-id="%s" data-payload=\'%s\'>
                        <i class="uil-edit"></i> Edit
                    </button>',
                        $row->id,
                        e(json_encode($row->load(['pricingTiers', 'eligibilityQuestions'])))
                    ),
                ];
            })
        ]);
    }

    /**
     * Store or update a Passport Service configuration along with pricing tiers & screening questions.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id'                     => 'nullable|exists:passport_services,id',
            'service_category'       => 'required|string',
            'country_name'           => 'required|string|max:100',
            'country_code'           => 'required|string|max:5',
            'passport_type'          => 'required|string|max:150',
            'page_options'           => 'nullable|string',
            'target_regions'         => 'nullable|string',
            'investment_brackets'    => 'nullable|string',
            'required_documents'     => 'nullable|string',
            'is_active'              => 'required|boolean',

            // Pricing Tiers Repeater Validation
            'pricing_tiers'                     => 'required|array|min:1',
            'pricing_tiers.*.tier_name'       => 'required|string',
            'pricing_tiers.*.renewal_fee'     => 'required|numeric|min:0',
            'pricing_tiers.*.processing_fee'  => 'required|numeric|min:0',
            'pricing_tiers.*.processing_time' => 'required|string',

            // Screening Questions Repeater Validation (Optional)
            'eligibility_questions'                 => 'nullable|array',
            'eligibility_questions.*.question_text' => 'required_with:eligibility_questions|string',
            'eligibility_questions.*.reject_if'     => 'nullable|in:0,1',
        ]);

        // Helper to convert comma-separated string inputs into clean arrays
        $parseCommaArray = fn(?string $val) => $val
            ? array_values(array_filter(array_map('trim', explode(',', $val))))
            : [];

        DB::transaction(function () use ($validated, $parseCommaArray, &$service) {
            // 1. Create or Update Master Service Entry
            $service = PassportService::updateOrCreate(
                ['id' => $validated['id'] ?? null],
                [
                    'service_category'    => $validated['service_category'],
                    'country_name'        => $validated['country_name'],
                    'country_code'        => strtoupper($validated['country_code']),
                    'passport_type'       => $validated['passport_type'],
                    'page_options'        => $parseCommaArray($validated['page_options'] ?? null),
                    'target_regions'      => $parseCommaArray($validated['target_regions'] ?? null),
                    'investment_brackets' => $parseCommaArray($validated['investment_brackets'] ?? null),
                    'required_documents'  => $parseCommaArray($validated['required_documents'] ?? null),
                    'is_active'           => $validated['is_active'],
                ]
            );

            // 2. Sync Pricing Tiers
            $service->pricingTiers()->delete();
            foreach ($validated['pricing_tiers'] as $tier) {
                $renewal = (float) $tier['renewal_fee'];
                $processing = (float) $tier['processing_fee'];

                $service->pricingTiers()->create([
                    'tier_name'       => $tier['tier_name'],
                    'renewal_fee'     => $renewal,
                    'processing_fee'  => $processing,
                    'total_amount'    => $renewal + $processing,
                    'processing_time' => $tier['processing_time'],
                    'is_active'       => true,
                ]);
            }

            // 3. Sync Screening / Eligibility Questions
            $service->eligibilityQuestions()->delete();
            if (!empty($validated['eligibility_questions'])) {
                foreach ($validated['eligibility_questions'] as $q) {
                    $service->eligibilityQuestions()->create([
                        'question_text' => $q['question_text'],
                        'reject_if'     => (bool) ($q['reject_if'] ?? 0),
                    ]);
                }
            }
        });

        return response()->json([
            'status'  => true,
            'message' => 'Passport Service configuration saved successfully.',
        ]);
    }

}
