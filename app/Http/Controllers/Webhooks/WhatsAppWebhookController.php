<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessInboundMessage;
use App\Jobs\RecordMessageStatus;
use App\Messaging\MessagingChannel;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Receives WhatsApp webhooks. Only checks the request and queues work:
 * the provider expects a fast 200 and retries if it doesn't get one.
 */
class WhatsAppWebhookController extends Controller
{
    public function __construct(private readonly MessagingChannel $channel) {}

    public function verify(Request $request): Response
    {
        $challenge = $this->channel->verifySubscription($request);

        return $challenge === null
            ? response('Forbidden', 403)
            : response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request): Response
    {
        if (! $this->channel->isAuthentic($request)) {
            return response('Invalid signature', 403);
        }

        $payload = $this->channel->parseWebhook($request);

        foreach ($payload->messages as $message) {
            ProcessInboundMessage::dispatch($message);
        }

        foreach ($payload->statuses as $status) {
            RecordMessageStatus::dispatch($status);
        }

        return response('OK', 200);
    }
}
