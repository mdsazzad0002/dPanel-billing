<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\RateLimitException;
use Anthropic\Messages\TextBlock;
use App\Support\AiSettings;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Psr\Http\Client\ClientInterface;

/** One question to the AI: Claude, or any service with the chat API of OpenAI. */
class AiGateway
{
    /** Someone waits for it in a chat. */
    private const SECONDS = 45;

    private const MAX_TOKENS = 8000;

    public function __construct(private readonly ?ClientInterface $http = null) {}

    /**
     * @param  list<array{role: 'user'|'assistant', content: string}>  $messages  the first is from the user
     *
     * @throws AiException
     */
    public function ask(string $instructions, array $messages): string
    {
        $answer = trim(match (AiSettings::provider()) {
            'claude' => $this->askClaude($instructions, $messages),
            'openai' => $this->askOpenAi($instructions, $messages),
            null => throw new AiException('No AI gateway is set up.'),
        });

        return $answer !== '' ? $answer : throw new AiException('The answer was empty.');
    }

    /** @param list<array{role: 'user'|'assistant', content: string}> $messages */
    private function askClaude(string $instructions, array $messages): string
    {
        $client = new Client(apiKey: (string) AiSettings::key(), baseUrl: 'https://api.anthropic.com', requestOptions: [
            'maxRetries' => 1,
            // The time limit has to be on the client itself; the SDK takes no `timeout` beside it.
            'transporter' => $this->http ?? new HttpClient(['timeout' => self::SECONDS, 'connect_timeout' => 10, 'http_errors' => false]),
        ]);

        try {
            $message = $client->messages->create(
                maxTokens: self::MAX_TOKENS,
                messages: $messages,
                model: AiSettings::read('ai_model'),
                // Short questions about a few facts: a quick answer is worth more than a long thought.
                outputConfig: ['effort' => 'low'],
                system: [['type' => 'text', 'text' => $instructions, 'cacheControl' => ['type' => 'ephemeral']]],
            );
        } catch (AuthenticationException $e) {
            throw new AiException('The API key is not accepted.', previous: $e);
        } catch (RateLimitException $e) {
            throw new AiException('Too many requests, or no credit left.', previous: $e);
        } catch (APIStatusException $e) {
            throw new AiException("The AI refused the request (HTTP {$e->status}).", previous: $e);
        } catch (APIConnectionException $e) {
            throw new AiException('The AI could not be reached.', previous: $e);
        }

        if ($message->stopReason !== 'end_turn') {
            throw new AiException("The AI did not finish its answer ({$message->stopReason}).");
        }
        $text = '';
        foreach ($message->content as $block) {
            if ($block instanceof TextBlock) {
                $text .= $block->text;
            }
        }

        return $text;
    }

    /** @param list<array{role: 'user'|'assistant', content: string}> $messages */
    private function askOpenAi(string $instructions, array $messages): string
    {
        try {
            $response = Http::withToken((string) AiSettings::key())->acceptJson()->connectTimeout(10)->timeout(self::SECONDS)->withoutRedirecting()
                ->post(rtrim(AiSettings::read('ai_base_url'), '/').'/chat/completions', [
                    'model' => AiSettings::read('ai_model'),
                    'messages' => [['role' => 'system', 'content' => $instructions], ...$messages],
                ]);
        } catch (ConnectionException $e) {
            throw new AiException('The AI could not be reached.', previous: $e);
        }
        if (! $response->successful()) {
            throw new AiException(match ($response->status()) {
                401, 403 => 'The API key is not accepted.',
                429 => 'Too many requests, or no credit left.',
                default => "The AI refused the request (HTTP {$response->status()}).",
            });
        }
        $reason = $response->json('choices.0.finish_reason');
        $text = $response->json('choices.0.message.content');
        if (! is_string($text) || ! in_array($reason, ['stop', null], true)) {
            throw new AiException('The AI did not finish its answer.');
        }

        return $text;
    }
}
