<?php

namespace App\Services\Bridge;

use App\Models\Bridge\BridgeAccount;
use App\Models\Bridge\BridgeCustomer;
use App\Models\Bridge\BridgeOperation;
use App\Models\Bridge\BridgePayout;
use App\Models\Bridge\BridgeWebhookEvent;

class BridgeWebhookProcessor
{
    public function process(BridgeWebhookEvent $event): void
    {
        if ($event->environment !== config('bridge.environment') || $event->status === 'processed') {
            return;
        }
        try {
            $data = $event->payload['event_object'];
            $service = app(BridgeService::class);
            $customerQuery = BridgeCustomer::where('environment', $event->environment);
            if ($event->category === 'transfer') {
                $customer = $customerQuery->where('provider_id', $data['on_behalf_of'] ?? '')->firstOrFail();
                $payout = BridgePayout::where('bridge_customer_id', $customer->id)->where(function ($query) use ($data) {
                    $query->where('provider_id', $data['id'] ?? '')->orWhere('id', $data['client_reference_id'] ?? '');
                })->firstOrFail();
                $client = app(BridgeClient::class);
                $current = $client->request('GET', '/transfers/'.$client->segment($data['id']));
                $service->applyPayout($payout, $current, $customer);
                BridgeOperation::findOrFail($payout->operation_id)->update(['status' => 'succeeded', 'result' => ['payout_id' => $payout->id], 'error_code' => null, 'lease_until' => null]);
            } elseif ($event->category === 'customer') {
                $customer = $customerQuery->where('provider_id', $data['id'] ?? '')->firstOrFail();
                $service->syncCustomer($customer);
            } elseif ($event->category === 'virtual_account.activity') {
                // Pay-in: credit the internal ledger in the deposit currency once Bridge processes it.
                $account = BridgeAccount::whereIn('bridge_customer_id', $customerQuery->select('id'))->where('kind', 'virtual_account')
                    ->where('provider_id', $data['virtual_account_id'] ?? '')->firstOrFail();
                $customer = BridgeCustomer::findOrFail($account->bridge_customer_id);
                app(BridgeLedger::class)->creditDeposit($customer, $account, $data);
            } elseif (in_array($event->category, ['bridge_wallet', 'bridge_wallet.activity'], true)
                && app(BridgeTreasury::class)->isTreasuryWallet($data['bridge_wallet_id'] ?? ($event->category === 'bridge_wallet' ? ($data['id'] ?? null) : null))) {
                // The platform treasury (prefunded wallet) belongs to no app user: record its balance only.
                app(BridgeTreasury::class)->record($data, $event->payload['event_created_at'] ?? null);
            } elseif (in_array($event->category, ['virtual_account', 'bridge_wallet', 'bridge_wallet.activity'], true)) {
                $accountId = $data['bridge_wallet_id'] ?? $data['wallet_id'] ?? $data['virtual_account_id'] ?? $data['id'] ?? '';
                $account = BridgeAccount::whereIn('bridge_customer_id', $customerQuery->select('id'))->where('provider_id', $accountId)->firstOrFail();
                $customer = BridgeCustomer::findOrFail($account->bridge_customer_id);
                if ($event->category === 'bridge_wallet.activity' && $account->kind === 'wallet') {
                    // Crypto sent straight to the wallet address: credit the ledger before the (retryable) sync.
                    app(BridgeLedger::class)->creditWalletDeposit($customer, $account, $data);
                }
                $service->syncAccount($customer, $account);
            } else {
                $event->update(['status' => 'ignored']);
                return;
            }
            $event->update(['status' => 'processed', 'error_code' => null, 'attempts' => $event->attempts + 1]);
        } catch (\Throwable $exception) {
            // Includes events that arrive before the submission response has been stored.
            $event->update(['status' => $event->attempts >= 9 ? 'review' : 'pending', 'attempts' => $event->attempts + 1,
                'error_code' => $exception instanceof \App\Exceptions\BridgeException ? $exception->errorCode : 'BRIDGE_EVENT_UNMATCHED']);
        }
    }
}
