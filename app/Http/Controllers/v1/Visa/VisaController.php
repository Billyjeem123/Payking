<?php

namespace App\Http\Controllers\v1\Visa;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreVisaApplicationRequest;
use App\Http\Resources\VisaApplicationResource;
use App\Http\Resources\VisaTypeResource;
use App\Models\VisaApplication;
use App\Models\VisaType;
use App\Services\VisaApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class VisaController extends Controller
{
    /**
     * Get active Visa Countries & Options configured by Admin
     */
    public function __construct(
        private readonly VisaApplicationService $visaService
    ) {}


    public function getActiveVisaTypes(): JsonResponse
    {
        $visaTypes = VisaType::with('pricingTiers')
            ->where('is_active', true)
            ->get();

        return response()->json([
            'status' => true,
            'data'   => $visaTypes,
        ]);
    }


    /**
     * Get active visa types and pricing configurations.
     */
    public function indexTypes(): JsonResponse
    {
        $types = VisaType::with('pricingTiers')->where('is_active', true)->get();

        return response()->json([
            'status'  => true,
            'message' => 'Visa types retrieved successfully.',
            'data'    => VisaTypeResource::collection($types),
        ], 200);
    }

    /**
     * Get all visa applications for the authenticated user.
     */
    public function userApplications(): JsonResponse
    {
        $applications = VisaApplication::with(['visaType', 'pricingTier', 'travelers', 'documents', 'timelines'])
            ->where('user_id', Auth::id())
            ->latest()
            ->get();

        return response()->json([
            'status'  => true,
            'message' => 'User applications retrieved successfully.',
            'data'    => VisaApplicationResource::collection($applications),
        ], 200);
    }

    /**
     * Get single application detail by reference.
     */
    public function showApplication(string $reference): JsonResponse
    {
        $application = VisaApplication::with(['visaType', 'pricingTier', 'travelers', 'documents', 'timelines'])
            ->where('user_id', Auth::id())
            ->where('application_reference', $reference)
            ->first();

        if (!$application) {
            return response()->json([
                'status'  => false,
                'message' => 'Visa application not found.',
                'data'    => null,
            ], 404);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Application detail retrieved successfully.',
            'data'    => new VisaApplicationResource($application),
        ], 200);
    }


    /**
     * Submit new visa application with multi-travelers & document URLs.
     */
    public function store(StoreVisaApplicationRequest $request): JsonResponse
    {
        $result = $this->visaService->processApplication($request->validated());

        $isSuccess = $result['success'] ?? $result['status'] ?? false;

        if (!$isSuccess) {
            return response()->json([
                'status'  => false,
                'message' => $result['message'] ?? 'Failed to process visa application.',
                'data'    => $result['data'] ?? [],
            ], 422);
        }

        return response()->json([
            'status'  => true,
            'message' => $result['message'] ?? 'Application submitted successfully.',
            'data'    => new VisaApplicationResource($result['data']),
        ], 201);
    }

}
