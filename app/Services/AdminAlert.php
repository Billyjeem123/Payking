<?php
namespace App\Services;

use App\Notifications\SendAdminEventAlert;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class AdminAlert
{
    /**
     * Send an instant event notification to admin.
     *
     * @param string $event Short name or slug for the event
     * @param string $message Detailed description of what happened
     * @param array $context Additional context data (IDs, payloads, errors)
     * @param string|null $recipient Optional override for recipient email
     */
    public static function notify(
        string $event,
        string $message,
        array $context = [],
        ?string $recipient = null
    ): void {
            $targetEmail = $recipient ?? config('admin_alert_email', config('mail.from.address'));

        try {
            Notification::route('mail', $targetEmail)
                ->notify(new SendAdminEventAlert(
                    eventName: $event,
                    message: $message,
                    context: $context
                ));
        } catch (\Throwable $e) {
            // Log failure so mail exceptions don't crash your main business logic
            Log::error("Failed to send admin alert [{$event}]: " . $e->getMessage(), [
                'event'   => $event,
                'context' => $context,
            ]);
        }
    }
}
