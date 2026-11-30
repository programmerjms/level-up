<?php

namespace Tests\Support;

/** Sample webhook bodies in Meta Cloud API format. */
class WhatsAppPayloads
{
    public static function text(string $from, string $body, string $id = 'wamid.IN1', string $name = 'Thandi'): array
    {
        return self::wrap([
            'contacts' => [['wa_id' => $from, 'profile' => ['name' => $name]]],
            'messages' => [[
                'from' => $from, 'id' => $id, 'timestamp' => (string) time(),
                'type' => 'text', 'text' => ['body' => $body],
            ]],
        ]);
    }

    public static function audio(string $from, string $id = 'wamid.AUDIO1'): array
    {
        return self::wrap([
            'messages' => [[
                'from' => $from, 'id' => $id, 'timestamp' => (string) time(),
                'type' => 'audio', 'audio' => ['id' => 'media-123', 'mime_type' => 'audio/ogg'],
            ]],
        ]);
    }

    public static function status(string $providerMessageId, string $status): array
    {
        return self::wrap([
            'statuses' => [[
                'id' => $providerMessageId, 'status' => $status,
                'timestamp' => (string) time(), 'recipient_id' => '27600000000',
            ]],
        ]);
    }

    private static function wrap(array $value): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => 'WABA_ID',
                'changes' => [[
                    'field' => 'messages',
                    'value' => ['messaging_product' => 'whatsapp', 'metadata' => ['phone_number_id' => 'PNID'], ...$value],
                ]],
            ]],
        ];
    }
}
