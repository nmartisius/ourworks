<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells an account owner it has been suspended, for how long, and why.
 */
class AccountSuspended extends Notification
{
    use Queueable;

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
        /** @var User $notifiable */
        $until = $notifiable->suspended_until
            ? 'until '.$notifiable->suspended_until->toDayDateTimeString().' UTC'
            : 'until a moderator lifts it';

        return (new MailMessage)
            ->subject('Your '.config('app.name').' account has been suspended')
            ->line("Your account has been suspended {$until}.")
            ->line('Reason: '.$notifiable->suspension_reason)
            ->line('While suspended you can still sign in, read, and delete your own works, but not post or edit anything.');
    }
}
