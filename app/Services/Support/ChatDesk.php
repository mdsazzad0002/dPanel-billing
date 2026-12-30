<?php

namespace App\Services\Support;

use App\Enums\TicketStatus;
use App\Events\ChatChanged;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\User;
use App\Notifications\ChatNeedsAnswer;
use App\Support\StaffAlert;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Starts, answers and closes live chats, and tells the other side at once. */
class ChatDesk
{
    private const ONLINE_KEY = 'chat.staff_online';

    /** The chat page of the staff asks for news every 45 seconds. */
    private const ONLINE_SECONDS = 120;

    /** @param string|null $token of a visitor who is not logged in */
    public function start(string $name, string $email, ?User $user = null, ?string $token = null): Chat
    {
        return Chat::query()->create([
            'user_id' => $user?->id, 'token_hash' => $token === null ? null : self::hash($token),
            'channel' => Str::random(40), 'name' => $name, 'email' => $email,
            // Answered: the first message opens it, and that is when the staff hears of it.
            'status' => TicketStatus::Answered,
        ]);
    }

    public function find(?User $user, ?string $token): ?Chat
    {
        $own = $user === null ? null : Chat::query()->where('user_id', $user->id)->latest('id')->first();

        return $own ?? ($token === null ? null : Chat::query()->whereNull('user_id')->where('token_hash', self::hash($token))->first());
    }

    /** Also opens a closed chat again. */
    public function writeAsCustomer(Chat $chat, string $message): ChatMessage
    {
        $isNew = $chat->status !== TicketStatus::Open;
        $written = $this->write($chat, $chat->user, false, $message, TicketStatus::Open);
        if ($isNew && ! $this->isStaffOnline()) {
            StaffAlert::send(new ChatNeedsAnswer($chat));
        }

        return $written;
    }

    public function writeAsStaff(Chat $chat, User $staff, string $message): ChatMessage
    {
        // Who answers first keeps it.
        $chat->assigned_to ??= $staff->id;

        return $this->write($chat, $staff, true, $message, TicketStatus::Answered);
    }

    public function close(Chat $chat): void
    {
        $chat->update(['status' => TicketStatus::Closed]);
        $this->tell(new ChatChanged($chat));
    }

    public function staffIsHere(): void
    {
        Cache::put(self::ONLINE_KEY, true, self::ONLINE_SECONDS);
    }

    public function isStaffOnline(): bool
    {
        return Cache::has(self::ONLINE_KEY);
    }

    private function write(Chat $chat, ?User $by, bool $isStaff, string $message, TicketStatus $status): ChatMessage
    {
        $written = DB::transaction(function () use ($chat, $by, $isStaff, $message, $status): ChatMessage {
            $chat->update(['status' => $status, 'last_message_at' => now()]);

            return $chat->messages()->create(['user_id' => $by?->id, 'is_staff' => $isStaff, 'message' => $message]);
        });
        $this->tell(new ChatChanged($chat, $written));

        return $written;
    }

    /** The message is saved. When the WebSocket server is down, the other side finds it a few seconds later. */
    private function tell(ChatChanged $event): void
    {
        rescue(fn () => event($event));
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
