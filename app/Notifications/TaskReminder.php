<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TaskReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private string $title, private string $due) {}

    public function via(): array { return ['mail']; }

    public function toMail(): MailMessage
    {
        return (new MailMessage)->subject('Reminder: '.$this->title)
            ->line($this->title)->line($this->due ? 'Due '.$this->due : 'No due date.')
            ->action('Open tasks', url('/').'/#/tasks');
    }
}
