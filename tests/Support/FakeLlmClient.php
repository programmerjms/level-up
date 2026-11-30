<?php

namespace Tests\Support;

use App\Services\Mentor\LlmClient;
use App\Services\Mentor\LlmResponse;
use Throwable;

class FakeLlmClient implements LlmClient
{
    /** @var list<array> */
    public array $requests = [];

    /** @var list<LlmResponse|Throwable> */
    private array $queue = [];

    public function reply(string $text, string $stopReason = 'end_turn'): self
    {
        $this->queue[] = new LlmResponse($text, $stopReason, 'claude-test', 120, 40, 0);

        return $this;
    }

    public function throw(Throwable $e): self
    {
        $this->queue[] = $e;

        return $this;
    }

    public function createMessage(array $request): LlmResponse
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue) ?? new LlmResponse('OK', 'end_turn', 'claude-test');

        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }
}
