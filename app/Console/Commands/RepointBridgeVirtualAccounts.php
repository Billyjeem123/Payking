<?php

namespace App\Console\Commands;

use App\Models\Bridge\BridgeAccount;
use App\Models\Bridge\BridgeCustomer;
use App\Services\Bridge\BridgeService;
use App\Services\Bridge\BridgeSettings;
use Illuminate\Console\Command;

/**
 * Moves virtual accounts created before the treasury was configured so their deposits settle
 * into the treasury address. Dry run by default; pass --apply to change them at Bridge.
 */
class RepointBridgeVirtualAccounts extends Command
{
    protected $signature = 'bridge:repoint-virtual-accounts {--apply : Update the accounts at Bridge (default is a dry run)}';
    protected $description = 'Point existing Bridge virtual accounts at the configured treasury address';

    public function handle(BridgeService $bridge): int
    {
        $original = config('bridge');
        try {
            app(BridgeSettings::class)->apply();
            try {
                $destination = $bridge->treasuryDestination();
            } catch (\App\Exceptions\BridgeException $exception) {
                $destination = null;
            }
            if (!$destination || !$destination['payment_rail']) {
                $this->error('Set pay-ins to a treasury in Bridge settings first: the treasury prefunded wallet ID or treasury address, and the treasury chain.');
                return self::FAILURE;
            }
            $apply = (bool) $this->option('apply');
            $this->info(($apply ? 'Updating' : 'Dry run:').' destination → '.json_encode($destination));
            $counts = ['updated' => 0, 'unchanged' => 0, 'failed' => 0];
            $customers = BridgeCustomer::where('environment', config('bridge.environment'))->whereNotNull('provider_id')->get()->keyBy('id');
            BridgeAccount::where('kind', 'virtual_account')->whereNull('deleted_at')->whereIn('bridge_customer_id', $customers->keys())
                ->orderBy('id')->each(function (BridgeAccount $account) use ($bridge, $customers, $destination, $apply, &$counts) {
                    $from = $account->data['destination'] ?? [];
                    try {
                        $result = $bridge->repointVirtualAccount($customers[$account->bridge_customer_id], $account, $destination, $apply);
                    } catch (\Throwable $exception) {
                        $counts['failed']++;
                        $this->warn("#{$account->id} ({$account->currency}) failed: ".$exception->getMessage());
                        return;
                    }
                    $counts[$result]++;
                    if ($result === 'updated') {
                        $this->line("#{$account->id} ({$account->currency}) ".($apply ? 'updated' : 'would update').' from '
                            .($from['payment_rail'] ?? '?').'/'.($from['currency'] ?? '?').'/'.($from['address'] ?? $from['bridge_wallet_id'] ?? $from['prefunded_account_id'] ?? '?'));
                    }
                });
            $label = $apply ? 'updated' : 'to update';
            $this->info("{$counts['updated']} {$label}, {$counts['unchanged']} already on the treasury, {$counts['failed']} failed.");
            return $counts['failed'] ? self::FAILURE : self::SUCCESS;
        } finally {
            config(['bridge' => $original]);
        }
    }
}
