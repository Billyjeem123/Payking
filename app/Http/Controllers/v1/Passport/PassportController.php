<?php

namespace App\Http\Controllers\v1\Passport;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApplyPassportRequest;
use App\Http\Resources\PassportApplicationResource;
use App\Http\Resources\PassportResource;
use App\Models\PassportApplication;
use App\Models\PassportService;
use App\Services\PassportApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PassportController extends Controller
{
    protected PassportApplicationService $passportService;

    public function __construct(PassportApplicationService $passportService)
    {
        $this->passportService = $passportService;
    }

    public function services(): JsonResponse
    {
        $services = PassportService::where('is_active', true)
            ->select('id', 'service_category',)
            ->get();

        return response()->json([
            'status'  => true,
            'message' => 'Passport services fetched successfully.',
            'data'    => $services,
        ]);
    }
    /**
     * GET /api/v1/passport/services/{id}
     * Fetch single active passport service details with pricing tiers & questions
     */
    public function getService(int $id): JsonResponse
    {
        $service = PassportService::with(['pricingTiers', 'eligibilityQuestions'])
            ->where('is_active', true)
            ->findOrFail($id);

        return response()->json([
            'status'  => true,
            'message' => 'Passport service fetched successfully.',
            'data'    => new PassportResource($service),
        ]);
    }


    /**
     * POST /api/v1/passport/apply
     * Submit Passport Application & Debit Wallet
     * @throws \Throwable
     */
    public function apply(ApplyPassportRequest $request): JsonResponse
    {
        $user = $request->user();
        $key = request()->attributes->get('idempotency_key');

        $result = $this->passportService->applyForPassport($user, $request->validated(), $key);

        if (!$result['success']) {
            return response()->json([
                'status' => false,
                'message' => $result['message'],
                'data' => null,
            ], 400);
        }

        return response()->json([
            'status' => true,
            'message' => $result['message'],
            'data' => new PassportApplicationResource($result['data']),
        ], 201);
    }

    /**
     * GET /api/v1/passport/applications
     * List current user's passport applications with overall status and stage tracker
     */
    public function userApplications(Request $request): JsonResponse
    {
        $applications = PassportApplication::with(['stages', 'service'])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json([
            'status' => true,
            'message' => 'User passport applications retrieved successfully.',
            'data' => PassportApplicationResource::collection($applications),
        ]);
    }

    /**
     * GET /api/v1/passport/applications/{reference}
     * Track specific passport application status & step-by-step progress
     */
    public function showApplication(Request $request, string $reference): JsonResponse
    {
        $application = PassportApplication::with(['stages', 'service'])
            ->where('user_id', $request->user()->id)
            ->where('reference', $reference)
            ->firstOrFail();

        return response()->json([
            'status' => true,
            'message' => 'Application tracking details retrieved.',
            'data' => new PassportApplicationResource($application),
        ]);
    }


}
