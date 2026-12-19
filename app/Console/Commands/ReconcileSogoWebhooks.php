<?php

namespace App\Console\Commands;

use App\Helpers\BillLogger;
use App\Models\Settings;
use App\Services\SogoWebhookService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class ReconcileSogoWebhooks extends Command
{
    protected $signature = 'sugo:reconcile-webhooks
                            {--max-attempts=10 : Max attempts before alerting}
                            {--stuck-minutes=2 : Threshold to consider a received event stuck}
                            {--batch=100 : Max records per run}';

    protected $description = 'Replay failed/stuck Sugo webhook events safely';

    public function handle(SogoWebhookService $service): int
    {
        $max   = (int) $this->option('max-attempts');
        $stuck = (int) $this->option('stuck-minutes');
        $batch = (int) $this->option('batch');

        $candidates = DB::table('sugo_webhook_events')
            ->where(function ($q) use ($max, $stuck) {
                $q->where(fn ($q) => $q->where('status', 'failed')->where('attempts', '<', $max))
                    ->orWhere(fn ($q) => $q->where('status', 'received')->where('created_at', '<', now()->subMinutes($stuck)));
            })
            ->orderBy('id')
            ->limit($batch)
            ->get();

        $replayed = 0;

        foreach ($candidates as $event) {
            if ($event->status === 'failed' && $event->last_attempt_at) {
                $waitMinutes = min(60, 2 ** (int) $event->attempts);
                if (now()->lt(Carbon::parse($event->last_attempt_at)->addMinutes($waitMinutes))) {
                    continue;
                }
            }

            try {
                $service->replayEvent((int) $event->id);
                $replayed++;
            } catch (\Throwable $e) {
                BillLogger::error("Reconciler failed replaying {$event->event_key}: " . $e->getMessage());
            }
        }

        $alerted = $this->alertHumans($max);
        $this->info("Replayed {$replayed} event(s); raised {$alerted} alert(s).");

        return self::SUCCESS;
    }

    private function alertHumans(int $max): int
    {
        $events = DB::table('sugo_webhook_events')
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
            BillLogger::error("SUGO WEBHOOK NEEDS ATTENTION: {$line}");
            $lines[] = $line;
        }

        if ($to = Settings::get('admin_alert_email')) {
            try {
                Mail::raw(
                    "These Sugo webhook events need human review:\n\n" . implode("\n", $lines),
                    fn ($m) => $m->to($to)->subject('[ACTION REQUIRED] Sugo webhook reconciliation')
                );
            } catch (\Throwable $e) {
                BillLogger::error('Could not send reconciliation alert email: ' . $e->getMessage());
            }
        }

        DB::table('sugo_webhook_events')
            ->whereIn('id', $events->pluck('id'))
            ->update(['alerted_at' => now()]);

        return $events->count();
    }
}
