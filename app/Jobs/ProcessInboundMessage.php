<?php

namespace App\Jobs;

use App\Messaging\Data\InboundMessage;
use App\Models\Message;
use App\Models\User;
use App\Services\ConversationRouter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessInboundMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public readonly InboundMessage $inbound) {}

    public function backoff(): array
    {
        return [5, 30, 120];
    }

    public function handle(ConversationRouter $router): void
    {
        // WhatsApp delivers webhooks at least once, so the same message can arrive twice.
        if (Message::where('provider_message_id', $this->inbound->providerMessageId)->exists()) {
            return;
        }

        try {
            [$user, $message] = DB::transaction(function () {
                $user = User::firstOrCreate(['phone' => $this->inbound->from]);
                $user->forceFill(['last_inbound_at' => now(), 'last_active_at' => now()])->save();

                $message = $user->messages()->create([
                    'direction' => Message::IN,
                    'type' => $this->inbound->type,
                    'body' => $this->inbound->body,
                    'media_id' => $this->inbound->mediaId,
                    'provider_message_id' => $this->inbound->providerMessageId,
                    'status' => Message::STATUS_RECEIVED,
                ]);

                return [$user, $message];
            });
        } catch (UniqueConstraintViolationException) {
            return; // a parallel worker stored this delivery first
        }

        Log::channel('integrations')->info('whatsapp.received', [
            'user_id' => $user->id,
            'message_id' => $message->id,
            'type' => $message->type,
        ]);

        $router->handle($user, $message);
    }
}
