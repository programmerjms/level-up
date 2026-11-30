<?php

namespace App\Messaging\Meta;

use App\Messaging\Data\InboundMessage;
use App\Messaging\Data\StatusUpdate;
use App\Messaging\Data\WebhookPayload;

/**
 * Turns a Meta Cloud API webhook body into provider-neutral data.
 */
class MetaWebhookParser
{
    public function parse(array $body): WebhookPayload
    {
        $messages = [];
        $statuses = [];

        foreach ($body['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];

                $names = [];
                foreach ($value['contacts'] ?? [] as $contact) {
                    $names[$contact['wa_id'] ?? ''] = $contact['profile']['name'] ?? null;
                }

                foreach ($value['messages'] ?? [] as $raw) {
                    if ($message = $this->parseMessage($raw, $names)) {
                        $messages[] = $message;
                    }
                }

                foreach ($value['statuses'] ?? [] as $raw) {
                    if (! isset($raw['id'], $raw['status'])) {
                        continue;
                    }
                    $statuses[] = new StatusUpdate(
                        providerMessageId: $raw['id'],
                        status: $raw['status'],
                        error: isset($raw['errors'][0])
                            ? trim(($raw['errors'][0]['code'] ?? '').' '.($raw['errors'][0]['title'] ?? ''))
                            : null,
                    );
                }
            }
        }

        return new WebhookPayload($messages, $statuses);
    }

    private function parseMessage(array $raw, array $names): ?InboundMessage
    {
        if (! isset($raw['id'], $raw['from'])) {
            return null;
        }

        [$type, $body, $mediaId] = match ($raw['type'] ?? '') {
            'text' => [InboundMessage::TEXT, $raw['text']['body'] ?? '', null],
            'image' => [InboundMessage::IMAGE, $raw['image']['caption'] ?? null, $raw['image']['id'] ?? null],
            'audio' => [InboundMessage::AUDIO, null, $raw['audio']['id'] ?? null],
            // Quick-reply buttons on templates, and interactive replies, read as plain text.
            'button' => [InboundMessage::TEXT, $raw['button']['text'] ?? '', null],
            'interactive' => [
                InboundMessage::TEXT,
                $raw['interactive']['button_reply']['title'] ?? $raw['interactive']['list_reply']['title'] ?? '',
                null,
            ],
            default => [InboundMessage::UNSUPPORTED, null, null],
        };

        return new InboundMessage(
            providerMessageId: $raw['id'],
            from: $raw['from'],
            type: $type,
            body: $body,
            mediaId: $mediaId,
            profileName: $names[$raw['from']] ?? null,
        );
    }
}
