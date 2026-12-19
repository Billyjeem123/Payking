<?php

namespace App\Http\Controllers\v1\Payment;

use App\Helpers\PaymentLogger;
use App\Helpers\Utility;
use App\Http\Controllers\Controller;
use App\Http\Requests\GlobalRequest;
use App\Models\PaystackTransaction;
use App\Models\TransactionLog;
use App\Models\TransferRecipient;
use App\Services\ActivityTracker;
use App\Services\PaystackTransferService;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PaystackController extends Controller
{

    protected $transferService;

    public function __construct(PaystackTransferService $transferService)
    {

        $this->transferService = $transferService;

    }


    /**
     * Get list of supported banks
     */
    public function getBanks()
    {
        return $this->transferService->getAllBanks();
    }
    /**
     * Resolve account number to get account name
     */
    public function resolveAccount($data)
    {
        return $this->transferService->resolveAccountNumber($data);
    }







}
