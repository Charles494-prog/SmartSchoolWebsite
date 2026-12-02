<?php

namespace App\Notifications;

use App\Services\AccountSetup;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** One-time link for a student to choose their password (sent to the guardian for young learners). */
class AccountSetupLink extends Notification
{
    public function __construct(public string $url, public ?string $code, public string $studentNo, public string $firstName, public bool $forGuardian, public string $school) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject(__('accounts.mail_setup_subject', ['school' => $this->school]));
        if ($this->forGuardian) {
            $m->line(__('accounts.mail_setup_for_child', ['name' => $this->firstName]));
        }
        $m->line(__('accounts.mail_setup_body', ['no' => $this->studentNo]))->action(__('accounts.set_password'), $this->url);
        if ($this->code) {
            $m->line(__('accounts.mail_setup_code', ['code' => $this->code]));
        }

        return $m->line(__('accounts.mail_expires', ['days' => AccountSetup::DAYS]));
    }
}
