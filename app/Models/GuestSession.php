<?php

namespace App\Models;

use App\Enums\GuestSessionStatus;
use Database\Factories\GuestSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'event_id',
    'guest_name',
    'guest_name_normalized',
    'session_token_hash',
    'device_hint_hash',
    'photo_limit',
    'photo_count',
    'status',
    'consent_accepted_at',
    'started_at',
    'last_activity_at',
    'expires_at',
])]
#[Hidden(['session_token_hash', 'device_hint_hash'])]
class GuestSession extends Model
{
    /** @use HasFactory<GuestSessionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'photo_limit' => 'integer',
            'photo_count' => 'integer',
            'status' => GuestSessionStatus::class,
            'consent_accepted_at' => 'datetime',
            'started_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    public function uploads(): HasMany
    {
        return $this->hasMany(PhotoUpload::class);
    }

    public function remainingQuota(): int
    {
        return max(0, $this->photo_limit - $this->photo_count);
    }

    public function isExpired(): bool
    {
        return $this->status === GuestSessionStatus::Expired
            || ($this->expires_at !== null && $this->expires_at->isPast());
    }

    public function canUpload(): bool
    {
        return $this->status === GuestSessionStatus::Active
            && ! $this->isExpired()
            && $this->remainingQuota() > 0;
    }
}
