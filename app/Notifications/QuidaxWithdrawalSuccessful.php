<?php

namespace App\Notifications;

use App\Models\TransactionLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QuidaxWithdrawalSuccessful extends Notification implements  ShouldQueue
{
    use Queueable;

    protected TransactionLog $transaction;
    protected array $payload;

    protected string $withdrawalId;
    protected string $reference;
    protected float $amount;
    protected float $fee;
    protected float $total;
    protected string $currency;
    protected string $status;
    protected ?string $txHash;
    protected ?string $doneAt;
    protected string $address;
    protected ?string $walletBalance;

    public function __construct(TransactionLog $transaction, array $payload)
    {
        $this->transaction = $transaction;
        $this->payload     = $payload;

        $this->withdrawalId = $payload['id'] ?? '';
        $this->reference    = $payload['reference'] ?? '';
        $this->amount       = (float) ($payload['amount'] ?? 0);
        $this->fee          = (float) ($payload['fee'] ?? 0);
        $this->total        = (float) ($payload['total'] ?? 0);
        $this->currency     = strtoupper($payload['currency'] ?? '');
        $this->status       = $payload['status'] ?? '';
        $this->txHash       = $payload['txid'] ?? null;
        $this->doneAt       = $payload['done_at'] ?? null;
        $this->address      = $payload['recipient']['details']['address'] ?? 'N/A';
        $this->walletBalance = $payload['wallet']['balance'] ?? null;
    }

    public function via($notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Withdrawal Successful: {$this->amount} {$this->currency}")
            ->view('email.quidax_withdrawal_successful', [
                'transaction'   => $this->transaction,
                'withdrawalId'  => $this->withdrawalId,
                'reference'     => $this->reference,
                'amount'        => $this->amount,
                'fee'           => $this->fee,
                'total'         => $this->total,
                'currency'      => $this->currency,
                'status'        => $this->status,
                'address'       => $this->address,
                'txHash'        => $this->txHash,
                'doneAt'        => $this->doneAt,
                'walletBalance' => $this->walletBalance,
            ]);
    }

    public function toArray($notifiable): array
    {
        return [
            'title' => 'Crypto Withdrawal Successful',

            'message' => sprintf(
                'Your withdrawal of %.8f %s to %s was completed successfully.',
                $this->amount,
                $this->currency,
                $this->address
            ),

        ];
    }
}
