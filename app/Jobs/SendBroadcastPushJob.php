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
use Throwable;

class SendBroadcastPushJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const CHUNK_SIZE = 500;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 60, 120];

    public int $timeout = 300;

    public string $recipientType;

    /** @var array<int, int|string> */
    public array $specificUserIds;

    public string $title;
    public string $message;
    public array $options;

    /**
     * @param array<int, int|string> $specificUserIds
     */
    public function __construct(
        string $recipientType,
        array $specificUserIds,
        string $title,
        string $message,
        array $options = []
    ) {
        $this->recipientType   = $recipientType;
        $this->specificUserIds = array_values($specificUserIds);
        $this->title           = $title;
        $this->message         = $message;
        $this->options         = $options;
    }

    public function handle(FCMService $fcmService): void
    {
        $query = User::query()
            ->select(['id', 'device_token'])
            ->whereNotNull('device_token')
            ->where('device_token', '!=', '');

        if ($this->recipientType === 'specific') {
            if (empty($this->specificUserIds)) {
                return;
            }
            $query->whereIn('id', $this->specificUserIds);
        }

        $totalSuccess = 0;
        $totalFailure = 0;
        $totalCleared = 0;

        $data = is_array($this->options['data'] ?? null) ? $this->options['data'] : [];
        $data['type'] = $data['type'] ?? 'broadcast';

        $query->chunkById(self::CHUNK_SIZE, function ($users) use ($fcmService, $data, &$totalSuccess, &$totalFailure, &$totalCleared) {
            $tokens = $users->pluck('device_token')
                ->filter(fn ($t) => is_string($t) && trim($t) !== '')
                ->values()
                ->all();

            if (empty($tokens)) {
                return;
            }

            $result = $fcmService->sendToMultipleDevices(
                $tokens,
                $this->title,
                $this->message,
                $data,
                $this->options
            );

            $totalSuccess += (int) ($result['success_count'] ?? 0);
            $totalFailure += (int) ($result['failure_count'] ?? 0);

            // Bulk-clear permanently dead/unregistered tokens returned by FCM
            $invalidTokens = $result['invalid_tokens'] ?? [];
            if (!empty($invalidTokens)) {
                try {
                    $cleared = User::whereIn('device_token', $invalidTokens)
                        ->update(['device_token' => null]);
                    $totalCleared += (int) $cleared;
                } catch (Throwable $e) {
                    BillLogger::error('Failed clearing invalid broadcast FCM tokens: ' . $e->getMessage());
                }
            }
        });

        BillLogger::log('Admin broadcast push job completed', [
            'recipient_type' => $this->recipientType,
            'title'          => $this->title,
            'success_count'  => $totalSuccess,
            'failure_count'  => $totalFailure,
            'cleared_tokens' => $totalCleared,
        ]);
    }
}
