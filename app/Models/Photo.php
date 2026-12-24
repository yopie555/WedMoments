<?php

namespace App\Models;

use App\Enums\PhotoStatus;
use Database\Factories\PhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'tenant_id',
    'event_id',
    'guest_session_id',
    'guest_name',
    'guest_name_normalized',
    'template_id',
    'storage_object_id',
    'framed_object_id',
    'thumbnail_object_id',
    'captured_at',
    'uploaded_at',
    'timezone',
    'event_hour_bucket',
    'time_source',
    'status',
    'caption',
])]
class Photo extends Model
{
    /** @use HasFactory<PhotoFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
            'uploaded_at' => 'datetime',
            'status' => PhotoStatus::class,
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function guestSession(): BelongsTo
    {
        return $this->belongsTo(GuestSession::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function storageObject(): BelongsTo
    {
        return $this->belongsTo(StorageObject::class, 'storage_object_id');
    }

    public function framedObject(): BelongsTo
    {
        return $this->belongsTo(StorageObject::class, 'framed_object_id');
    }

    public function thumbnailObject(): BelongsTo
    {
        return $this->belongsTo(StorageObject::class, 'thumbnail_object_id');
    }
}
