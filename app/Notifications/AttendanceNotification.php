<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** One in-app notification (and, for important events, an email). */
class AttendanceNotification extends Notification
{
    public function __construct(public array $data)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return $this->data;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->data['title'] . ' — Smart Attendance')
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line($this->data['message']);

        if (! empty($this->data['url'])) {
            $mail->action('Open Smart Attendance', $this->data['url']);
        }

        return $mail->line('This is an automatic message from the Smart Attendance system.');
    }
}
