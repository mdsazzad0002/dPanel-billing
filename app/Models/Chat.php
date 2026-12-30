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
 * @property string|null $ip as country, device, browser and platform: at their last message
 * @property string|null $country ISO 3166-1 alpha-2
 * @property string|null $device desktop, mobile or tablet
 * @property string|null $browser
 * @property string|null $platform
 * @property string|null $page where the chat began
 * @property string|null $referrer website that they came from
 * @property bool $needs_human the AI keeps quiet until it is closed
 * @property int|null $assigned_to
 * @property TicketStatus $status
 * @property CarbonImmutable|null $last_message_at
 * @property-read User|null $user
 * @property-read User|null $assignee
 * @property-read ChatMessage|null $lastMessage
 */
#[Fillable(['user_id', 'token_hash', 'channel', 'name', 'email', 'ip', 'country', 'device', 'browser', 'platform', 'page', 'referrer', 'assigned_to', 'status', 'needs_human', 'last_message_at'])]
#[Hidden(['token_hash', 'channel'])]
class Chat extends Model
{
    /** After so many days without a message the IP address is removed. */
    public const KEEP_IP_DAYS = 365;

    /** @var array<string, mixed> */
    protected $attributes = ['needs_human' => false];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => TicketStatus::class, 'needs_human' => 'boolean', 'last_message_at' => 'datetime'];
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
