<?php

namespace App\Services\Mentor;

use App\Messaging\Data\InboundMessage;
use App\Models\AiInteraction;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * All Claude calls go through here. Model, effort and prompt versions come from
 * config/mentor.php; prompts come from resources/prompts/.
 */
class MentorService
{
    public function __construct(
        private readonly LlmClient $llm,
        private readonly PromptRepository $prompts,
    ) {}

    /**
     * The mentor's next chat reply to this user, based on recent conversation.
     *
     * @throws LlmFailed when the API call fails (the calling job retries)
     */
    public function reply(User $user): string
    {
        $prompt = $this->prompts->get('mentor_chat');

        $response = $this->call($user, 'mentor_chat', $prompt, [
            // Stable prompt first, marked for caching; per-user facts after it.
            ['type' => 'text', 'text' => $prompt->text, 'cacheControl' => ['type' => 'ephemeral']],
            ['type' => 'text', 'text' => $this->userContext($user)],
        ], $this->history($user));

        if ($response->refused() || $response->text === '') {
            return __('mentor.cannot_help_with_that', [], $user->language);
        }

        return $response->text;
    }

    private function call(User $user, string $purpose, Prompt $prompt, array $system, array $messages): LlmResponse
    {
        $model = config('mentor.model');
        $started = hrtime(true);

        $log = [
            'user_id' => $user->id,
            'purpose' => $purpose,
            'prompt_name' => $prompt->name,
            'prompt_version' => $prompt->version,
            'model' => $model,
        ];

        try {
            $response = $this->llm->createMessage([
                'model' => $model,
                'maxTokens' => config('mentor.max_tokens'),
                'effort' => config('mentor.effort'),
                'fallbacks' => config('mentor.fallbacks') ?: null,
                'system' => $system,
                'messages' => $messages,
            ]);
        } catch (Throwable $e) {
            AiInteraction::create([...$log, 'status' => 'error', 'error' => $e->getMessage(), 'latency_ms' => $this->elapsedMs($started)]);
            Log::channel('integrations')->error('claude.failed', [...$log, 'error' => $e->getMessage()]);

            throw $e;
        }

        AiInteraction::create([
            ...$log,
            'model' => $response->model, // may differ if a fallback model answered
            'status' => $response->refused() ? 'refused' : 'ok',
            'stop_reason' => $response->stopReason,
            'input_tokens' => $response->inputTokens,
            'output_tokens' => $response->outputTokens,
            'cache_read_tokens' => $response->cacheReadTokens,
            'latency_ms' => $this->elapsedMs($started),
        ]);
        Log::channel('integrations')->info('claude.ok', [...$log, 'stop_reason' => $response->stopReason]);

        return $response;
    }

    private function userContext(User $user): string
    {
        $facts = array_filter([
            'Name' => $user->name,
            'Area' => $user->area,
            'Level' => $user->level,
            'XP' => $user->xp,
            'Streak (days)' => $user->streak_days,
        ], fn ($value) => $value !== null && $value !== '');

        $lines = collect($facts)->map(fn ($value, $key) => "- {$key}: {$value}")->implode("\n");

        return "About the user you are talking to:\n".($lines ?: '- Nothing known yet.');
    }

    /**
     * Recent messages as Claude conversation turns. Must start with a user turn.
     *
     * @return list<array{role: string, content: string}>
     */
    private function history(User $user): array
    {
        /** @var Collection<int, Message> $recent */
        $recent = $user->messages()
            ->whereIn('status', [
                Message::STATUS_RECEIVED, Message::STATUS_QUEUED, Message::STATUS_SENT,
                Message::STATUS_DELIVERED, Message::STATUS_READ,
            ])
            ->latest('id')
            ->limit(config('mentor.history_limit'))
            ->get()
            ->reverse()
            ->values();

        $turns = $recent
            ->map(fn (Message $m) => [
                'role' => $m->direction === Message::IN ? 'user' : 'assistant',
                'content' => $this->describe($m),
            ])
            ->skipUntil(fn ($turn) => $turn['role'] === 'user')
            ->values()
            ->all();

        return $turns === [] ? [['role' => 'user', 'content' => 'Hi']] : $turns;
    }

    private function describe(Message $message): string
    {
        return match ($message->type) {
            InboundMessage::IMAGE => trim('[The user sent a photo] '.($message->body ?? '')),
            'template' => '[Reminder message: '.$message->template_name.']',
            default => (string) $message->body,
        };
    }

    private function elapsedMs(int $started): int
    {
        return (int) ((hrtime(true) - $started) / 1_000_000);
    }
}
