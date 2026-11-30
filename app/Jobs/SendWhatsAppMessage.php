<?php

namespace App\Jobs;

use App\Messaging\MessagingChannel;
use App\Messaging\SendFailed;
use App\Models\Message;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendWhatsAppMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 30;

    public function __construct(public readonly int $messageId) {}

    public function backoff(): array
    {
        return [5, 30, 120, 600];
    }

    public function handle(MessagingChannel $channel): void
    {
        $message = Message::with('user')->find($this->messageId);

        // Gone (user deleted their data) or already handled by an earlier attempt.
        if ($message === null || $message->status !== Message::STATUS_QUEUED) {
            return;
        }

        $user = $message->user;

        if (! $message->isTemplate() && ! $user->withinServiceWindow()) {
            $message->update([
                'status' => Message::STATUS_BLOCKED,
                'error' => 'Outside the 24-hour window; only template messages are allowed.',
            ]);
            Log::channel('integrations')->notice('whatsapp.blocked_outside_window', ['message_id' => $message->id]);

            return;
        }

        try {
            $sent = $message->isTemplate()
                ? $channel->sendTemplate($user->phone, $message->template_name, $user->language, $message->template_params ?? [])
                : $channel->sendText($user->phone, (string) $message->body);
        } catch (SendFailed $e) {
            if ($e->retryable) {
                throw $e; // the queue retries with backoff
            }

            $message->update(['status' => Message::STATUS_FAILED, 'error' => $e->getMessage()]);

            return;
        }

        $message->update([
            'status' => Message::STATUS_SENT,
            'provider_message_id' => $sent->providerMessageId,
            'error' => null,
        ]);
    }

    public function failed(?Throwable $e): void
    {
        Message::whereKey($this->messageId)
            ->where('status', Message::STATUS_QUEUED)
            ->update(['status' => Message::STATUS_FAILED, 'error' => $e?->getMessage()]);
    }
}
