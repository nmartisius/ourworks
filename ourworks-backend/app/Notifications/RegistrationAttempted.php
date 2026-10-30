<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to an existing account when someone tries to register with its email.
 */
class RegistrationAttempted extends Notification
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
        return (new MailMessage)
            ->subject('Someone tried to sign up with your email')
            ->line('Someone just tried to create a new '.config('app.name').' account using this email address, but it already has an account.')
            ->line('If that was you, sign in instead. If you have forgotten your password, you can reset it.')
            ->action('Sign in', config('app.frontend_url').'/login')
            ->line('If it was not you, you can ignore this email. Your account has not been changed.');
    }
}
