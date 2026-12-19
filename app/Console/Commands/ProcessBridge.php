<?php

namespace App\Console\Commands;

use App\Models\Bridge\BridgeCustomer;
use App\Models\Bridge\BridgeOperation;
use App\Models\Bridge\BridgePayout;
use App\Models\Bridge\BridgeWebhookEvent;
use App\Services\Bridge\BridgeOperations;
use App\Services\Bridge\BridgeService;
use App\Services\Bridge\BridgeWebhookProcessor;
use Illuminate\Console\Command;

class ProcessBridge extends Command
{
    protected $signature = 'bridge:process {--limit=25 : Maximum records per work category}';
    protected $description = 'Process the durable Bridge outbox/inbox and reconcile payouts without creating new payment keys';

    public function handle(BridgeOperations $operations, BridgeWebhookProcessor $events, BridgeService $bridge): int
    {
        $original = config('bridge');
        try {
            app(\App\Services\Bridge\BridgeSettings::class)->apply();
            return $this->processBatch($operations, $events, $bridge);
        } finally {
            config(['bridge' => $original]);
        }
    }

    private function processBatch(BridgeOperations $operations, BridgeWebhookProcessor $events, BridgeService $bridge): int
    {
        $limit = max(1, min(100, (int) $this->option('limit')));
        $customers = BridgeCustomer::where('environment', config('bridge.environment'))->select('id');
        // Operational recovery intentionally continues when creation feature switches are off.
        BridgeOperation::whereIn('bridge_customer_id', $customers)->whereIn('status', ['pending', 'processing'])
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('created_at')->limit($limit)->get()->each(fn ($operation) => $operations->process($operation->id));
        BridgeWebhookEvent::where('environment', config('bridge.environment'))->where('status', 'pending')->oldest()->limit($limit)->get()
            ->each(fn ($event) => $events->process($event));
        $failures = 0;
        BridgePayout::whereIn('bridge_customer_id', $customers)->whereNotNull('provider_id')
            ->whereNotIn('status', ['canceled', 'refunded'])->orderBy('synced_at')->limit($limit)->get()
            ->each(function ($payout) use ($bridge, &$failures) {
                try {
                    $bridge->syncPayout($payout);
                } catch (\Throwable $exception) {
                    $failures++;
                }
            });
        // Finalise ledger holds whose payout already reached a terminal status (e.g. after a lock timeout).
        $ledger = app(\App\Services\Bridge\BridgeLedger::class);
        BridgePayout::whereIn('bridge_customer_id', $customers)->where('ledger_state', 'held')
            ->whereIn('status', ['processed', 'failed', 'canceled', 'refunded'])->limit($limit)->pluck('id')
            ->each(function ($id) use ($ledger, &$failures) {
                try {
                    $ledger->settlePayout($id);
                } catch (\Throwable $exception) {
                    $failures++;
                }
            });
        $this->info('Bridge work pass completed. Reconciliation failures: '.$failures);
        return $failures ? self::FAILURE : self::SUCCESS;
    }
}
