<?php

namespace App\Console\Commands;

use App\Models\Bridge\BridgeWebhookEvent;
use App\Services\Bridge\BridgeSettings;
use App\Services\Bridge\BridgeWebhookProcessor;
use Illuminate\Console\Command;

/**
 * Runs stored Bridge webhook events through the processor again, e.g. events handled before
 * a newer handler existed. Crediting is idempotent, so a replay never credits a deposit twice.
 */
class ReprocessBridgeWebhook extends Command
{
    protected $signature = 'bridge:reprocess-webhook {event_id* : Bridge event_id(s), e.g. wh_...}';
    protected $description = 'Re-run stored Bridge webhook events through the processor';

    public function handle(BridgeWebhookProcessor $processor): int
    {
        $original = config('bridge');
        try {
            app(BridgeSettings::class)->apply();
            $failed = 0;
            foreach ($this->argument('event_id') as $eventId) {
                $event = BridgeWebhookEvent::where('environment', config('bridge.environment'))->where('event_id', $eventId)->first();
                if (!$event) {
                    $this->error("{$eventId}: not found in the ".config('bridge.environment').' inbox.');
                    $failed++;
                    continue;
                }
                $event->update(['status' => 'pending', 'attempts' => 0, 'error_code' => null]);
                $processor->process($event->fresh());
                $event->refresh();
                $this->line("{$eventId}: {$event->status}".($event->error_code ? " ({$event->error_code})" : ''));
                $failed += $event->status === 'processed' || $event->status === 'ignored' ? 0 : 1;
            }
            return $failed ? self::FAILURE : self::SUCCESS;
        } finally {
            config(['bridge' => $original]);
        }
    }
}
