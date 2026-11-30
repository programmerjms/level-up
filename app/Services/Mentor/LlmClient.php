<?php

namespace App\Services\Mentor;

/**
 * The single seam between the app and the Claude API, so MentorService can be
 * tested without network calls.
 */
interface LlmClient
{
    /**
     * @param  array{
     *     model: string,
     *     maxTokens: int,
     *     system: list<array<string, mixed>>,
     *     messages: list<array{role: string, content: string}>,
     *     effort?: string|null,
     *     fallbacks?: string|null,
     * }  $request
     *
     * @throws LlmFailed
     */
    public function createMessage(array $request): LlmResponse;
}
