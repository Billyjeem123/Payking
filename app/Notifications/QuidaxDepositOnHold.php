<?php


namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use App\Models\TransactionLog;

class QuidaxDepositOnHold extends Notification implements ShouldQueue
{
    use Queueable;

    public TransactionLog $transaction;
    public array $payload;

    /**
     * Create a new notification instance.
     */
    public function __construct(TransactionLog $transaction, array $payload)
    {
        $this->afterCommit();
        $this->transaction = $transaction;
        $this->payload = $payload;
    }

    /**
     * Get the notification's delivery channels.
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $currencyTicker = strtoupper($this->transaction->currency);

        return (new MailMessage)
            ->subject("Action Required: Deposit On Hold ({$this->transaction->amount} {$currencyTicker})")
            ->greeting("Hello {$notifiable->first_name},")
            ->view('email.quidax_deposit_on_hold', [
                'payload' => $this->payload,
                'transaction' => $this->transaction,
            ]);
    }

    /**
     * Get the array representation of the notification for dashboard lists.
     */
    public function toArray(object $notifiable): array
    {
        $currencyTicker = strtoupper($this->transaction->currency);

        return [
            'title' => "{$currencyTicker} Deposit Intercepted",
            'message' => "Your inbound deposit of {$this->transaction->amount} {$currencyTicker} is below the network minimum floor limit.",

        ];
    }
}
