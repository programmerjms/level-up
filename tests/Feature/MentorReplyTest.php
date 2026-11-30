<?php

namespace Tests\Feature;

use App\Jobs\GenerateMentorReply;
use App\Messaging\FakeChannel;
use App\Messaging\MessagingChannel;
use App\Models\AiInteraction;
use App\Models\Message;
use App\Models\User;
use App\Services\Mentor\LlmClient;
use App\Services\Mentor\LlmFailed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeLlmClient;
use Tests\TestCase;

class MentorReplyTest extends TestCase
{
    use RefreshDatabase;

    private FakeLlmClient $llm;

    private FakeChannel $whatsapp;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'mentor.model' => 'claude-configured-model',
            'mentor.effort' => 'low',
            'mentor.prompts.mentor_chat' => 'v1',
        ]);

        $this->llm = new FakeLlmClient;
        $this->whatsapp = new FakeChannel;
        $this->app->instance(LlmClient::class, $this->llm);
        $this->app->instance(MessagingChannel::class, $this->whatsapp);
    }

    public function test_reply_is_generated_from_config_and_prompt_file_and_sent(): void
    {
        $user = User::factory()->create(['phone' => '27600000001', 'name' => 'Thandi', 'area' => 'Soweto']);
        $this->inbound($user, 'Hi, I want to earn money from social media');
        $this->llm->reply('Great goal, Thandi! What do you post about now?');

        GenerateMentorReply::dispatchSync($user->id);

        $request = $this->llm->requests[0];
        $this->assertSame('claude-configured-model', $request['model']);
        $this->assertSame('low', $request['effort']);
        $this->assertSame(trim(file_get_contents(resource_path('prompts/mentor_chat/v1.md'))), $request['system'][0]['text']);
        $this->assertStringContainsString('Soweto', $request['system'][1]['text']);
        $this->assertStringNotContainsString('27600000001', json_encode($request)); // phone never sent to the model
        $this->assertSame([['role' => 'user', 'content' => 'Hi, I want to earn money from social media']], $request['messages']);

        $this->assertSame([['to' => '27600000001', 'text' => 'Great goal, Thandi! What do you post about now?']], $this->whatsapp->sent);
        $this->assertDatabaseHas('messages', ['user_id' => $user->id, 'direction' => Message::OUT, 'status' => Message::STATUS_SENT]);
        $this->assertDatabaseHas('ai_interactions', [
            'user_id' => $user->id, 'purpose' => 'mentor_chat', 'prompt_name' => 'mentor_chat',
            'prompt_version' => 'v1', 'status' => 'ok', 'input_tokens' => 120, 'output_tokens' => 40,
        ]);
    }

    public function test_history_alternates_roles_and_always_starts_with_the_user(): void
    {
        $user = User::factory()->create();
        $this->outbound($user, 'Reminder from yesterday'); // leading assistant turn is dropped
        $this->inbound($user, 'Hi');
        $this->outbound($user, 'Hello! How can I help?');
        $this->inbound($user, 'What is a content calendar?');

        GenerateMentorReply::dispatchSync($user->id);

        $this->assertSame([
            ['role' => 'user', 'content' => 'Hi'],
            ['role' => 'assistant', 'content' => 'Hello! How can I help?'],
            ['role' => 'user', 'content' => 'What is a content calendar?'],
        ], $this->llm->requests[0]['messages']);
    }

    public function test_no_reply_when_the_latest_message_was_already_answered(): void
    {
        $user = User::factory()->create();
        $this->inbound($user, 'Hi');
        $this->outbound($user, 'Hello!');

        GenerateMentorReply::dispatchSync($user->id);

        $this->assertSame([], $this->llm->requests);
        $this->assertSame([], $this->whatsapp->sent);
    }

    public function test_refusal_sends_a_safe_redirect_and_is_recorded(): void
    {
        $user = User::factory()->create();
        $this->inbound($user, 'Something off-topic');
        $this->llm->reply('', 'refusal');

        GenerateMentorReply::dispatchSync($user->id);

        $this->assertSame(__('mentor.cannot_help_with_that'), $this->whatsapp->sent[0]['text']);
        $this->assertDatabaseHas('ai_interactions', ['user_id' => $user->id, 'status' => 'refused', 'stop_reason' => 'refusal']);
    }

    public function test_api_failure_is_recorded_and_rethrown_for_retry(): void
    {
        $user = User::factory()->create();
        $this->inbound($user, 'Hi');
        $this->llm->throw(new LlmFailed('overloaded'));

        try {
            $this->app->call([new GenerateMentorReply($user->id), 'handle']);
            $this->fail('Expected LlmFailed');
        } catch (LlmFailed) {
        }

        $this->assertSame([], $this->whatsapp->sent);
        $this->assertSame('error', AiInteraction::sole()->status);
    }

    public function test_after_final_failure_the_user_is_told_to_try_again(): void
    {
        $user = User::factory()->create();

        (new GenerateMentorReply($user->id))->failed(new LlmFailed('overloaded'));

        $this->assertSame(__('mentor.temporary_problem'), $this->whatsapp->sent[0]['text']);
    }

    private function inbound(User $user, string $body): Message
    {
        return $user->messages()->create(['direction' => Message::IN, 'type' => 'text', 'body' => $body, 'status' => Message::STATUS_RECEIVED]);
    }

    private function outbound(User $user, string $body): Message
    {
        return $user->messages()->create(['direction' => Message::OUT, 'type' => 'text', 'body' => $body, 'status' => Message::STATUS_READ]);
    }
}
