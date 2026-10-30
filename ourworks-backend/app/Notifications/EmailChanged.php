<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the old address after a change, so an owner learns if someone
 * else took over their account.
 */
class EmailChanged extends Notification
{
    use Queueable;

    public function __construct(private string $maskedNewEmail) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your '.config('app.name').' email address was changed')
            ->line('The email address on your '.config('app.name').' account was changed to '.$this->maskedNewEmail.'.')
            ->line('If you did not do this, please contact us right away.');
    }
}
