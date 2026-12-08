<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Emails the code of the app's forgot-password screen (§4.1).
 */
class PasswordResetCode extends Notification
{
    public function __construct(public string $code, public int $minutes) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your GODGY password reset code'))
            ->line(__('Use this code to reset your password:'))
            ->line('**' . $this->code . '**')
            ->line(__('The code expires in :minutes minutes. If you did not ask for it, ignore this email.', ['minutes' => $this->minutes]));
    }
}
