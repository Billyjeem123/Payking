<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use App\Models\TransactionLog;

class QuidaxSwapFailed extends Notification  implements  ShouldQueue{
    use Queueable;

    protected $transaction;
    protected $fromCurrency;
    protected $toCurrency;
    protected $fromAmount;

    public function __construct(TransactionLog $transaction, string $fromCurrency, string $toCurrency, $fromAmount)
    {
        $this->transaction  = $transaction;
        $this->fromCurrency = strtoupper($fromCurrency);
        $this->toCurrency   = strtoupper($toCurrency);
        $this->fromAmount   = $fromAmount;
    }

    public function via($notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $fromTicker = strtoupper($this->fromCurrency);
        $toTicker   = strtoupper($this->toCurrency);

        return (new MailMessage)
            ->error()
            ->subject("Swap Failed: {$this->fromAmount} {$fromTicker} → {$toTicker}")
            ->greeting("Hello {$notifiable->first_name},")
            ->view('email.quidax_swap_failed', [
                'transaction'  => $this->transaction,
                'fromAmount'   => $this->fromAmount,
                'fromCurrency' => $this->fromCurrency,
                'toCurrency'   => $this->toCurrency,
                'reason'       => $this->reason ?? 'Swap execution failed or expired',
            ]);
    }


    public function toArray($notifiable): array
    {
        return [
            'title'              => 'Asset Swap Failed',
            'message'            => "Your swap of {$this->fromAmount} {$this->fromCurrency} to {$this->toCurrency} failed. Your funds have been completely refunded.",
            'type'               => 'crypto_swap_failed'
        ];
    }
}
