<?php

namespace App\Models;

use App\Enums\EventStatus;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'tenant_id',
    'created_by_user_id',
    'title',
    'slug',
    'subtitle',
    'description',
    'venue_name',
    'city',
    'event_date',
    'starts_at',
    'ends_at',
    'timezone',
    'status',
    'credit_consumed_at',
    'branding',
])]
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_date' => 'date',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => EventStatus::class,
            'credit_consumed_at' => 'datetime',
            'branding' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function setting(): HasOne
    {
        return $this->hasOne(EventSetting::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(EventMember::class);
    }

    public function qrCodes(): HasMany
    {
        return $this->hasMany(QrCode::class);
    }

    public function primaryQrCode(): HasOne
    {
        return $this->hasOne(QrCode::class)
            ->where('is_active', true)
            ->latestOfMany('id');
    }

    public function guestSessions(): HasMany
    {
        return $this->hasMany(GuestSession::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    public function photoUploads(): HasMany
    {
        return $this->hasMany(PhotoUpload::class);
    }

    public function storageObjects(): HasMany
    {
        return $this->hasMany(StorageObject::class);
    }

    public function templates(): HasMany
    {
        return $this->hasMany(Template::class);
    }

    public function isAcceptingGuests(): bool
    {
        return $this->status === EventStatus::Active;
    }
}
