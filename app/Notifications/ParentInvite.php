<?php

namespace App\Notifications;

use App\Services\AccountSetup;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A student invited their parent or guardian to make a parent portal account. */
class ParentInvite extends Notification
{
    public function __construct(public string $url, public string $studentName, public string $school) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('accounts.mail_invite_subject', ['school' => $this->school]))
            ->line(__('accounts.mail_invite_body', ['name' => $this->studentName]))
            ->action(__('accounts.create_account'), $this->url)
            ->line(__('accounts.mail_expires', ['days' => AccountSetup::DAYS]));
    }
}
