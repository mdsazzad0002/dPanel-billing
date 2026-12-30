<?php

namespace Tests\Feature\Support;

use App\Enums\TicketStatus;
use App\Models\Chat;
use App\Models\Setting;
use App\Notifications\ChatNeedsAnswer;
use App\Services\Ai\AiGateway;
use App\Services\Support\ChatDesk;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Billing\BillingTestCase;

class ChatAiTest extends BillingTestCase
{
    private function useAi(string $answer = 'Basic costs BDT 1,000.', string $chat = 'always'): void
    {
        Setting::write(['ai_provider' => 'openai', 'ai_key' => Crypt::encryptString('sk-1'), 'ai_model' => 'some-model', 'ai_base_url' => 'https://ai.example.com/v1', 'ai_chat' => $chat, 'ai_notes' => 'Free SSL.']);
        Http::fake(['ai.example.com/*' => Http::response(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => $answer]]]])]);
    }

    private function ask(string $message = 'Price?'): Chat
    {
        $this->actingAs($this->client)->postJson(route('chat.store'), ['message' => $message])->assertOk();

        return Chat::query()->sole();
    }

    public function test_without_a_gateway_nothing_is_asked(): void
    {
        $this->actingAs($this->client)->postJson(route('chat.store'), ['message' => 'Price?'])->assertJsonPath('is_ai_writing', false);
        Notification::assertSentTo($this->admin, ChatNeedsAnswer::class);
    }

    public function test_the_ai_answers_from_what_is_for_sale(): void
    {
        $this->useAi();
        $this->actingAs($this->client)->postJson(route('chat.store'), ['message' => 'Price?'])->assertJsonPath('is_ai_writing', true);

        Http::assertSent(function (Request $request): bool {
            $body = json_encode($request->data(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

            return $request->url() === 'https://ai.example.com/v1/chat/completions' && $request->hasHeader('Authorization', 'Bearer sk-1')
                && $request['model'] === 'some-model' && last($request['messages']) === ['role' => 'user', 'content' => 'Price?']
                && str_contains($body, 'Basic') && str_contains($body, '1,000') && str_contains($body, 'Free SSL.')
                && ! str_contains($body, $this->client->email);
        });
        $this->getJson(route('chat.show'))->assertJsonPath('messages.1.message', 'Basic costs BDT 1,000.')->assertJsonPath('messages.1.by', 'AI assistant')->assertJsonPath('messages.1.is_ai', true);
        $this->assertSame(TicketStatus::Answered, Chat::query()->sole()->status);
        Notification::assertNothingSentTo($this->admin);
    }

    public function test_the_ai_hands_over_to_a_person_and_keeps_quiet(): void
    {
        $this->useAi('A colleague will answer you here. [HUMAN]');
        $chat = $this->ask('My site is down');

        $this->assertSame([TicketStatus::Open, true], [$chat->status, $chat->needs_human]);
        $this->assertSame('A colleague will answer you here.', $chat->lastMessage?->message);
        Notification::assertSentToTimes($this->admin, ChatNeedsAnswer::class, 1);
        $this->ask('Hello?');
        Http::assertSentCount(1);

        app(ChatDesk::class)->close($chat->refresh());
        $this->ask('Another question');
        Http::assertSentCount(2);
    }

    public function test_the_ai_stops_when_a_person_answers(): void
    {
        $this->useAi();
        $chat = $this->ask();
        $this->actingAs($this->admin)->post(route('admin.chats.reply', $chat), ['message' => 'I am here']);
        $this->ask('Thanks');

        Http::assertSentCount(1);
        $this->assertSame(TicketStatus::Open, $chat->refresh()->status);
    }

    public function test_an_answer_is_dropped_when_somebody_wrote_in_the_meantime(): void
    {
        $this->useAi();
        Http::fake();
        $desk = app(ChatDesk::class);
        $chat = $desk->start('A', 'a@example.com');
        $first = $chat->messages()->create(['is_staff' => false, 'message' => 'One']);
        $chat->messages()->create(['is_staff' => false, 'message' => 'Two']);
        $desk->writeAsAi($chat, $first, 'Late', false);

        $this->assertSame(2, $chat->messages()->count());
    }

    public function test_a_failure_calls_a_person(): void
    {
        Setting::write(['ai_provider' => 'openai', 'ai_key' => Crypt::encryptString('sk-1'), 'ai_model' => 'm']);
        Http::fake(['api.openai.com/*' => Http::response([], 500)]);
        $chat = $this->ask();

        $this->assertSame([TicketStatus::Open, true, 1], [$chat->status, $chat->needs_human, $chat->messages()->count()]);
        Notification::assertSentToTimes($this->admin, ChatNeedsAnswer::class, 1);
    }

    public function test_it_can_answer_only_when_nobody_is_there_and_not_more_than_the_limit(): void
    {
        $this->useAi(chat: 'away');
        app(ChatDesk::class)->staffIsHere();
        $this->ask();
        Http::assertNothingSent();

        Setting::write(['ai_chat' => 'always', 'ai_daily_limit' => '1']);
        $this->ask('Two');
        $this->ask('Three');
        Http::assertSentCount(1);
    }

    public function test_claude_is_asked_with_its_own_api(): void
    {
        Setting::write(['ai_provider' => 'claude', 'ai_key' => Crypt::encryptString('sk-ant')]);
        $sent = [];
        $message = fn (string $reason, array $content) => new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'stop_reason' => $reason, 'stop_sequence' => null, 'content' => $content, 'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
        ]));
        $stack = HandlerStack::create(new MockHandler([
            $message('end_turn', [['type' => 'thinking', 'thinking' => '', 'signature' => 's'], ['type' => 'text', 'text' => 'Hello there']]),
            $message('refusal', []),
        ]));
        $stack->push(Middleware::history($sent));
        $this->app->bind(AiGateway::class, fn () => new AiGateway(new Client(['handler' => $stack])));

        $chat = $this->ask();
        $this->assertSame('Hello there', $chat->lastMessage?->message);
        $body = json_decode((string) $sent[0]['request']->getBody(), true);
        $this->assertSame(['claude-opus-5-6', 'low', 'Bearer sk-ant', 'api.anthropic.com'], [$body['model'], $body['output_config']['effort'], $sent[0]['request']->getHeaderLine('Authorization'), $sent[0]['request']->getUri()->getHost()]);
        $this->assertSame('ephemeral', $body['system'][0]['cache_control']['type']);

        $this->ask('Something odd');
        $this->assertTrue($chat->refresh()->needs_human);
    }

    public function test_an_administrator_adds_tests_and_removes_the_gateway(): void
    {
        $values = ['ai_provider' => 'openai', 'ai_model' => 'some-model', 'ai_base_url' => 'https://ai.example.com/v1', 'ai_chat' => 'always', 'ai_daily_limit' => 50, 'ai_notes' => ''];
        $this->actingAs($this->admin)->put(route('admin.ai-settings.update'), $values)->assertSessionHasErrors('ai_key');
        $this->put(route('admin.ai-settings.update'), [...$values, 'ai_key' => 'sk-secret'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('sk-secret', (string) Setting::read('ai_key'));
        $this->get(route('admin.ai-settings.edit'))->assertDontSee('sk-secret')->assertInertia(fn (Assert $page) => $page->component('admin/AiSettings')->where('settings.ai_provider', 'openai'));

        // Kept when left empty, but not for another service.
        $this->put(route('admin.ai-settings.update'), $values)->assertSessionHasNoErrors();
        $this->put(route('admin.ai-settings.update'), [...$values, 'ai_base_url' => 'https://other.example.com'])->assertSessionHasErrors('ai_key');
        $this->put(route('admin.ai-settings.update'), [...$values, 'ai_provider' => 'claude', 'ai_key' => 'k'])->assertSessionHasErrors('ai_model');

        Http::fake(['ai.example.com/*' => Http::response([], 401)]);
        $this->post(route('admin.ai-settings.test'))->assertRedirect(route('admin.ai-settings.edit'));
        Http::assertSentCount(1);

        $this->put(route('admin.ai-settings.update'), [...$values, 'ai_provider' => null])->assertSessionHasNoErrors();
        $this->assertNull(Setting::read('ai_key'));
        $this->actingAs($this->client)->get(route('admin.ai-settings.edit'))->assertForbidden();
    }
}
