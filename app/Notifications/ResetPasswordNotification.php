<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Password reset email (sent to the address on file from the main system). */
class ResetPasswordNotification extends Notification
{
    public function __construct(public string $token)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]);
        $minutes = config('auth.passwords.users.expire', 30);

        return (new MailMessage)
            ->subject('Reset your Smart Attendance password')
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('We received a request to reset the password for your Smart Attendance account (' . $notifiable->id_number . ').')
            ->action('Reset password', $url)
            ->line("This link expires in {$minutes} minutes and can only be used once.")
            ->line("If you didn't ask to reset your password, you can ignore this email — your password won't change.");
    }
}
