<?php

namespace App\Messaging\Data;

final readonly class SentMessage
{
    public function __construct(public string $providerMessageId) {}
}
