<?php

namespace App\Notifications;

use App\Models\UserInvestment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvestmentApprovedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected UserInvestment $investment;

    public function __construct(UserInvestment $investment)
    {
        $this->investment = $investment;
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
            ->subject('Your Investment Has Been Approved!')
            ->view('email.investment_approved', [
                'investment' => $this->investment,
                'user' => $notifiable,
            ]);
    }

    /**
     * Get the array representation for in-app database notifications.
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Investment Approved',
            'message' => "Your ₦" . number_format($this->investment->amount, 2) . " subscription to {$this->investment->plan->name} has been approved and is now active.",
        ];
    }
}
