<?php

namespace App\Jobs;

use App\Helpers\BillLogger;
use App\Models\User;
use App\Services\FCMService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Throwable;

class SendPushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    public User $user;
    public string $title;
    public string $message;
    public array $options;

    public function __construct(User $user, string $title, string $message, array $options = [])
    {
        $this->afterCommit();
        $this->user    = $user;
        $this->title   = $title;
        $this->message = $message;
        $this->options = $options;
    }

    public function handle(FCMService $fcmService): void
    {
        $reference = (string) ($this->options['reference'] ?? $this->options['data']['reference'] ?? '');
        $dedupSeed = $this->user->id . '|' . $this->title . '|' . $this->message . '|' . $reference;
        $cacheKey  = 'push_notif_dedup:' . sha1($dedupSeed);

        // Atomic 10-second deduplication window (prevents duplicate sends without dropping distinct references)
        if (!Cache::add($cacheKey, true, now()->addSeconds(10))) {
            BillLogger::log('Duplicate push notification suppressed for user #' . $this->user->id);
            return;
        }

        $data = is_array($this->options['data'] ?? null) ? $this->options['data'] : [];
        if ($reference !== '' && !isset($data['reference'])) {
            $data['reference'] = $reference;
        }
        if (!empty($this->options['type']) && !isset($data['type'])) {
            $data['type'] = (string) $this->options['type'];
        }

        try {
            $result = $fcmService->sendToUser(
                $this->user,
                $this->title,
                $this->message,
                $data,
                $this->options
            );

            if (!empty($result['skipped'])) {
                BillLogger::log('Push notification skipped (no device token) for user #' . $this->user->id);
                return;
            }

            if ($result['success'] ?? false) {
                BillLogger::log('Push notification delivered to user #' . $this->user->id, [
                    'title'    => $this->title,
                    'category' => $this->options['category'] ?? 'general',
                ]);
            } else {
                BillLogger::error('Push notification delivery failed for user #' . $this->user->id, [
                    'title'         => $this->title,
                    'error'         => $result['message'] ?? 'Unknown FCM error',
                    'invalid_token' => $result['invalid_token'] ?? false,
                ]);
            }
        } catch (Throwable $e) {
            BillLogger::error('Push notification exception for user #' . $this->user->id . ': ' . $e->getMessage());
        }
    }
}
