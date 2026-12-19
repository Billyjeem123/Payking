<?php

namespace App\Notifications;

use App\Models\UserInvestment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvestmentPayoutNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected UserInvestment $investment;
    protected string $payoutReference;

    public function __construct(UserInvestment $investment, string $payoutReference)
    {
        $this->investment = $investment;
        $this->payoutReference = $payoutReference;
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Investment Maturity Payout Processed!')
            ->view('email.investment_payout_successful', [
                'investment' => $this->investment,
                'payoutReference' => $this->payoutReference,
                'user' => $notifiable,
            ]);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Investment Payout Received!',
            'message' => "Your investment ({$this->investment->reference}) has matured. ₦" . number_format($this->investment->expected_total_return, 2) . " (Principal + ROI) has been credited to your wallet.",
            'amount_credited' => $this->investment->expected_total_return,
        ];
    }
}
