<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the new address, to prove its owner asked for the change.
 */
class ConfirmEmailChange extends Notification
{
    use Queueable;

    public function __construct(private string $url) {}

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
            ->subject('Confirm your new '.config('app.name').' email address')
            ->line('Someone asked to use this address for their '.config('app.name').' account.')
            ->action('Confirm this address', $this->url)
            ->line('The link works for 60 minutes. If you did not ask for this, ignore this email.');
    }
}
