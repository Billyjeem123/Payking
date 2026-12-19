<?php

namespace App\Http\Controllers\v1\Payment;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentVendingAccountResolve;
use App\Http\Requests\PaymentVendingRequest;
use App\Services\PaymentVendingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentVendingController extends Controller
{
    protected PaymentVendingService $vendingService;
    public function __construct()
    {
        $this->vendingService =  app(PaymentVendingService::class);
    }
    public function getBanks()
    {
        return $this->vendingService->getBanks();
    }
    public function resolveAccount(PaymentVendingAccountResolve $request)
    {
        $data = $request->validated();
        return $this->vendingService->resolveAccount($data);
    }

    public function TransferBank(PaymentVendingRequest $request)
    {
        $data = $request->validated();
        return $this->vendingService->TransferMoney($data);
    }




}
