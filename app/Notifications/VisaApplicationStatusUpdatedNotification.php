<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\VisaApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VisaApplicationStatusUpdatedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected User $user;
    protected VisaApplication $application;
    protected string $status;
    protected ?string $adminNote;

    public function __construct(User $user, VisaApplication $application, string $status, ?string $adminNote = null)
    {
        $this->user = $user;
        $this->application = $application;
        $this->status = $status;
        $this->adminNote = $adminNote;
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
            ->subject("Visa Application Update - {$this->application->application_reference}")
            ->view('email.visa_status_updated', [
                'user'        => $this->user,
                'application' => $this->application,
                'status'      => $formattedStatus,
                'adminNote'   => $this->adminNote,
            ]);
    }

    /**
     * Get the array representation of the notification.
     */
    public function toArray(object $notifiable): array
    {
        $formattedStatus = str_replace('_', ' ', strtoupper($this->status));

        return [
            'title'                 => 'Visa Application Status Updated',
            'message'               => "Your visa application ({$this->application->application_reference}) status has been updated to {$formattedStatus}.",
            'application_reference' => $this->application->application_reference,
            'status'                => $this->status,
            'admin_note'            => $this->adminNote,
        ];
    }
}
