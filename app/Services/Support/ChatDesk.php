<?php

namespace App\Services\Support;

use App\Enums\TicketStatus;
use App\Events\ChatChanged;
use App\Jobs\AnswerChat;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\User;
use App\Notifications\ChatNeedsAnswer;
use App\Support\AiSettings;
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

    /** No chat needs more of them in a day; it also ends a game with the AI. */
    private const AI_ANSWERS = 40;

    /**
     * @param  string|null  $token  of a visitor who is not logged in
     * @param  array<string, string|null>  $visitor  from App\Support\Visitor
     */
    public function start(string $name, string $email, ?User $user = null, ?string $token = null, array $visitor = []): Chat
    {
        return Chat::query()->create([
            ...$visitor,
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
        if ($this->hasAi($chat)) {
            AnswerChat::dispatchAfterResponse($chat, $written);
        } elseif ($isNew) {
            $this->alertStaff($chat);
        }

        return $written;
    }

    public function writeAsStaff(Chat $chat, User $staff, string $message): ChatMessage
    {
        // Who answers first keeps it.
        $chat->assigned_to ??= $staff->id;
        $chat->needs_human = true;

        return $this->write($chat, $staff, true, $message, TicketStatus::Answered);
    }

    /** Whether the AI answers in this chat: not once a person did, or has to. */
    public function hasAi(Chat $chat): bool
    {
        return ! $chat->needs_human && AiSettings::answersChats($this->isStaffOnline())
            && $chat->messages()->where('is_ai', true)->where('created_at', '>=', now()->startOfDay())->count() < self::AI_ANSWERS;
    }

    public function isLastWord(Chat $chat, ChatMessage $message): bool
    {
        return (int) $chat->messages()->max('id') === $message->id;
    }

    /** Nothing when somebody wrote while the AI was thinking. */
    public function writeAsAi(Chat $chat, ChatMessage $question, string $text, bool $needsHuman): void
    {
        $written = DB::transaction(function () use ($chat, $question, $text, $needsHuman): ?ChatMessage {
            $chat->setRawAttributes(Chat::query()->lockForUpdate()->findOrFail($chat->id)->getAttributes(), true);
            if ($chat->needs_human || $chat->status === TicketStatus::Closed || ! $this->isLastWord($chat, $question)) {
                return null;
            }
            $chat->update(['status' => $needsHuman ? TicketStatus::Open : TicketStatus::Answered, 'needs_human' => $needsHuman, 'last_message_at' => now()]);

            return $chat->messages()->create(['is_staff' => true, 'is_ai' => true, 'message' => $text !== '' ? $text : __('A colleague will answer you here.')]);
        });
        if ($written !== null) {
            $this->tell(new ChatChanged($chat, $written));
        }
        if ($needsHuman && $written !== null) {
            $this->alertStaff($chat);
        }
    }

    /** The AI could not answer. */
    public function callHuman(Chat $chat): void
    {
        if (Chat::query()->whereKey($chat->id)->where('needs_human', false)->update(['needs_human' => true]) === 1) {
            $this->alertStaff($chat->refresh());
        }
    }

    public function close(Chat $chat): void
    {
        $chat->update(['status' => TicketStatus::Closed, 'needs_human' => false]);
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

    private function alertStaff(Chat $chat): void
    {
        if (! $this->isStaffOnline()) {
            StaffAlert::send(new ChatNeedsAnswer($chat));
        }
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
