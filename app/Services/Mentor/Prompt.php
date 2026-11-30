<?php

namespace App\Services\Mentor;

final readonly class Prompt
{
    public function __construct(
        public string $name,
        public string $version,
        public string $text,
    ) {}
}
