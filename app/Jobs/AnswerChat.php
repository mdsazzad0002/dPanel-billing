<?php

namespace App\Jobs;

use App\Models\Chat;
use App\Models\ChatMessage;
use App\Services\Ai\AiException;
use App\Services\Ai\ChatAssistant;
use App\Services\Support\ChatDesk;
use Illuminate\Foundation\Bus\Dispatchable;

/** Lets the AI answer one message. Runs after the response is sent: cron works through the queue only once a minute. */
class AnswerChat
{
    use Dispatchable;

    public function __construct(private readonly Chat $chat, private readonly ChatMessage $question) {}

    public function handle(ChatAssistant $assistant, ChatDesk $desk): void
    {
        // They wrote on; the answer to the last message is about all of them.
        if (! $desk->isLastWord($this->chat, $this->question)) {
            return;
        }
        try {
            $answer = $assistant->answer($this->chat);
            $desk->writeAsAi($this->chat, $this->question, $answer['text'], $answer['needs_human']);
        } catch (AiException $e) {
            report($e);
            $desk->callHuman($this->chat);
        }
    }
}
