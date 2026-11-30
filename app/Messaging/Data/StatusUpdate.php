<?php

namespace App\Messaging\Data;

final readonly class StatusUpdate
{
    public function __construct(
        public string $providerMessageId,
        public string $status, // sent | delivered | read | failed
        public ?string $error = null,
    ) {}
}
