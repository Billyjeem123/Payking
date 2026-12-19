<?php

namespace App\Listeners;

use App\Events\QuidaxAddressRequested;
use App\Helpers\Web3Logger;
use App\Services\QuidaxService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

class RequestQuidaxBlockchainAddress
{
    protected QuidaxService $quidaxService;

    public function __construct(QuidaxService $quidaxService)
    {
        $this->quidaxService = $quidaxService;
    }

    public function handle(QuidaxAddressRequested $event): void
    {
        $user = $event->user;
        $currency = $event->currency;

        $quidaxAccount = $user->quidaxAccount;

        if (!$quidaxAccount) {
            web3Logger::error("Cannot request address: User {$user->id} has no Quidax sub-account mapping.");
            return;
        }

        $response = $this->quidaxService->requestWalletAddress(
            $quidaxAccount->quidax_user_id,
            $currency
        );

        if (!$response['success']) {
            web3Logger::error("Quidax Async Address Generation Error for User #{$user->id}: " . $response['message']);
        }
    }
}
