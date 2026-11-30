<?php

namespace App\Services\Mentor;

final readonly class LlmResponse
{
    public function __construct(
        public string $text,
        public ?string $stopReason,
        public string $model,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
        public ?int $cacheReadTokens = null,
    ) {}

    public function refused(): bool
    {
        return $this->stopReason === 'refusal';
    }
}
