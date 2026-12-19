<?php

namespace App\Notifications;

use App\Models\TransactionLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BreetDepositFlaggedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public TransactionLog $transaction;
    public array $details;

    public function __construct(TransactionLog $transaction, array $details = [])
    {
        $this->transaction = $transaction;
        $this->details = $details;
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $asset = strtoupper((string) ($this->details['asset'] ?? 'CRYPTO'));
        $cryptoAmount = $this->cleanNumber($this->details['crypto_amount'] ?? '0');
        $amountUsd = number_format((float) ($this->details['amount_usd'] ?? 0), 2);
        $subStatus = strtolower((string) ($this->details['sub_status'] ?? 'flagged'));
        $address = (string) ($this->details['destination_address'] ?? '');

        if ($subStatus === 'under_review') {
            return (new MailMessage)
                ->subject("Crypto Deposit Under Review ({$cryptoAmount} {$asset})")
                ->greeting("Hello {$notifiable->first_name},")
                ->line("We received your deposit of {$cryptoAmount} {$asset} (\${$amountUsd}), and it is currently undergoing routine compliance verification.")
                ->line('No action is required from you right now. You will be notified as soon as the review is complete and your funds are credited.');
        }

        $topupCrypto = $this->cleanNumber($this->details['topup_crypto_amount'] ?? '');
        $balanceRemaining = number_format((float) ($this->details['balance_remaining_usd'] ?? 0), 2);

        $topupLine = $topupCrypto !== ''
            ? "To release and credit your funds automatically with zero resolution fee, please send at least {$topupCrypto} more {$asset} (approx. \${$balanceRemaining} USD) to the same deposit address."
            : "To release and credit your funds automatically, please send at least \${$balanceRemaining} USD worth of {$asset} to the same deposit address.";

        $mail = (new MailMessage)
            ->subject("Action Required: {$asset} Deposit Below Minimum")
            ->greeting("Hello {$notifiable->first_name},")
            ->line("We received your deposit of {$cryptoAmount} {$asset} (\${$amountUsd} USD), which is currently on hold because it is below the minimum deposit amount.")
            ->line($topupLine);

        if ($address !== '') {
            $mail->line("Deposit Address: {$address}");
        }

        return $mail->line('Once the combined deposit reaches the minimum threshold, your funds will be credited automatically.');
    }

    public function toArray(object $notifiable): array
    {
        $asset = strtoupper((string) ($this->details['asset'] ?? 'CRYPTO'));
        $cryptoAmount = $this->cleanNumber($this->details['crypto_amount'] ?? '0');
        $amountUsd = number_format((float) ($this->details['amount_usd'] ?? 0), 2);
        $subStatus = strtolower((string) ($this->details['sub_status'] ?? 'flagged'));

        if ($subStatus === 'under_review') {
            return [
                'title'          => 'Crypto Deposit Under Review',
                'message'        => "Your {$cryptoAmount} {$asset} (\${$amountUsd}) deposit is undergoing routine compliance review. We'll notify you once it completes.",
                'type'           => 'crypto_deposit_flagged',
                'sub_status'     => 'under_review',
                'transaction_id' => $this->transaction->id,
                'reference'      => $this->transaction->transaction_reference,
            ];
        }

        $topupCrypto = $this->cleanNumber($this->details['topup_crypto_amount'] ?? '');
        $balanceRemaining = number_format((float) ($this->details['balance_remaining_usd'] ?? 0), 2);

        $message = $topupCrypto !== ''
            ? "Your {$cryptoAmount} {$asset} (\${$amountUsd}) deposit is below the minimum. Send at least {$topupCrypto} more {$asset} (~\${$balanceRemaining}) to the same address to release your funds."
            : "Your {$cryptoAmount} {$asset} (\${$amountUsd}) deposit is below the minimum. Top up at least \${$balanceRemaining} in {$asset} to the same address to release your funds.";

        return [
            'title'                 => 'Deposit Held (Below Minimum)',
            'message'               => $message,
            'type'                  => 'crypto_deposit_flagged',
            'sub_status'            => 'flagged',
            'transaction_id'        => $this->transaction->id,
            'reference'             => $this->transaction->transaction_reference,
            'balance_remaining_usd' => $balanceRemaining,
            'topup_crypto_amount'   => $topupCrypto,
            'destination_address'   => $this->details['destination_address'] ?? null,
        ];
    }

    private function cleanNumber(mixed $val): string
    {
        if ($val === null || $val === '') {
            return '';
        }
        $str = (string) $val;
        if (!is_numeric($str)) {
            return $str;
        }
        return str_contains($str, '.') ? rtrim(rtrim($str, '0'), '.') : $str;
    }
}
