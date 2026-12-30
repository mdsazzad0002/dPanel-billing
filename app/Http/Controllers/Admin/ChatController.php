<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Services\Support\ChatDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Live chats. Also open to the role `staff`. */
class ChatController extends Controller
{
    private const SHOWN = 50;

    public function __construct(private readonly ChatDesk $desk) {}

    public function index(): Response
    {
        return $this->page();
    }

    public function show(Chat $chat): Response
    {
        return $this->page($chat);
    }

    public function reply(Request $request, Chat $chat): RedirectResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:2000']]);
        $this->desk->writeAsStaff($chat, $request->user(), $data['message']);

        return to_route('admin.chats.show', $chat);
    }

    public function close(Chat $chat): RedirectResponse
    {
        $this->desk->close($chat);

        return to_route('admin.chats.show', $chat);
    }

    private function page(?Chat $chat = null): Response
    {
        // Who has this page open can answer.
        $this->desk->staffIsHere();

        return Inertia::render('admin/chats/Index', [
            'chats' => fn () => Chat::query()->with('lastMessage')
                ->orderByRaw('case when status = ? then 0 else 1 end', [TicketStatus::Open->value])
                ->latest('last_message_at')->limit(self::SHOWN)->get()
                ->map(fn (Chat $row) => [
                    ...$row->only(['id', 'name', 'status', 'country']),
                    'last_message' => $row->lastMessage?->message,
                    'last_message_at' => $row->last_message_at?->toIso8601String(),
                ]),
            'chat' => fn () => $chat === null ? null : [
                ...$chat->only(['id', 'name', 'email', 'status', 'user_id', 'ip', 'country', 'device', 'browser', 'platform', 'page', 'referrer']),
                'started_at' => $chat->created_at?->toIso8601String(),
                'same_ip' => $chat->ip === null ? 0 : Chat::query()->where('ip', $chat->ip)->whereKeyNot($chat->id)->count(),
                'has_ai' => $this->desk->hasAi($chat),
                'assignee' => $chat->assignee?->name,
                'messages' => $chat->messages()->with('user')->oldest('id')->get()->map(fn (ChatMessage $message) => $message->present()),
            ],
        ]);
    }
}
