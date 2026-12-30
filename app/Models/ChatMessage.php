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
 * @property bool $is_staff
 * @property string $message plain text
 * @property CarbonImmutable $created_at
 * @property-read Chat $chat
 * @property-read User|null $user
 */
#[Fillable(['user_id', 'is_staff', 'message'])]
class ChatMessage extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_staff' => 'boolean'];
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

    /** @return array{id: int, is_staff: bool, message: string, by: string|null, created_at: string} */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'is_staff' => $this->is_staff,
            'message' => $this->message,
            'by' => $this->is_staff ? $this->user?->name : null,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
