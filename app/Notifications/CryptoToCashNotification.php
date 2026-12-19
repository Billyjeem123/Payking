<?php
namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CryptoToCashNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public $transaction;
    public string $status;
    public array $webhookData;

    public function __construct($transaction, string $status = 'success', array $webhookData = [])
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
            ? 'Crypto Deposit Processed Successfully'
            : 'Crypto Deposit Processing Failed';

        return (new MailMessage)
            ->subject($subject)
            ->greeting("Hello {$notifiable->first_name},")
            ->view('email.crypto_to_cash_status', [
                'transaction' => $this->transaction,
                'status'      => $this->status,
                'webhookData' => $this->webhookData,
                'user'        => $notifiable
            ]);
    }

    public function toArray(object $notifiable): array
    {
        $netAmount = number_format((float) $this->transaction->amount, 2);
        $charges   = number_format((float) ($this->transaction->charges ?? 0), 2);

        if ($this->status === 'success') {
            return [
                'title'   => "Crypto Deposit Processed",
                'message' => "Your crypto liquidation was successful. ₦{$netAmount} has been credited (Fee: ₦{$charges}).",
                'type'    => 'crypto_deposit',
            ];
        }

        return [
            'title'   => "Crypto Deposit Failed",
            'message' => "Your crypto liquidation process failed. Please contact support.",
            'type'    => 'crypto_deposit',
        ];
    }
}
