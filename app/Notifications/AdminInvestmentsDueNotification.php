<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;

class AdminInvestmentsDueNotification extends Notification implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [60, 300];
    public int $uniqueFor = 86400; // 24 hours

    public function __construct(
        public readonly string $batchKey,
        public readonly int $totalCount,
        public readonly string $totalCapital,
        public readonly string $totalExpectedPayout,
        public readonly array $previewItems
    ) {
        $this->afterCommit = true;
    }

    public function uniqueId(): string
    {
        return $this->batchKey;
    }

    public function via(object $notifiable): array
    {
        $channels = [];

        // Per-notifiable, per-channel idempotency lock prevents duplicate sends on job retries
        $mailLockKey = "notify_once:{$this->batchKey}:{$notifiable->getKey()}:mail";
        if (Cache::add($mailLockKey, true, now()->addHours(24))) {
            $channels[] = 'mail';
        }

        $dbLockKey = "notify_once:{$this->batchKey}:{$notifiable->getKey()}:database";
        if (Cache::add($dbLockKey, true, now()->addHours(24))) {
            $channels[] = 'database';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $formattedPayout = number_format((float) $this->totalExpectedPayout, 2);

        $subject = $this->totalCount === 1
            ? "Action Required: 1 Due Investment Ready for Payout Approval (₦{$formattedPayout})"
            : "Action Required: {$this->totalCount} Due Investments Ready for Payout Approval (₦{$formattedPayout})";

        return (new MailMessage)
            ->subject($subject)
            ->view('email.admin_investments_due', [
                'admin'               => $notifiable,
                'totalCount'          => $this->totalCount,
                'totalCapital'        => (float) $this->totalCapital,
                'totalExpectedPayout' => (float) $this->totalExpectedPayout,
                'previewItems'        => $this->previewItems,
                'dueDashboardUrl'     => route('due.investments'),
            ]);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'batch_key' => $this->batchKey,
            'title'     => "{$this->totalCount} Investment(s) Due — Approve Payout",
            'message'   => "{$this->totalCount} matured investment(s) totaling ₦" . number_format((float) $this->totalExpectedPayout, 2) . " are now due. Go to Investment Plans > Due Investments and approve the payout so users can withdraw their funds.",
            'count'     => $this->totalCount,
            'amount'    => (float) $this->totalExpectedPayout,
            'url'       => route('due.investments'),
        ];
    }
}
