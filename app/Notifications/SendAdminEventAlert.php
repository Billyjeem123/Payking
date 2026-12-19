<?php
namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SendAdminEventAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $eventName,
        public string $message,
        public array $context = []
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("[EVENT ALERT] {$this->eventName}")
            ->line("An event occurred on the server:")
            ->line("**Message:** {$this->message}");

        if (!empty($this->context)) {
            $mail->line("**Context:**")
                ->line(json_encode($this->context, JSON_PRETTY_PRINT));
        }

        return $mail;
    }
}
