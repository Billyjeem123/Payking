<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SogoTransactionNotification extends Notification implements  ShouldQueue
{
    use Queueable;

    public $transaction;
    public string $status;
    public array $webhookData;

    public function __construct($transaction, string $status, array $webhookData = [])
    {
        $this->transaction = $transaction;
        $this->status = $status;
        $this->webhookData = $webhookData;
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = $this->status === 'success'
            ? 'Bill Payment Successful'
            : 'Bill Payment Failed / Refunded';

        return (new MailMessage)
            ->subject($subject)
            ->greeting("Hello {$notifiable->first_name},")
            ->view('email.sogo_transaction_status', [
                'transaction' => $this->transaction,
                'status'      => $this->status,
                'webhookData' => $this->webhookData,
                'user'        => $notifiable
            ]);
    }

    public function toArray(object $notifiable): array
    {
        $amount = number_format($this->transaction->amount, 2);

        if ($this->status === 'success') {
            return [
                'title'   => "Bill Payment Successful",
                'message' => "Your payment of ₦{$amount} for {$this->transaction->description} was successful.",
            ];
        }

        return [
            'title'   => "Bill Payment Refunded",
            'message' => "Your payment of ₦{$amount} failed and has been refunded to your wallet balance.",
        ];
    }
}
