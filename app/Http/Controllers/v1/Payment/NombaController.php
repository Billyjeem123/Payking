<?php

namespace App\Http\Controllers\v1\Payment;

use App\Helpers\PaymentLogger;
use App\Http\Controllers\Controller;

use App\Http\Requests\InitializeNombaPaymentRequest;
use App\Http\Requests\NombaTransferRequest;
use App\Services\NombaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class NombaController extends Controller
{
    protected $nombaService;

    public function __construct(NombaService $nombaService)
    {
        $this->nombaService = $nombaService;
    }

    /**
     * Test authentication endpoint
     *
     * @return JsonResponse
     */
    public function testAuthentication(): JsonResponse
    {
        $result = $this->nombaService->testAuthentication();

        return response()->json($result, $result['success'] ? 200 : 401);
    }

    /**
     * Get current token info (for debugging)
     *
     * @return JsonResponse
     */
    public function getTokenInfo(): JsonResponse
    {
        $result = $this->nombaService->getTokenInfo();

        return response()->json($result);
    }



    public function getBanks()
    {
        return response()->json(
            $this->nombaService->getAllBanks()
        );
    }

    public function resolveAccount($data)
    {
        return response()->json(
            $this->nombaService->resolveAccountNumber($data)
        );
    }



}
