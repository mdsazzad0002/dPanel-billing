<?php

namespace App\Notifications;

use App\Models\Chat;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ChatNeedsAnswer extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Chat $chat)
    {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** What the visitor typed is not in it: anybody can start a chat. */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject("Live chat #{$this->chat->id} waits for an answer")
            ->line('Someone wrote in the live chat while nobody was there to answer.')
            ->action('Open chat', route('admin.chats.show', $this->chat));
    }
}
