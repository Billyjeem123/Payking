<?php

namespace App\Notifications;

use App\Models\TransactionLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QuidaxWithdrawalRejected extends Notification implements ShouldQueue
{
    use Queueable;

    protected TransactionLog $transaction;
    protected array $payload;
    protected string $reason;

    public function __construct(TransactionLog $transaction, array $payload, string $reason = 'Transaction rejected by provider.')
    {
        $this->transaction = $transaction;
        $this->payload     = $payload;
        $this->reason      = $reason;
    }

    public function via($notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $currency = strtoupper((string) ($this->transaction->currency ?? $this->payload['currency'] ?? ''));
        $amount   = (string) ($this->transaction->amount ?? $this->payload['amount'] ?? '0');

        return (new MailMessage)
            ->subject("Transaction Reversed: {$amount} {$currency}")
            ->line("Your {$currency} transaction (Ref: {$this->transaction->transaction_reference}) could not be completed and has been reversed.")
            ->line("Reason: {$this->reason}")
            ->line("Amount refunded: {$amount} {$currency}.");
    }

    public function toArray($notifiable): array
    {
        $currency = strtoupper((string) ($this->transaction->currency ?? $this->payload['currency'] ?? ''));
        $amount   = (string) ($this->transaction->amount ?? $this->payload['amount'] ?? '0');

        return [
            'title'   => 'Crypto Transaction Reversed',
            'message' => "Your {$currency} transaction ({$this->transaction->transaction_reference}) was rejected ({$this->reason}) and {$amount} {$currency} has been refunded to your wallet.",
        ];
    }
}
