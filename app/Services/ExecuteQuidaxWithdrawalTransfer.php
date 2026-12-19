<?php

namespace App\Services;

use App\Helpers\Web3Logger;
use App\Models\QuidaxWallet;
use Illuminate\Support\Facades\DB;

class ExecuteQuidaxWithdrawalTransfer
{
    protected QuidaxService $service;

    public function __construct(QuidaxService $service)
    {
        $this->service = $service;
    }

    public function executeExternalTransfer($params): array
    {
        $data = [
            'currency'  => $params['currency'],
            'amount'    => $params['amount'],
            'fund_uid'  => $params['fund_uid'],
            'reference' => $params['reference'],
            'network'   => $params['network'],
        ];

        $initiator = $params['initiator'];

        # Trigger the API call over the service layer
        $response = $this->service->executeTransfer($data, $initiator);

        # 🪵 Log the raw response context immediately for debugging visibility
        Web3Logger::log("External transfer raw response", ['data' => $response]);

        if (!$response || (isset($response['success']) && $response['success'] === false)) {

            $errorData = $response ?? ['message' => 'No operational response fetched from provider'];

            # 🪵 Log the detailed error profile for internal auditing
            Web3Logger::error('[QUIDAX-EXTERNAL-TRANSFER] Direct provider API call failed.', [
                'reference' => $params['reference'],
                'response'  => $errorData
            ]);

            # Deep-drill extraction to capture Quidax's specific nested error message layer
            $userFacingMessage = $errorData['data']['data']['message']
                ?? $errorData['data']['message']
                ?? $errorData['message']
                ?? 'Crypto transfer request rejected by infrastructure provider.';

            return [
                'success' => false,
                'message' => $userFacingMessage,
                'data'    => []
            ];
        }

        #  Log successful external processing milestones
        Web3Logger::log("[QUIDAX-EXTERNAL-TRANSFER-{$params['reference']}] Successfully dispatched to provider rails.", [
            'initiator' => $initiator,
            'amount'    => $params['amount']
        ]);

        return [
            'success' => true,
            'message' => 'Transfer initialized successfully on Quidax system rails.',
            'data'    => $response['data'] ?? $response
        ];
    }


    /**
     * Generate a well-defined audit narration for swap fulfillments.
     */
    public function generatePayoutNarration(string $currency, float $amount, string $address): string
    {
        $currencyUpper = strtoupper($currency);
        return "Automated pool fulfillment: Dispatched {$currencyUpper} {$amount} from Master Pool ('me') to user sub-account wallet address ({$address}) to finalize NGN -> {$currencyUpper} conversion.";
    }
}
