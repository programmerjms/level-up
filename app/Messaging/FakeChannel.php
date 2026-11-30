<?php

namespace App\Messaging;

use App\Messaging\Data\SentMessage;
use App\Messaging\Data\WebhookPayload;
use App\Messaging\Meta\MetaWebhookParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Doesn't talk to WhatsApp: records and logs what would have been sent.
 * Used in tests and for local development (WHATSAPP_DRIVER=fake).
 * Accepts webhooks in Meta's format so the same sample payloads work.
 */
class FakeChannel implements MessagingChannel
{
    /** @var list<array{to: string, text?: string, template?: string, params?: list<string>}> */
    public array $sent = [];

    public function verifySubscription(Request $request): ?string
    {
        return $request->query('hub_challenge');
    }

    public function isAuthentic(Request $request): bool
    {
        return true;
    }

    public function parseWebhook(Request $request): WebhookPayload
    {
        return (new MetaWebhookParser)->parse($request->json()->all());
    }

    public function sendText(string $to, string $body): SentMessage
    {
        $this->sent[] = ['to' => $to, 'text' => $body];
        Log::info('[fake whatsapp] text', ['to' => $to, 'body' => $body]);

        return new SentMessage('fake.'.Str::uuid());
    }

    public function sendTemplate(string $to, string $template, string $language, array $bodyParams = []): SentMessage
    {
        $this->sent[] = ['to' => $to, 'template' => $template, 'params' => $bodyParams];
        Log::info('[fake whatsapp] template', ['to' => $to, 'template' => $template]);

        return new SentMessage('fake.'.Str::uuid());
    }
}
