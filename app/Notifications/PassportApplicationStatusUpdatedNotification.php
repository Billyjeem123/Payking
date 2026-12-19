<?php

namespace App\Notifications;

use App\Models\PassportApplication;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PassportApplicationStatusUpdatedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected User $user;
    protected PassportApplication $application;
    protected string $status;
    protected ?string $remarks;

    public function __construct(User $user, PassportApplication $application, string $status, ?string $remarks = null)
    {
        $this->user = $user;
        $this->application = $application;
        $this->status = $status;
        $this->remarks = $remarks;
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
        $formattedStatus = str_replace('_', ' ', strtoupper($this->status));

        return (new MailMessage)
            ->subject("Passport Application Update - " . ($this->application->application_reference ?? $this->application->id))
            ->view('email.passport_status_updated', [
                'user'        => $this->user,
                'application' => $this->application,
                'status'      => $formattedStatus,
                'remarks'     => $this->remarks,
            ]);
    }

    /**
     * Get the array representation of the notification.
     */
    public function toArray(object $notifiable): array
    {
        $formattedStatus = str_replace('_', ' ', strtoupper($this->status));

        return [
            'title'                 => 'Passport Application Status Updated',
            'message'               => "Your passport application (" . ($this->application->application_reference ?? $this->application->id) . ") status has been updated to {$formattedStatus}.",
            'application_reference' => $this->application->application_reference ?? $this->application->id,
            'status'                => $this->status,
            'remarks'               => $this->remarks,
        ];
    }
}
