<?php

namespace App\Messaging\Data;

final readonly class InboundMessage
{
    public const TEXT = 'text';

    public const IMAGE = 'image';

    public const AUDIO = 'audio';

    public const UNSUPPORTED = 'unsupported';

    public function __construct(
        public string $providerMessageId,
        public string $from,
        public string $type,
        public ?string $body = null,
        public ?string $mediaId = null,
        public ?string $profileName = null,
    ) {}
}
