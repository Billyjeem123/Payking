<?php

namespace App\Http\Controllers\v1\Investment;

use App\Helpers\Utility;
use App\Http\Controllers\Controller;
use App\Http\Requests\SubscribeInvestmentRequest;
use App\Http\Requests\WithdrawInvestmentWalletRequest;
use App\Services\InvestmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserInvestmentController extends Controller
{


    protected InvestmentService $investmentService;

    public function __construct(InvestmentService $investmentService)
    {
        $this->investmentService = $investmentService;
    }


    /**
     * GET /api/v1/investments/overview
     */
    public function overview(Request $request): JsonResponse
    {
        $data = $this->investmentService->getUserPortfolioOverview($request->user()->id);

        return response()->json([
            'success' => true,
            'message' => 'Portfolio overview retrieved successfully.',
            'data' => $data,
        ], 200);
    }


    /**
     * GET /api/v1/investments/plans
     */
    public function plans(): JsonResponse
    {
        $plans = $this->investmentService->getAvailablePlans();

        return response()->json([
            'success' => true,
            'message' => 'Available investment plans retrieved successfully.',
            'data' => $plans,
        ], 200);
    }


    /**
     * GET /api/v1/investments/plans/{planId}
     */
    public function planDetails(int $planId): JsonResponse
    {
        $plan = $this->investmentService->getPlanById($planId);

        return response()->json([
            'success' => true,
            'message' => 'Plan details retrieved successfully.',
            'data' => $plan,
        ], 200);
    }


    /**
     * POST /api/v1/investments/subscribe
     */
    public function subscribe(SubscribeInvestmentRequest $request): JsonResponse
    {
        $user = $request->user();
        $amount = $request->validated('amount');
        $planId = (int)$request->validated('plan_id');

        $correlationId = $request->attributes->get('idempotency_key');

        $result = $this->investmentService->processSubscription(
            $user,
            $planId,
            $amount,
            $correlationId
        );

        $statusCode = $result['success'] ? 200 : 400;

        return response()->json($result, $statusCode);
    }


    /**
     * GET /api/v1/investments/history?status=all|active|pending|matured|cancelled
     */
    public function history(Request $request): JsonResponse
    {
        $status = $request->query('status');
        $investments = $this->investmentService->getUserInvestments($request->user()->id, $status);

        return response()->json([
            'success' => true,
            'message' => 'Investment history retrieved successfully.',
            'data' => $investments,
        ], 200);
    }


    /**
     * GET /api/v1/investments/history/{id}
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $investment = $this->investmentService->getUserInvestmentDetails($request->user()->id, $id);

        return response()->json([
            'success' => true,
            'message' => 'Investment details retrieved successfully.',
            'data' => $investment,
        ], 200);
    }

    public function withdrawToMainWallet(WithdrawInvestmentWalletRequest $request): JsonResponse
    {
        $user = $request->user();
        $amount = (float)$request->validated('amount');
        $correlationId = request()->attributes->get('idempotency_key');

        $result = $this->investmentService->withdrawToMainWallet($user, $amount, $correlationId);
        $statusCode = $result['success'] ? 200 : 400;

        return response()->json($result, $statusCode);
    }


}
