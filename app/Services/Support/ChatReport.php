<?php

namespace App\Services\Support;

use App\Models\Chat;
use App\Models\ChatMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Who chats, from where, and how fast they get an answer. For the chats that began in the last days. */
class ChatReport
{
    private const ROWS = 15;

    /** @return array<string, mixed> */
    public function of(int $days): array
    {
        $from = CarbonImmutable::now()->startOfDay()->subDays($days - 1);
        $chats = fn (): Builder => Chat::query()->where('created_at', '>=', $from);
        $answers = $this->answers($from);
        $waits = $answers->pluck('wait')->sort()->values();
        $total = $chats()->count();

        return [
            'total' => $total,
            'visitors' => $chats()->whereNull('user_id')->count(),
            'countries_count' => $chats()->whereNotNull('country')->distinct()->count('country'),
            'answered' => $answers->count(),
            'only_ai' => $answers->where('by_human', false)->count(),
            'median_wait' => $waits->isEmpty() ? null : (int) $waits->median(),
            'days' => $this->perDay($from, $days),
            'countries' => $this->top($chats(), 'country'),
            'devices' => $this->top($chats(), 'device'),
            'browsers' => $this->top($chats(), 'browser'),
            'platforms' => $this->top($chats(), 'platform'),
            'pages' => $this->top($chats(), 'page'),
            'referrers' => $this->top($chats()->whereNotNull('referrer'), 'referrer'),
            'addresses' => $chats()->whereNotNull('ip')->toBase()
                ->selectRaw('ip, max(country) as country, count(*) as chats, max(id) as last_chat, max(last_message_at) as last_at')
                ->groupBy('ip')->orderByDesc('chats')->orderByDesc('last_chat')->limit(self::ROWS)->get()
                ->map(fn (object $row) => [...(array) $row, 'chats' => (int) $row->chats, 'last_at' => $row->last_at === null ? null : CarbonImmutable::parse($row->last_at)->toIso8601String()]),
        ];
    }

    /** @return Collection<int, array{wait: int, by_human: bool}> for every chat with an answer: seconds until the first */
    private function answers(CarbonImmutable $from): Collection
    {
        return ChatMessage::query()->toBase()->join('chats', 'chats.id', '=', 'chat_messages.chat_id')->where('chats.created_at', '>=', $from)
            ->groupBy('chat_id')->havingRaw('sum(is_staff) > 0')
            ->selectRaw('min(case when is_staff = 0 then chat_messages.created_at end) as asked, min(case when is_staff = 1 then chat_messages.created_at end) as answered, sum(case when is_staff = 1 and is_ai = 0 then 1 else 0 end) as by_human')
            ->get()->map(fn (object $row) => [
                'wait' => $row->asked === null ? 0 : (int) max(0, CarbonImmutable::parse($row->asked)->diffInSeconds(CarbonImmutable::parse($row->answered))),
                'by_human' => (int) $row->by_human > 0,
            ])->values();
    }

    /** @return list<array{day: string, chats: int}> also the days without a chat */
    private function perDay(CarbonImmutable $from, int $days): array
    {
        $counts = Chat::query()->where('created_at', '>=', $from)->toBase()->selectRaw('date(created_at) as day, count(*) as chats')->groupBy('day')->pluck('chats', 'day');

        return array_map(fn (int $day) => ['day' => $date = $from->addDays($day)->toDateString(), 'chats' => (int) ($counts[$date] ?? 0)], range(0, $days - 1));
    }

    /**
     * @param  Builder<Chat>  $chats
     * @return Collection<int, array{name: string|null, chats: int}>
     */
    private function top(Builder $chats, string $column): Collection
    {
        return $chats->toBase()->select(["{$column} as name"])->selectRaw('count(*) as chats')->groupBy($column)->orderByDesc('chats')->orderBy($column)->limit(self::ROWS)->get()
            ->map(fn (object $row) => ['name' => is_string($row->name) ? $row->name : null, 'chats' => (int) $row->chats]);
    }
}
