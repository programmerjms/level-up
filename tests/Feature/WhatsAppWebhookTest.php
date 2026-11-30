<?php

namespace Tests\Feature;

use App\Jobs\GenerateMentorReply;
use App\Jobs\SendWhatsAppMessage;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\Support\WhatsAppPayloads;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-app-secret';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.whatsapp.driver' => 'meta',
            'services.whatsapp.meta.app_secret' => self::SECRET,
            'services.whatsapp.meta.verify_token' => 'verify-me',
        ]);

        Bus::fake([GenerateMentorReply::class, SendWhatsAppMessage::class]);
    }

    public function test_subscription_check_echoes_the_challenge(): void
    {
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=verify-me&hub_challenge=12345')
            ->assertOk()
            ->assertSee('12345');
    }

    public function test_subscription_check_with_wrong_token_is_rejected(): void
    {
        $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=12345')
            ->assertForbidden();
    }

    public function test_unsigned_webhook_is_rejected_and_nothing_is_stored(): void
    {
        $this->postJson('/webhooks/whatsapp', WhatsAppPayloads::text('27600000001', 'Hi'))
            ->assertForbidden();

        $this->postSigned(WhatsAppPayloads::text('27600000001', 'Hi'), secret: 'wrong-secret')
            ->assertForbidden();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_text_message_creates_user_stores_message_and_queues_a_reply(): void
    {
        $this->postSigned(WhatsAppPayloads::text('27600000001', 'Hi, I want to learn'))->assertOk();

        $user = User::where('phone', '27600000001')->firstOrFail();
        $this->assertNotNull($user->last_inbound_at);
        $this->assertTrue($user->withinServiceWindow());

        $this->assertDatabaseHas('messages', [
            'user_id' => $user->id,
            'direction' => Message::IN,
            'type' => 'text',
            'body' => 'Hi, I want to learn',
            'provider_message_id' => 'wamid.IN1',
            'status' => Message::STATUS_RECEIVED,
        ]);

        Bus::assertDispatched(GenerateMentorReply::class, fn ($job) => $job->userId === $user->id);
    }

    public function test_repeated_delivery_of_the_same_message_is_processed_once(): void
    {
        $payload = WhatsAppPayloads::text('27600000001', 'Hi');

        $this->postSigned($payload)->assertOk();
        $this->postSigned($payload)->assertOk();

        $this->assertDatabaseCount('messages', 1);
        Bus::assertDispatchedTimes(GenerateMentorReply::class, 1);
    }

    public function test_voice_note_gets_a_polite_text_only_reply_instead_of_the_mentor(): void
    {
        $this->postSigned(WhatsAppPayloads::audio('27600000001'))->assertOk();

        $user = User::where('phone', '27600000001')->firstOrFail();
        $this->assertDatabaseHas('messages', ['user_id' => $user->id, 'direction' => Message::IN, 'type' => 'audio', 'media_id' => 'media-123']);
        $this->assertDatabaseHas('messages', [
            'user_id' => $user->id,
            'direction' => Message::OUT,
            'body' => __('mentor.unsupported_message_type'),
            'status' => Message::STATUS_QUEUED,
        ]);
        Bus::assertNotDispatched(GenerateMentorReply::class);
        Bus::assertDispatched(SendWhatsAppMessage::class);
    }

    public function test_delivery_receipts_update_outbound_messages_without_going_backwards(): void
    {
        $user = User::factory()->create();
        $message = $user->messages()->create([
            'direction' => Message::OUT, 'type' => 'text', 'body' => 'Hello',
            'provider_message_id' => 'wamid.OUT1', 'status' => Message::STATUS_SENT,
        ]);

        $this->postSigned(WhatsAppPayloads::status('wamid.OUT1', 'read'))->assertOk();
        $this->assertSame(Message::STATUS_READ, $message->fresh()->status);

        // A late "delivered" receipt must not undo "read".
        $this->postSigned(WhatsAppPayloads::status('wamid.OUT1', 'delivered'))->assertOk();
        $this->assertSame(Message::STATUS_READ, $message->fresh()->status);

        // Receipts for unknown messages are ignored.
        $this->postSigned(WhatsAppPayloads::status('wamid.UNKNOWN', 'read'))->assertOk();
    }

    private function postSigned(array $payload, string $secret = self::SECRET)
    {
        $body = json_encode($payload);

        return $this->call('POST', '/webhooks/whatsapp', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret),
        ], $body);
    }
}
