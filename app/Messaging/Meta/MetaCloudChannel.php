<?php

namespace App\Messaging\Meta;

use App\Messaging\Data\SentMessage;
use App\Messaging\Data\WebhookPayload;
use App\Messaging\MessagingChannel;
use App\Messaging\SendFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * WhatsApp via Meta's Cloud API (graph.facebook.com).
 */
class MetaCloudChannel implements MessagingChannel
{
    /** Meta error code for hitting the send-rate limit: worth retrying later. */
    private const THROUGHPUT_LIMIT = 130429;

    public function __construct(
        private readonly array $config,
        private readonly MetaWebhookParser $parser,
    ) {}

    public function verifySubscription(Request $request): ?string
    {
        $expected = (string) ($this->config['verify_token'] ?? '');

        if ($expected === ''
            || $request->query('hub_mode') !== 'subscribe'
            || ! hash_equals($expected, (string) $request->query('hub_verify_token'))) {
            return null;
        }

        return (string) $request->query('hub_challenge');
    }

    public function isAuthentic(Request $request): bool
    {
        $secret = (string) ($this->config['app_secret'] ?? '');
        $header = (string) $request->header('X-Hub-Signature-256');

        if ($secret === '' || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $header);
    }

    public function parseWebhook(Request $request): WebhookPayload
    {
        return $this->parser->parse($request->json()->all());
    }

    public function sendText(string $to, string $body): SentMessage
    {
        return $this->send($to, [
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $body],
        ]);
    }

    public function sendTemplate(string $to, string $template, string $language, array $bodyParams = []): SentMessage
    {
        $payload = [
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => $language],
            ],
        ];

        if ($bodyParams !== []) {
            $payload['template']['components'] = [[
                'type' => 'body',
                'parameters' => array_map(fn ($value) => ['type' => 'text', 'text' => (string) $value], $bodyParams),
            ]];
        }

        return $this->send($to, $payload);
    }

    private function send(string $to, array $payload): SentMessage
    {
        $url = sprintf(
            '%s/%s/%s/messages',
            rtrim((string) $this->config['base_url'], '/'),
            $this->config['graph_version'],
            $this->config['phone_number_id'],
        );

        try {
            $response = Http::withToken((string) $this->config['access_token'])
                ->timeout((int) ($this->config['timeout'] ?? 15))
                ->acceptJson()
                ->post($url, [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $to,
                    ...$payload,
                ]);
        } catch (ConnectionException $e) {
            throw SendFailed::retryable('WhatsApp API unreachable: '.$e->getMessage(), $e);
        }

        if ($response->successful() && ($id = $response->json('messages.0.id'))) {
            Log::channel('integrations')->info('whatsapp.sent', ['type' => $payload['type'], 'provider_message_id' => $id]);

            return new SentMessage($id);
        }

        throw $this->failureFrom($response);
    }

    private function failureFrom(Response $response): SendFailed
    {
        $code = (int) $response->json('error.code');
        $message = sprintf(
            'WhatsApp API %d (code %d): %s',
            $response->status(), $code, $response->json('error.message', 'no error body'),
        );

        Log::channel('integrations')->warning('whatsapp.send_failed', ['status' => $response->status(), 'code' => $code]);

        // Server errors, timeouts and rate limits can succeed later. Other 4xx
        // (window closed, bad template, invalid number) will fail the same way again.
        $retryable = $response->serverError()
            || in_array($response->status(), [408, 429], true)
            || $code === self::THROUGHPUT_LIMIT;

        return $retryable ? SendFailed::retryable($message) : SendFailed::permanent($message);
    }
}
