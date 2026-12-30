<?php

namespace App\Events;

use App\Models\Chat;
use App\Models\ChatMessage;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** A new message, or a chat that was closed. Not queued: cron works through the queue once a minute. */
class ChatChanged implements ShouldBroadcastNow
{
    public function __construct(private readonly Chat $chat, private readonly ?ChatMessage $message = null) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [new Channel("chat.{$this->chat->channel}"), new PrivateChannel('support')];
    }

    public function broadcastAs(): string
    {
        return 'chat.changed';
    }

    /** @return array<string, mixed> the visitor gets this too */
    public function broadcastWith(): array
    {
        return ['chat_id' => $this->chat->id, 'status' => $this->chat->status->value, 'message' => $this->message?->present()];
    }
}
