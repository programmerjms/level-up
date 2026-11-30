<?php

namespace App\Services\Mentor;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIException;

class AnthropicLlmClient implements LlmClient
{
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    public function __construct(
        private readonly Client $client,
        private readonly float $timeout,
    ) {}

    public function createMessage(array $request): LlmResponse
    {
        $fallbacks = $request['fallbacks'] ?? null;

        try {
            // The beta endpoint is only needed for server-side refusal fallbacks.
            $message = $this->client->beta->messages->create(
                maxTokens: $request['maxTokens'],
                messages: $request['messages'],
                model: $request['model'],
                system: $request['system'],
                outputConfig: isset($request['effort']) ? ['effort' => $request['effort']] : null,
                fallbacks: $fallbacks ?: null,
                betas: $fallbacks ? [self::FALLBACK_BETA] : null,
                // The SDK retries connection errors, 429s and 5xx itself; the queue retries on top.
                requestOptions: ['timeout' => $this->timeout, 'maxRetries' => 2],
            );
        } catch (APIException $e) {
            throw new LlmFailed('Claude API call failed: '.$e->getMessage(), previous: $e);
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return new LlmResponse(
            text: trim($text),
            stopReason: $message->stopReason,
            model: $message->model,
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
            cacheReadTokens: $message->usage->cacheReadInputTokens,
        );
    }
}
