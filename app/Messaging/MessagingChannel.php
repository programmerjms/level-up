<?php

namespace App\Messaging;

use App\Messaging\Data\SentMessage;
use App\Messaging\Data\WebhookPayload;
use Illuminate\Http\Request;

/**
 * Everything the app needs from a WhatsApp provider. Meta Cloud API is the first
 * implementation; Twilio or 360dialog can be added without touching callers.
 */
interface MessagingChannel
{
    /**
     * Answer the provider's webhook subscription check.
     * Returns the challenge to echo back, or null if the request isn't valid.
     */
    public function verifySubscription(Request $request): ?string;

    /** Whether an incoming webhook really came from the provider (signature check). */
    public function isAuthentic(Request $request): bool;

    public function parseWebhook(Request $request): WebhookPayload;

    /**
     * Send a free-form text. Only allowed inside the 24-hour service window.
     *
     * @throws SendFailed
     */
    public function sendText(string $to, string $body): SentMessage;

    /**
     * Send a pre-approved template message (allowed outside the window).
     *
     * @param  list<string>  $bodyParams  values for the template's {{1}}, {{2}}, ... placeholders
     *
     * @throws SendFailed
     */
    public function sendTemplate(string $to, string $template, string $language, array $bodyParams = []): SentMessage;
}
