<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Services\Support\ChatDesk;
use App\Support\Impersonation;
use App\Support\Visitor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/** The chat in the corner of the store. Everybody has one conversation: their own. */
class ChatController extends Controller
{
    private const COOKIE = 'chat';

    private const COOKIE_MINUTES = 60 * 24 * 30;

    public function __construct(private readonly ChatDesk $desk) {}

    /** With `after` only the messages that came after that one. */
    public function show(Request $request): JsonResponse
    {
        return $this->answer($this->find($request), $request->integer('after'));
    }

    public function store(Request $request): JsonResponse
    {
        $chat = $this->find($request);
        $user = $request->user();
        $isVisitor = $chat === null && $user === null;
        $data = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'name' => $isVisitor ? ['required', 'string', 'max:100'] : ['exclude'],
            'email' => $isVisitor ? ['required', 'email', 'max:255'] : ['exclude'],
        ]);
        if ($chat === null) {
            $token = $user === null ? Str::random(64) : null;
            $chat = $this->desk->start($user->name ?? $data['name'], $user->email ?? $data['email'], $user, $token, [
                ...Visitor::of($request), 'page' => Visitor::page($request), 'referrer' => Visitor::referrer($request, $request->input('referrer')),
            ]);
            if ($token !== null) {
                Cookie::queue(Cookie::make(self::COOKIE, $token, self::COOKIE_MINUTES, secure: $request->isSecure()));
            }
        } elseif (Impersonation::by($request) === null) {
            $chat->fill(Visitor::of($request));
        }
        $this->desk->writeAsCustomer($chat, $data['message']);

        return $this->answer($chat, $request->integer('after'), $this->desk->hasAi($chat));
    }

    private function find(Request $request): ?Chat
    {
        $token = $request->cookie(self::COOKIE);

        return $this->desk->find($request->user(), is_string($token) ? $token : null);
    }

    private function answer(?Chat $chat, int $after, bool $isAiWriting = false): JsonResponse
    {
        return response()->json([
            'chat' => $chat === null ? null : ['id' => $chat->id, 'channel' => $chat->channel, 'status' => $chat->status->value],
            'messages' => $chat === null ? [] : $chat->messages()->with('user')->where('id', '>', $after)->latest('id')->limit(200)->get()
                ->reverse()->values()->map(fn (ChatMessage $message) => $message->present()),
            'online' => $this->desk->isStaffOnline(),
            'is_ai_writing' => $isAiWriting,
        ]);
    }
}
