<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    public const IN = 'in';

    public const OUT = 'out';

    public const STATUS_RECEIVED = 'received';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_READ = 'read';

    public const STATUS_FAILED = 'failed';

    /** Not sent because the 24-hour window had closed and it wasn't a template. */
    public const STATUS_BLOCKED = 'blocked';

    protected $fillable = [
        'user_id', 'direction', 'type', 'body', 'media_id', 'media_url',
        'template_name', 'template_params', 'provider_message_id', 'status', 'error',
    ];

    protected function casts(): array
    {
        return ['template_params' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isTemplate(): bool
    {
        return $this->template_name !== null;
    }
}
