<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A temporary password set by the school office. Sent right away; the person must change it at sign-in. */
class TemporaryPassword extends Notification
{
    public function __construct(public string $password, public string $school) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->school.': your temporary password')
            ->line('The school office reset your password.')
            ->line('Temporary password: '.$this->password)
            ->line('You will be asked to choose a new password when you sign in.')
            ->action('Sign in', route('login'));
    }
}
