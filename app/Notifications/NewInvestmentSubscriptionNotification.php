<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\UserInvestment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewInvestmentSubscriptionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected User $user;
    protected UserInvestment $investment;

    public function __construct(User $user, UserInvestment $investment)
    {
        $this->user = $user;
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
            ->subject('New Investment Subscription Pending Approval')
            ->view('email.admin_new_investment_subscription', [
                'user' => $this->user,
                'investment' => $this->investment,
                'admin' => $notifiable,
            ]);
    }

    /**
     * Get the array representation of the notification.
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'New Investment Pending Approval',
            'message' => "User {$this->user->name} subscribed to {$this->investment->plan->name} with ₦" . number_format($this->investment->amount, 2) . ". Ref: {$this->investment->reference}",
            'amount' => $this->investment->amount,
        ];
    }
}
