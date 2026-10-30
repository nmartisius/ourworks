<?php

namespace App\Notifications;

use App\Models\Work;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells an author a moderator hid one of their works, and why.
 */
class WorkHidden extends Notification
{
    use Queueable;

    public function __construct(private Work $work) {}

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
            ->subject('Your work "'.$this->work->title.'" has been hidden')
            ->line('A moderator has hidden your work "'.$this->work->title.'". Only you can see it now.')
            ->line('Reason: '.$this->work->hidden_reason)
            ->line('You can still edit or delete it.')
            ->action('View your work', config('app.frontend_url').'/works/'.$this->work->id);
    }
}
