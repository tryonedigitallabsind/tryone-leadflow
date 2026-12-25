<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class Invited extends Notification
{
    public function __construct(private string $organization, private string $link) {}

    public function via(): array { return ['mail']; }

    public function toMail(): MailMessage
    {
        return (new MailMessage)->subject('Invitation to '.$this->organization)
            ->line('You have been invited to join '.$this->organization.' on LeadFlow.')
            ->action('Accept invitation', $this->link)->line('The link expires in 7 days.');
    }
}
