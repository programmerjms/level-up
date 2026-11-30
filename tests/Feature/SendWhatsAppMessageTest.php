<?php

namespace Tests\Feature;

use App\Jobs\SendWhatsAppMessage;
use App\Messaging\MessagingChannel;
use App\Messaging\SendFailed;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SendWhatsAppMessageTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://graph.facebook.com/v23.0/PNID/messages';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.whatsapp.driver' => 'meta',
            'services.whatsapp.meta.phone_number_id' => 'PNID',
            'services.whatsapp.meta.access_token' => 'token',
            'services.whatsapp.meta.graph_version' => 'v23.0',
        ]);
    }

    public function test_text_is_sent_and_the_provider_id_is_stored(): void
    {
        Http::fake([self::URL => Http::response(['messages' => [['id' => 'wamid.OUT1']]])]);
        $user = User::factory()->create(['phone' => '27600000001']);
        $message = $this->queued($user, ['type' => 'text', 'body' => 'Welcome!']);

        $this->runJob($message);

        Http::assertSent(fn (Request $r) => $r->url() === self::URL
            && $r->hasHeader('Authorization', 'Bearer token')
            && $r['to'] === '27600000001'
            && $r['type'] === 'text'
            && $r['text']['body'] === 'Welcome!');

        $this->assertSame(Message::STATUS_SENT, $message->fresh()->status);
        $this->assertSame('wamid.OUT1', $message->fresh()->provider_message_id);
    }

    public function test_free_form_text_outside_the_24_hour_window_is_blocked_not_sent(): void
    {
        Http::fake();
        $user = User::factory()->outsideServiceWindow()->create();
        $message = $this->queued($user, ['type' => 'text', 'body' => 'Still there?']);

        $this->runJob($message);

        Http::assertNothingSent();
        $this->assertSame(Message::STATUS_BLOCKED, $message->fresh()->status);
    }

    public function test_template_is_sent_outside_the_window(): void
    {
        Http::fake([self::URL => Http::response(['messages' => [['id' => 'wamid.TPL1']]])]);
        $user = User::factory()->outsideServiceWindow()->create();
        $message = $this->queued($user, ['type' => 'template', 'template_name' => 'lesson_reminder', 'template_params' => ['Thandi']]);

        $this->runJob($message);

        Http::assertSent(fn (Request $r) => $r['type'] === 'template'
            && $r['template']['name'] === 'lesson_reminder'
            && $r['template']['language']['code'] === 'en'
            && $r['template']['components'][0]['parameters'][0]['text'] === 'Thandi');
        $this->assertSame(Message::STATUS_SENT, $message->fresh()->status);
    }

    public function test_permanent_api_error_marks_the_message_failed_without_retrying(): void
    {
        Http::fake([self::URL => Http::response(['error' => ['code' => 131047, 'message' => 'Re-engagement message']], 400)]);
        $user = User::factory()->create();
        $message = $this->queued($user, ['type' => 'text', 'body' => 'Hi']);

        $this->runJob($message); // no exception: nothing to retry

        $this->assertSame(Message::STATUS_FAILED, $message->fresh()->status);
        $this->assertStringContainsString('131047', $message->fresh()->error);
    }

    public function test_server_error_is_thrown_so_the_queue_retries(): void
    {
        Http::fake([self::URL => Http::response(['error' => ['code' => 1, 'message' => 'Oops']], 503)]);
        $user = User::factory()->create();
        $message = $this->queued($user, ['type' => 'text', 'body' => 'Hi']);

        try {
            $this->runJob($message);
            $this->fail('Expected a retryable SendFailed');
        } catch (SendFailed $e) {
            $this->assertTrue($e->retryable);
        }

        $this->assertSame(Message::STATUS_QUEUED, $message->fresh()->status);
    }

    public function test_message_already_sent_is_not_sent_again(): void
    {
        Http::fake();
        $user = User::factory()->create();
        $message = $this->queued($user, ['type' => 'text', 'body' => 'Hi']);
        $message->update(['status' => Message::STATUS_SENT]);

        $this->runJob($message);

        Http::assertNothingSent();
    }

    private function queued(User $user, array $attributes): Message
    {
        Bus::fake(); // don't run the job on create; the test runs it explicitly

        return $user->messages()->create([...$attributes, 'direction' => Message::OUT, 'status' => Message::STATUS_QUEUED]);
    }

    private function runJob(Message $message): void
    {
        (new SendWhatsAppMessage($message->id))->handle($this->app->make(MessagingChannel::class));
    }
}
