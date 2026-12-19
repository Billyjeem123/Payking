<?php

namespace App\Notifications;

use App\Models\TransactionLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QuidaxDepositSuccessful extends Notification implements ShouldQueue
{
    use Queueable;

    public TransactionLog $transaction;
    public array $payload;

    /**
     * Create a new notification instance.
     */
    public function __construct(TransactionLog $transaction, array $payload)
    {
        $this->transaction = $transaction;
        $this->payload = $payload;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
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
        # Dynamically grab the uppercase currency ticker (e.g., USDT, TRX, BTC)
        $currencyTicker = strtoupper($this->transaction->currency);

        return (new MailMessage)
            ->subject("Deposit Confirmed: {$this->transaction->amount} {$currencyTicker}")
            ->greeting("Hello {$notifiable->first_name},")
            ->view('email.quidax_deposit_successful', [
                'payload'     => $this->payload,
                'transaction' => $this->transaction,
            ]);
    }

    /**
     * Get the array representation of the notification saved to the in-app database.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $currencyTicker = strtoupper($this->transaction->currency);

        return [
            'title' => 'Crypto Deposit Confirmed',
            'message' => "Your wallet has been credited with {$this->transaction->amount} {$currencyTicker}.",

        ];
    }
}
