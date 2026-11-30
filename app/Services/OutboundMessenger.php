<?php

namespace App\Services;

use App\Jobs\SendWhatsAppMessage;
use App\Models\Message;
use App\Models\User;

/**
 * The one way to send something to a user: records the message, then queues delivery.
 */
class OutboundMessenger
{
    public function text(User $user, string $body): Message
    {
        return $this->queue($user, [
            'type' => 'text',
            'body' => $body,
        ]);
    }

    /**
     * Template messages are the only kind WhatsApp allows outside the 24-hour window
     * (reminders, re-engagement). Templates must be approved by Meta first.
     *
     * @param  list<string>  $params
     */
    public function template(User $user, string $template, array $params = []): Message
    {
        return $this->queue($user, [
            'type' => 'template',
            'template_name' => $template,
            'template_params' => $params,
        ]);
    }

    private function queue(User $user, array $attributes): Message
    {
        $message = $user->messages()->create([
            ...$attributes,
            'direction' => Message::OUT,
            'status' => Message::STATUS_QUEUED,
        ]);

        SendWhatsAppMessage::dispatch($message->id);

        return $message;
    }
}
