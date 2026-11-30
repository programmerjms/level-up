<?php

namespace App\Jobs;

use App\Messaging\Data\StatusUpdate;
use App\Models\Message;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Applies WhatsApp delivery receipts (sent / delivered / read / failed) to outbound messages.
 */
class RecordMessageStatus implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Receipts can arrive out of order; never move a message backwards. */
    private const RANK = [
        Message::STATUS_QUEUED => 0,
        Message::STATUS_SENT => 1,
        Message::STATUS_DELIVERED => 2,
        Message::STATUS_READ => 3,
    ];

    public function __construct(public readonly StatusUpdate $update) {}

    public function handle(): void
    {
        $message = Message::where('provider_message_id', $this->update->providerMessageId)->first();

        if ($message === null) {
            return;
        }

        if ($this->update->status === Message::STATUS_FAILED) {
            $message->update(['status' => Message::STATUS_FAILED, 'error' => $this->update->error]);

            return;
        }

        $current = self::RANK[$message->status] ?? null;
        $incoming = self::RANK[$this->update->status] ?? null;

        if ($current !== null && $incoming !== null && $incoming > $current) {
            $message->update(['status' => $this->update->status]);
        }
    }
}
