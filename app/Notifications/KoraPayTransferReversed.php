<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;


class KoraPayTransferReversed extends Notification
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public  $transaction;

    /**

    /**
     * Create a new notification instance.
     */
    public function __construct($transaction)
    {
        $this->transaction = $transaction;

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

        return (new MailMessage)
            ->subject('Transaction Notification')
            ->greeting("Hello {$notifiable->first_name},")
            ->view('email.korapay_payment_reversed', [
                'amount' =>  number_format($this->transaction->amount, 2)
            ]);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return
            [
                'title' => 'Payment Reversed',
                'message' => 'Your payment of ₦' . number_format($this->transaction->amount, 2)   .  ' has been reversed. Amount refunded to your wallet.',
            ];
    }
}
