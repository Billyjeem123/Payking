<?php

namespace App\Services;

use App\Helpers\Web3Logger;
use App\Models\QuidaxWallet;

class QuidaxPlatformWithdrawalService
{

    private QuidaxService $service;

    public function __construct(QuidaxService $service)
    {
        $this->service = $service;

    }
    public function executeTransfer(array $params): ?array
    {
        $data = [
            'currency'         => $params['currency'],
            'amount'           => $params['amount'],
            'fund_uid'         => $params['fund_uid'],
            'transaction_note' => $params['transaction_note'] ?? $params['narration'] ?? null,
            'reference'        => $params['reference'],
            'network'          => $params['network'],
        ];

        //Deduct from the merchat wallet to fund the user corrresponding  wallet
        $response = $this->service->makeApiCall(
            '/users/me/withdraws',
            $data,
            'POST'
        );

        if (($response['success'] ?? false) === true) {
            return $response['data'];
        }

        Web3Logger::error('Platform withdrawal failed', [
            'params'   => $params,
            'response' => $response,
        ]);

        return $response;
    }

}
