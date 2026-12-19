<?php

namespace App\Http\Controllers\v1\Betting;

use App\Http\Controllers\Controller;
use App\Http\Requests\GlobalRequest;
use App\Services\BettingVendingService;
use Illuminate\Http\Request;

class BettingVendingController extends Controller
{
    protected BettingVendingService $vendingService;
    public function __construct()
    {
        $this->vendingService = new BettingVendingService;
    }
    public function getBettingSites()
    {
        return $this->vendingService->getBetsitesList();
    }

    public function verifyBettingAccount(Request $request)
    {
        $data = [
            'customer_id' => $request->customer_id,
            'product'     => $request->product,
        ];

        return $this->vendingService->verifyBettingAccount($data);
    }


    /**
     * Fund a customer's betting account
     *
     * @param GlobalRequest $request
     */
    public function fundBettingAccount(Request $request)
    {
        $validatedData = $request->validate([
            'product'         => 'required|string',
            'customer_id'     => 'required|string',
            'amount'          => 'required|numeric|min:100',
            'phone_no'        => 'required|string',
            'transaction_pin' => 'required|string',
        ]);

        return $this->vendingService->fundBettingAccount($validatedData);
    }
}
