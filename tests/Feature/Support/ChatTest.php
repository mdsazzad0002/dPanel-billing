<?php

namespace Tests\Feature\Support;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Events\ChatChanged;
use App\Models\Chat;
use App\Models\User;
use App\Notifications\ChatNeedsAnswer;
use App\Services\Support\ChatDesk;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Billing\BillingTestCase;

class ChatTest extends BillingTestCase
{
    private const VISITOR = ['name' => 'Rahim', 'email' => 'rahim@example.com', 'message' => 'Which plan?'];

    /** Starts a chat as a visitor; the token is what their browser keeps. */
    private function visitorToken(): string
    {
        $response = $this->postJson(route('chat.store'), self::VISITOR)->assertOk()->assertJsonCount(1, 'messages');

        return (string) $response->getCookie('chat')?->getValue();
    }

    public function test_a_visitor_says_who_they_are_once_and_sees_only_their_own_chat(): void
    {
        $this->getJson(route('chat.show'))->assertOk()->assertJson(['chat' => null, 'messages' => []]);
        $this->postJson(route('chat.store'), ['message' => 'Hi'])->assertJsonValidationErrors(['name', 'email']);
        $token = $this->visitorToken();
        $this->assertStringNotContainsString($token, Chat::query()->firstOrFail()->toJson());

        // Without the cookie there is nothing to see.
        $this->getJson(route('chat.show'))->assertJson(['chat' => null, 'messages' => []]);
        $this->withCredentials()->withCookie('chat', str_repeat('x', 64))->getJson(route('chat.show'))->assertJson(['chat' => null]);

        $this->withCookie('chat', $token)->postJson(route('chat.store'), ['message' => 'And domains?'])->assertOk()->assertJsonCount(2, 'messages');
        $first = $this->getJson(route('chat.show'))->assertJsonPath('messages.0.message', 'Which plan?')->json('messages.0.id');
        $this->getJson(route('chat.show', ['after' => $first]))->assertJsonCount(1, 'messages')->assertJsonPath('messages.0.message', 'And domains?');
        $this->assertSame(1, Chat::query()->count());
    }

    public function test_a_chat_goes_back_and_forth(): void
    {
        Event::fake([ChatChanged::class]);
        $this->actingAs($this->client)->postJson(route('chat.store'), ['message' => 'Help'])->assertOk();
        $chat = Chat::query()->firstOrFail();
        $this->assertSame([$this->client->id, $this->client->email, TicketStatus::Open], [$chat->user_id, $chat->email, $chat->status]);

        $staff = User::factory()->create();
        $staff->forceFill(['role' => UserRole::Staff])->save();
        $this->actingAs($staff)->get(route('admin.chats.show', $chat))->assertInertia(fn (Assert $page) => $page
            ->component('admin/chats/Index')->has('chats', 1)->where('chat.messages.0.message', 'Help')->where('open_chats', 1)->has('live_chat'));
        $this->post(route('admin.chats.reply', $chat), ['message' => 'Sure'])->assertRedirect(route('admin.chats.show', $chat));
        $this->assertSame([TicketStatus::Answered, $staff->id], [$chat->refresh()->status, $chat->assigned_to]);

        $this->actingAs($this->client)->getJson(route('chat.show'))->assertJsonPath('messages.1.message', 'Sure')->assertJsonPath('messages.1.by', $staff->name);
        $this->actingAs($staff)->post(route('admin.chats.close', $chat));
        $this->assertSame(TicketStatus::Closed, $chat->refresh()->status);
        $this->actingAs($this->client)->postJson(route('chat.store'), ['message' => 'Again'])->assertJsonPath('chat.status', 'open');
        Event::assertDispatchedTimes(ChatChanged::class, 4);
    }

    public function test_customers_cannot_answer_or_read_others(): void
    {
        $this->actingAs($this->client)->postJson(route('chat.store'), ['message' => 'Mine']);
        $chat = Chat::query()->firstOrFail();

        $this->actingAs(User::factory()->create());
        $this->getJson(route('chat.show'))->assertJson(['chat' => null, 'messages' => []]);
        $this->get(route('admin.chats.index'))->assertForbidden();
        $this->post(route('admin.chats.reply', $chat), ['message' => 'x'])->assertForbidden();
        $this->post(route('admin.chats.close', $chat))->assertForbidden();
    }

    public function test_only_staff_may_listen_to_every_chat(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1']);
        require base_path('routes/channels.php');
        $listen = fn () => $this->post('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-support']);

        $listen()->assertForbidden();
        $this->actingAs($this->client);
        $listen()->assertForbidden();
        $this->actingAs($this->admin);
        $listen()->assertOk()->assertJsonStructure(['auth']);
        config(['billing.require_staff_2fa' => true]);
        $listen()->assertForbidden();
    }

    public function test_the_staff_gets_one_email_when_nobody_is_there(): void
    {
        $this->actingAs($this->client)->postJson(route('chat.store'), ['message' => 'One']);
        $this->postJson(route('chat.store'), ['message' => 'Two']);
        Notification::assertSentToTimes($this->admin, ChatNeedsAnswer::class, 1);

        app(ChatDesk::class)->close(Chat::query()->firstOrFail());
        $this->actingAs($this->admin)->get(route('admin.chats.index'))->assertOk();
        $this->actingAs($this->client)->postJson(route('chat.store'), ['message' => 'Three'])->assertJson(['online' => true]);
        Notification::assertSentToTimes($this->admin, ChatNeedsAnswer::class, 1);
    }

    public function test_a_message_is_saved_when_the_websocket_server_is_down(): void
    {
        Event::listen(ChatChanged::class, fn () => throw new BroadcastException('down'));

        $this->actingAs($this->client)->postJson(route('chat.store'), ['message' => 'Still here'])->assertOk()->assertJsonPath('messages.0.message', 'Still here');
    }
}
