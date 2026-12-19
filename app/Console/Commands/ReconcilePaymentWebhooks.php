<?php

namespace App\Console\Commands;

use App\Helpers\PaymentLogger;
use App\Http\Controllers\v1\Webhook\NombaWebhookController;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ReconcilePaymentWebhooks extends Command
{
    protected $signature = 'payment:reconcile-webhooks
                            {--max-attempts=8 : Max attempts before marking as dead & alerting}
                            {--stuck-minutes=2 : Threshold to consider a received event stuck}
                            {--batch=100 : Max records per run}';

    protected $description = 'Replay failed, stuck, or pending payment webhook events safely (Nomba & Payment Providers)';

    private const TABLE = 'payment_webhook_events';

    public function handle(NombaWebhookController $nombaController): int
    {
        $maxAttempts = (int) $this->option('max-attempts');
        $stuckMinutes = (int) $this->option('stuck-minutes');
        $batch = (int) $this->option('batch');

        // Fetch candidate events needing processing or retry
        $candidates = DB::table(self::TABLE)
            ->where(function ($q) use ($maxAttempts, $stuckMinutes) {
                $q->where(fn ($sub) => $sub->where('status', 'failed')
                    ->where('attempts', '<', $maxAttempts)
                    ->where(fn ($r) => $r->whereNull('next_retry_at')->orWhere('next_retry_at', '<=', now()))
                )
                    ->orWhere(fn ($sub) => $sub->where('status', 'received')
                        ->where('created_at', '<', now()->subMinutes($stuckMinutes))
                    );
            })
            ->orderBy('id')
            ->limit($batch)
            ->get();

        $replayed = 0;

        foreach ($candidates as $event) {
            // Respect exponential backoff delay if next_retry_at wasn't hit yet
            if ($event->status === 'failed' && $event->last_attempt_at) {
                $waitMinutes = min(60, 2 ** (int) $event->attempts);
                if (now()->lt(Carbon::parse($event->last_attempt_at)->addMinutes($waitMinutes))) {
                    continue;
                }
            }

            $payload = json_decode((string) $event->payload, true);
            if (!is_array($payload)) {
                DB::table(self::TABLE)->where('id', $event->id)->update([
                    'status'          => 'dead',
                    'attempts'        => $maxAttempts,
                    'last_error'      => 'Stored payload is not valid JSON',
                    'last_attempt_at' => now(),
                    'updated_at'      => now(),
                ]);
                continue;
            }

            try {
                // Route to appropriate provider handler
                if ($event->provider === 'nomba') {
                    $nombaController->replayEvent((int) $event->id);
                    $replayed++;
                } else {
                    PaymentLogger::warning("Unhandled provider [{$event->provider}] on event ID {$event->id}");
                }

            } catch (Throwable $e) {
                $attempts = (int) $event->attempts + 1;
                $isDead = $attempts >= $maxAttempts;

                DB::table(self::TABLE)->where('id', $event->id)->update([
                    'status'          => $isDead ? 'dead' : 'failed',
                    'attempts'        => $attempts,
                    'last_error'      => mb_substr('Reconciler error: ' . $e->getMessage(), 0, 500),
                    'next_retry_at'   => $isDead ? null : now()->addSeconds(min(30 * (2 ** $attempts), 3600)),
                    'last_attempt_at' => now(),
                    'updated_at'      => now(),
                ]);

                PaymentLogger::error("Payment Reconciler failed replaying event ID {$event->id} ({$event->event_key}): " . $e->getMessage());
            }
        }

        $alerted = $this->alertHumans($maxAttempts);
        $this->info("Replayed {$replayed} payment event(s); raised {$alerted} alert(s).");

        return self::SUCCESS;
    }

    private function alertHumans(int $maxAttempts): int
    {
        $events = DB::table(self::TABLE)
            ->whereNull('alerted_at')
            ->where(function ($q) use ($maxAttempts) {
                $q->where('status', 'needs_review')
                    ->orWhere('status', 'dead')
                    ->orWhere(fn ($sub) => $sub->where('status', 'failed')->where('attempts', '>=', $maxAttempts));
            })
            ->orderBy('id')
            ->get();

        if ($events->isEmpty()) {
            return 0;
        }

        $lines = [];
        foreach ($events as $e) {
            $line = "[{$e->provider} | {$e->status}] {$e->event_key} (Ref: {$e->reference}, Attempts: {$e->attempts})" . ($e->last_error ? " - {$e->last_error}" : '');
            PaymentLogger::error("PAYMENT WEBHOOK NEEDS ATTENTION: {$line}");
            $lines[] = $line;
        }

        if ($to = config('services.nomba.alert_email', config('mail.admin_address'))) {
            try {
                Mail::raw(
                    "The following payment webhook events require immediate manual inspection/review:\n\n" . implode("\n", $lines),
                    fn ($m) => $m->to($to)->subject('[ACTION REQUIRED] Payment Webhook Incident Alert')
                );
            } catch (Throwable $e) {
                PaymentLogger::error('Could not send payment webhook alert email: ' . $e->getMessage());
            }
        }

        DB::table(self::TABLE)
            ->whereIn('id', $events->pluck('id'))
            ->update(['alerted_at' => now()]);

        return $events->count();
    }
}
