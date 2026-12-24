<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PlatformAdminLoginCode extends Notification
{
    use Queueable;

    public function __construct(public readonly string $code, public readonly int $expiresInMinutes)
    {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your admin sign-in code')
            ->greeting('Admin sign-in code')
            ->line('Use this code to finish signing in to the platform admin panel:')
            ->line($this->code)
            ->line('The code expires in '.$this->expiresInMinutes.' minutes.')
            ->line('If you did not try to sign in, change your password now.');
    }
}
