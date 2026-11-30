<?php

namespace App\Jobs;

use App\Models\Message;
use App\Models\User;
use App\Services\Mentor\MentorService;
use App\Services\OutboundMessenger;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

class GenerateMentorReply implements ShouldQueue
{
    use Queueable;

    /** Waiting for another reply to finish doesn't count; real errors do. */
    public int $maxExceptions = 3;

    public int $timeout = 120;

    public function __construct(public readonly int $userId) {}

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(10);
    }

    public function backoff(): array
    {
        return [10, 60];
    }

    /**
     * One reply at a time per user, so quick messages in a row don't produce
     * overlapping answers. Later jobs wait and then see the full history.
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->userId))->releaseAfter(5)->expireAfter(180)];
    }

    public function handle(MentorService $mentor, OutboundMessenger $outbound): void
    {
        $user = User::find($this->userId);

        if ($user === null) {
            return;
        }

        // If the newest message is ours, an earlier job already answered everything
        // (e.g. the user sent several messages quickly). Nothing new to reply to.
        if ($user->messages()->latest('id')->value('direction') === Message::OUT) {
            return;
        }

        $outbound->text($user, $mentor->reply($user));
    }

    /** After the last retry, tell the user rather than leaving them waiting. */
    public function failed(?Throwable $e): void
    {
        if ($user = User::find($this->userId)) {
            app(OutboundMessenger::class)->text($user, __('mentor.temporary_problem', [], $user->language));
        }
    }
}
