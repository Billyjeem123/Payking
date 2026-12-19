<?php

namespace App\Notifications;

use App\Models\PassportApplicationStage;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PassportStageUpdatedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected User $user;
    protected PassportApplicationStage $stage;

    public function __construct(User $user, PassportApplicationStage $stage)
    {
        $this->user = $user;
        $this->stage = $stage;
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
        $formattedStatus = str_replace('_', ' ', strtoupper($this->stage->status));
        $application = $this->stage->application;

        return (new MailMessage)
            ->subject("Passport Application Stage Update - {$this->stage->stage_title}")
            ->view('email.passport_stage_updated', [
                'user'            => $this->user,
                'application'     => $application,
                'stage'           => $this->stage,
                'formattedStatus' => $formattedStatus,
            ]);
    }

    /**
     * Get the array representation of the notification.
     */
    public function toArray(object $notifiable): array
    {
        $formattedStatus = str_replace('_', ' ', strtoupper($this->stage->status));
        $application = $this->stage->application;

        return [
            'title'                 => "Passport Stage: {$this->stage->stage_title}",
            'message'               => "Your passport application stage '{$this->stage->stage_title}' has been updated to {$formattedStatus}.",
            'application_reference' => $application->application_reference ?? $application->id,
            'stage_id'              => $this->stage->id,
            'stage_title'           => $this->stage->stage_title,
            'stage_description'     => $this->stage->stage_description,
            'status'                => $this->stage->status,
        ];
    }
}
