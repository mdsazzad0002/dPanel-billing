<?php

namespace App\Models;

use App\Enums\TicketStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A live chat with a customer or a visitor. Only App\Services\Support\ChatDesk changes its status.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $token_hash
 * @property string $channel secret name of the WebSocket channel
 * @property string $name
 * @property string $email what a visitor typed is not verified
 * @property int|null $assigned_to
 * @property TicketStatus $status
 * @property CarbonImmutable|null $last_message_at
 * @property-read User|null $user
 * @property-read User|null $assignee
 * @property-read ChatMessage|null $lastMessage
 */
#[Fillable(['user_id', 'token_hash', 'channel', 'name', 'email', 'assigned_to', 'status', 'last_message_at'])]
#[Hidden(['token_hash', 'channel'])]
class Chat extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => TicketStatus::class, 'last_message_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<ChatMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    /** @return HasOne<ChatMessage, $this> */
    public function lastMessage(): HasOne
    {
        return $this->hasOne(ChatMessage::class)->latestOfMany();
    }
}
