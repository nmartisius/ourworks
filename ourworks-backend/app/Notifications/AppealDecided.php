<?php

namespace App\Notifications;

use App\AppealStatus;
use App\Models\Appeal;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the person who appealed what was decided, and why.
 */
class AppealDecided extends Notification
{
    use Queueable;

    public function __construct(private Appeal $appeal) {}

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
        $subject = $this->appeal->isAboutWork()
            ? 'your hidden work "'.($this->appeal->work?->title ?? 'deleted work').'"'
            : 'your account suspension';
        $outcome = $this->appeal->status === AppealStatus::Granted
            ? ($this->appeal->isAboutWork() ? 'Your appeal was granted, and your work is visible again.' : 'Your appeal was granted, and your suspension has been lifted.')
            : 'Your appeal was reviewed, and the decision stands.';

        return (new MailMessage)
            ->subject('Your appeal about '.$subject)
            ->line($outcome)
            ->line('Reason: '.$this->appeal->decision_note);
    }
}
