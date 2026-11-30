<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A learner talking to the mentor over WhatsApp.
 */
class User extends Model
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /** WhatsApp only allows free-form messages this long after the user's last message. */
    public const SERVICE_WINDOW_HOURS = 24;

    protected $fillable = [
        'phone', 'name', 'language', 'area', 'state', 'state_context',
        'consent_at', 'consent_version', 'age_confirmed_at',
        'level', 'xp', 'streak_days', 'portfolio_slug',
        'last_inbound_at', 'last_active_at',
    ];

    protected $hidden = ['phone'];

    protected function casts(): array
    {
        return [
            'state_context' => 'array',
            'consent_at' => 'datetime',
            'age_confirmed_at' => 'datetime',
            'last_inbound_at' => 'datetime',
            'last_active_at' => 'datetime',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function withinServiceWindow(): bool
    {
        return $this->last_inbound_at !== null
            && $this->last_inbound_at->greaterThan(now()->subHours(self::SERVICE_WINDOW_HOURS));
    }
}
