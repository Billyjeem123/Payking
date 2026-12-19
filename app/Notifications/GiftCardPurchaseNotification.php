<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class GiftCardPurchaseNotification extends Notification implements  ShouldQueue
{
    use Queueable;

    public $transaction;
    public string $status;
    public array $webhookData;

    public function __construct($transaction, string $status, ?array $webhookData = [])
    {
        $this->transaction = $transaction;
        $this->status      = $status;
        $this->webhookData = $webhookData ?? []; // service may return null
    }

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /**
     * Sogo may return the payload directly or wrapped in a "data" key.
     */
    protected function details(): array
    {
        $d = $this->webhookData;

        return is_array($d['data'] ?? null) ? $d['data'] : $d;
    }

    /**
     * Normalised list of [number, pin, url] for each card in the order.
     */
    public function giftCardCodes(): array
    {
        $raw = $this->details()['gift_card_codes'] ?? [];

        return collect($raw)
            ->map(fn ($c) => [
                'number' => $c['cardNumber'] ?? $c['card_number'] ?? $c['code'] ?? null,
                'pin'    => $c['pinCode'] ?? $c['pin_code'] ?? $c['pin'] ?? null,
                'url'    => $c['redemptionLink'] ?? $c['redemption_link'] ?? $c['claimUrl'] ?? null,
            ])
            ->filter(fn ($c) => $c['number'] || $c['pin'] || $c['url'])
            ->values()
            ->all();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $details  = $this->details();
        $metadata = $details['metadata'] ?? [];

        $subject = $this->status === 'success'
            ? 'Your Gift Card is Ready!'
            : 'Gift Card Order Failed & Refunded';

        return (new MailMessage)
            ->subject($subject)
            ->greeting("Hello {$notifiable->first_name},")
            ->view('email.gift_card_purchase_status', [
                'transaction'   => $this->transaction,
                'status'        => $this->status,
                'user'          => $notifiable,
                'codes'         => $this->giftCardCodes(),
                'brand'         => $metadata['brand'] ?? null,
                'faceValue'     => $metadata['amount'] ?? null,
                'faceCurrency'  => $metadata['currency'] ?? null,
                'quantity'      => $metadata['quantity'] ?? null,
                'failureReason' => $details['failure_reason']
                    ?? $this->webhookData['failure_reason']
                        ?? $this->webhookData['reason']
                        ?? null,
            ]);
    }

    /**
     * Stored in the notifications table, so never put card codes here.
     */
    public function toArray(object $notifiable): array
    {
        $amount   = number_format($this->transaction->amount, 2);
        $cardName = $this->details()['metadata']['brand']
            ?? $this->transaction->payload['product_name']
            ?? 'Gift Card';

        if ($this->status === 'success') {
            return [
                'title'   => 'Gift Card Delivered',
                'message' => "Your {$cardName} order of ₦{$amount} was successful. Check your email or transaction history to view your code.",
                'type'    => 'gift_card_buy_success',
            ];
        }

        return [
            'title'   => 'Gift Card Order Refunded',
            'message' => "Your {$cardName} order of ₦{$amount} failed and has been fully refunded to your NGN wallet.",
            'type'    => 'gift_card_buy_refunded',
        ];
    }
}
