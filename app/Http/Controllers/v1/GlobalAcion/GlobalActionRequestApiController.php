<?php

namespace App\Http\Controllers\v1\GlobalAcion;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActionRequestResource;
use App\Models\GlobalActionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GlobalActionRequestApiController extends Controller
{
    /**
     * GET /api/v1/action-requests
     * Fetch all pending dynamic action requests requiring user attention
     */
    public function getUserPendingRequests(Request $request): JsonResponse
    {
        $requests = GlobalActionRequest::with('requestable')
            ->where('user_id', $request->user()->id)
            ->where('status', 'pending')
            ->latest()
            ->get();

        return response()->json([
            'status'  => true,
            'message' => 'Pending action requests retrieved successfully.',
            'data'    => ActionRequestResource::collection($requests),
        ]);
    }

    /**
     * GET /api/v1/action-requests/{requestId}
     * Get specific dynamic form fields schema
     */
    public function showRequest(Request $request, int $requestId): JsonResponse
    {
        $actionRequest = GlobalActionRequest::with('requestable')
            ->where('user_id', $request->user()->id)
            ->findOrFail($requestId);

        return response()->json([
            'status'  => true,
            'message' => 'Action request details retrieved.',
            'data'    => new ActionRequestResource($actionRequest),
        ]);
    }

    /**
     * POST /api/v1/action-requests/{requestId}/respond
     * Submit dynamic responses/file links and update application status back to ongoing
     */
    public function respondToRequest(Request $request, int $requestId): JsonResponse
    {
        $validated = $request->validate([
            'responses' => 'required|array', // Dynamic key-value pairs matching form_fields
        ]);

        $actionRequest = GlobalActionRequest::where('user_id', $request->user()->id)
            ->findOrFail($requestId);

        // 1. Update Action Request
        $actionRequest->update([
            'user_responses' => $validated['responses'],
            'status'         => 'submitted',
            'submitted_at'   => now(),
        ]);

        // 2. Automatically update target application status back to 'ongoing'
        $targetApp = $actionRequest->requestable;
        if ($targetApp && method_exists($targetApp, 'update')) {
            // Check if target model is Visa Application vs Passport Application
            $newStatus = ($actionRequest->requestable_type === \App\Models\VisaApplication::class)
                ? 'in_review'
                : 'ongoing';

            $targetApp->update([
                'status' => $newStatus,
            ]);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Your responses have been successfully submitted.',
            'data'    => new ActionRequestResource($actionRequest->fresh('requestable')),
        ]);
    }
}
