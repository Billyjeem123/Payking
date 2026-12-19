<?php

namespace App\Http\Controllers\v1\Payment;

use App\Helpers\PaymentLogger;
use App\Http\Controllers\Controller;
use App\Services\KoraPayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KoraPayController extends Controller
{
    protected $service;

    public function __construct(KoraPayService $service)
    {
        $this->service = $service;
    }


    public function getBanks()
    {
        return response()->json($this->service->getAllBanks());
    }


    public function resolveAccount($data)
    {
        return response()->json(
            $this->service->resolveAccountNumber($data)
        );
    }




}
