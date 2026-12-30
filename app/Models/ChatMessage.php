<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $chat_id
 * @property int|null $user_id
 * @property bool $is_staff the side that answers, also when it is the AI
 * @property bool $is_ai
 * @property string $message plain text
 * @property CarbonImmutable $created_at
 * @property-read Chat $chat
 * @property-read User|null $user
 */
#[Fillable(['user_id', 'is_staff', 'is_ai', 'message'])]
class ChatMessage extends Model
{
    /** @var array<string, mixed> */
    protected $attributes = ['is_ai' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_staff' => 'boolean', 'is_ai' => 'boolean'];
    }

    /** @return BelongsTo<Chat, $this> */
    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array{id: int, is_staff: bool, is_ai: bool, message: string, by: string|null, created_at: string} */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'is_staff' => $this->is_staff,
            'is_ai' => $this->is_ai,
            'message' => $this->message,
            'by' => $this->is_ai ? 'AI assistant' : ($this->is_staff ? $this->user?->name : null),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
