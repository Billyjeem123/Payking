<?php

namespace App\Notifications;

use App\Models\UserInvestment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvestmentRejectedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected UserInvestment $investment;
    protected string $refundReference;

    public function __construct(UserInvestment $investment, string $refundReference)
    {
        $this->investment = $investment;
        $this->refundReference = $refundReference;
    }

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
            ->subject('Investment Subscription Update - Request Declined')
            ->view('email.investment_rejected', [
                'investment' => $this->investment,
                'refundReference' => $this->refundReference,
                'user' => $notifiable,
            ]);
    }

    /**
     * Get the array representation for in-app database notifications.
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Investment Request Declined & Capital Refunded',
            'message' => "Your ₦" . number_format($this->investment->amount, 2) . " investment request ({$this->investment->reference}) was declined. The full amount has been refunded to your wallet.",
        ];
    }
}
