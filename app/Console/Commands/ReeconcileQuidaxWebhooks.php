<?php

namespace App\Console\Commands;

use App\Helpers\Web3Logger;
use App\Http\Controllers\v1\Webhook\QuidaxWebhookController;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Schedule every 5 minutes with ->withoutOverlapping():
 *   Schedule::command('quidax:reconcile-webhooks')->everyFiveMinutes()->withoutOverlapping();
 *
 * 1. Replays 'failed' events (exponential backoff) and 'received' events stuck for > N minutes.
 *    Replay is safe: handle() locks the event row, skips processed events, and the ledger
 *    state machine + unique indexes still apply.
 * 2. Alerts humans (once per event) about 'pending_reconciliation' events and events
 *    that exhausted their retries. These are NEVER auto-resolved.
 *
 * Optional: config/quidax.php => 'alert_email' => env('QUIDAX_ALERT_EMAIL')
 */
class ReeconcileQuidaxWebhooks extends Command
{
    protected $signature = 'quidax:reconcile-webhooks
                            {--max-attempts=10 : Stop retrying (and alert) after this many failures}
                            {--stuck-minutes=2 : A "received" event older than this is considered crashed}
                            {--batch=100 : Max events replayed per run}';

    protected $description = 'Retry failed/stuck Quidax webhook events and alert on events needing human review';

    public function handle(QuidaxWebhookController $controller): int
    {
        $max   = (int) $this->option('max-attempts');
        $stuck = (int) $this->option('stuck-minutes');
        $batch = (int) $this->option('batch');

        $retried = $this->retryEvents($controller, $max, $stuck, $batch);
        $alerted = $this->alertHumans($max);

        $this->info("Replayed {$retried} event(s); raised {$alerted} alert(s).");

        return self::SUCCESS;
    }

    private function retryEvents(QuidaxWebhookController $controller, int $max, int $stuckMinutes, int $batch): int
    {
        $candidates = DB::table('quidax_webhook_events')
            ->where(function ($q) use ($max, $stuckMinutes) {
                $q->where(fn ($q) => $q->where('status', 'failed')->where('attempts', '<', $max))
                    ->orWhere(fn ($q) => $q->where('status', 'received')
                        ->where('created_at', '<', now()->subMinutes($stuckMinutes)));
            })
            ->orderBy('id')
            ->limit($batch)
            ->get();

        $count = 0;

        foreach ($candidates as $event) {
            // Exponential backoff check: 1, 2, 4, 8 ... capped at 60 minutes
            if ($event->status === 'failed' && $event->last_attempt_at) {
                $waitMinutes = min(60, 2 ** (int) $event->attempts);
                if (now()->lt(Carbon::parse($event->last_attempt_at)->addMinutes($waitMinutes))) {
                    continue;
                }
            }

            $payload = json_decode((string) $event->payload, true);
            if (!is_array($payload)) {
                DB::table('quidax_webhook_events')->where('id', $event->id)->update([
                    'status'          => 'failed',
                    'attempts'        => $max, // Instantly max out to trigger alerting
                    'last_error'      => 'Stored payload is not valid JSON',
                    'last_attempt_at' => now(),
                ]);
                continue;
            }

            try {
                $controller->dispatchEvent($event->event_type, $payload);
                $count++;
            } catch (\Throwable $e) {
                // Ensure attempt counter progresses even if controller/dispatcher throws unexpectedly
                DB::table('quidax_webhook_events')->where('id', $event->id)->update([
                    'status'          => 'failed',
                    'attempts'        => DB::raw('attempts + 1'),
                    'last_error'      => mb_substr('Reconciler error: ' . $e->getMessage(), 0, 500),
                    'last_attempt_at' => now(),
                ]);

                Web3Logger::error("Reconciler failed replaying {$event->event_key}: " . $e->getMessage());
            }
        }

        return $count;
    }

    private function alertHumans(int $max): int
    {
        $events = DB::table('quidax_webhook_events')
            ->whereNull('alerted_at')
            ->where(function ($q) use ($max) {
                $q->where('status', 'pending_reconciliation')
                    ->orWhere(fn ($q) => $q->where('status', 'failed')->where('attempts', '>=', $max));
            })
            ->orderBy('id')
            ->get();

        if ($events->isEmpty()) {
            return 0;
        }

        $lines = [];
        foreach ($events as $e) {
            $line = "[{$e->status}] {$e->event_key} (attempts: {$e->attempts})" . ($e->last_error ? " - {$e->last_error}" : '');
            Web3Logger::error("QUIDAX WEBHOOK NEEDS ATTENTION: {$line}");
            $lines[] = $line;
        }

        if ($to = config('quidax.alert_email')) {
            try {
                Mail::raw(
                    "These Quidax webhook events need human review:\n\n" . implode("\n", $lines),
                    fn ($m) => $m->to($to)->subject('[ACTION REQUIRED] Quidax webhook reconciliation')
                );
            } catch (\Throwable $e) {
                Web3Logger::error('Could not send reconciliation alert email: ' . $e->getMessage());
            }
        }

        DB::table('quidax_webhook_events')
            ->whereIn('id', $events->pluck('id'))
            ->update(['alerted_at' => now()]);

        return $events->count();
    }
}
