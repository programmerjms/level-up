<?php

namespace App\Services;

use App\Jobs\GenerateMentorReply;
use App\Messaging\Data\InboundMessage;
use App\Models\Message;
use App\Models\User;

/**
 * Decides what happens with each incoming message, based on where the user is.
 *
 * Week 1: everything goes to the mentor chat. The onboarding flow (consent,
 * 18+ check, name, area, language) is added in front of this in week 2.
 */
class ConversationRouter
{
    public function __construct(private readonly OutboundMessenger $outbound) {}

    public function handle(User $user, Message $message): void
    {
        if (in_array($message->type, [InboundMessage::AUDIO, InboundMessage::UNSUPPORTED], true)) {
            $this->outbound->text($user, __('mentor.unsupported_message_type', [], $user->language));

            return;
        }

        GenerateMentorReply::dispatch($user->id);
    }
}
