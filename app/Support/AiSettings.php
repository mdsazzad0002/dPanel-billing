<?php

namespace App\Support;

use App\Models\ChatMessage;
use App\Models\Setting;

/** The AI gateway that an administrator added, and what it may do. Off until there is a key. */
final class AiSettings
{
    public const CLAUDE_MODELS = ['claude-opus-5-6' => 'Claude Opus 5.6', 'claude-sonnet-5-6' => 'Claude Sonnet 5.6', 'claude-haiku-5-5' => 'Claude Haiku 5.5'];

    public const DEFAULTS = ['ai_model' => 'claude-opus-5-6', 'ai_base_url' => 'https://api.openai.com/v1', 'ai_chat' => 'always', 'ai_daily_limit' => '200'];

    /** @return 'claude'|'openai'|null */
    public static function provider(): ?string
    {
        $provider = Setting::read('ai_provider');

        return in_array($provider, ['claude', 'openai'], true) && self::key() !== null ? $provider : null;
    }

    public static function key(): ?string
    {
        return LoginSettings::secret('ai_key');
    }

    public static function read(string $key): string
    {
        return (string) Setting::read($key, self::DEFAULTS[$key] ?? '');
    }

    public static function answersChats(bool $isStaffOnline): bool
    {
        return self::provider() !== null && match (self::read('ai_chat')) {
            'always' => true,
            'away' => ! $isStaffOnline,
            default => false,
        } && self::answersToday() < (int) self::read('ai_daily_limit');
    }

    public static function answersToday(): int
    {
        return ChatMessage::query()->where('is_ai', true)->where('created_at', '>=', now()->startOfDay())->count();
    }
}
