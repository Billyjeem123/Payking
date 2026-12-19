<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use App\Models\TransactionLog;

class QuidaxSwapSuccessful extends Notification implements  ShouldQueue
{
    use Queueable;

    protected $transaction;
    protected $fromCurrency;
    protected $toCurrency;
    protected $fromAmount;
    protected $toAmount;

    public function __construct(TransactionLog $transaction, string $fromCurrency, string $toCurrency, float $fromAmount, float $toAmount)
    {
        $this->transaction  = $transaction;
        $this->fromCurrency = strtoupper($fromCurrency);
        $this->toCurrency   = strtoupper($toCurrency);
        $this->fromAmount   = $fromAmount;
        $this->toAmount     = $toAmount;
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
            ->subject("Swap Successful: {$this->fromAmount} {$fromTicker} → {$this->toAmount} {$toTicker}")
            ->greeting("Hello {$notifiable->first_name},")
            ->view('email.quidax_swap_successful', [
                'transaction' => $this->transaction,
                'fromAmount'  => $this->fromAmount,
                'toAmount'    => $this->toAmount,
                'fromCurrency'=> $this->fromCurrency,
                'toCurrency'  => $this->toCurrency,
            ]);
    }



    public function toArray($notifiable): array
    {
        return [
            'title'              => 'Asset Swap Successful',
            'message'            => "You have successfully swapped {$this->fromAmount} {$this->fromCurrency} for {$this->toAmount} {$this->toCurrency}.",
            'type'               => 'crypto_swap'
        ];
    }
}
