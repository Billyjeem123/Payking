<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SendOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public $otp;
    public ?User $user;

    public function __construct($otp, ?User $user = null)
    {
        $this->otp = $otp;
        $this->user = $user;
    }

    public function build()
    {
        return $this->subject('Your Verification Code')
            ->view('email.otp_code')
            ->with([
                'otp' => $this->otp,
                'user' => $this->user,
                'appName' => config('app.name', 'PayKing'),
                'supportEmail' => config('mail.from.address', 'support@paykingweb.com'),
            ]);
    }
}
