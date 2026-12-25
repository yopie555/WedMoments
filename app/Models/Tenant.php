<?php

namespace App\Models;

use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'slug', 'status', 'owner_id', 'default_timezone', 'city', 'event_credits', 'settings', 'watermark_disk', 'watermark_path', 'watermark_mime', 'watermark_settings'])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_credits' => 'integer',
            'settings' => 'array',
            'watermark_settings' => 'array',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_members')
            ->using(TenantMember::class)
            ->withPivot(['role', 'permissions', 'joined_at'])
            ->withTimestamps();
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMember::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function activeSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)
            ->whereIn('status', ['active', 'trialing'])
            ->latestOfMany('id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(EventCreditTransaction::class);
    }

    /**
     * @return array{enabled: bool, position: string, opacity: int, scale: int, tagline: string}
     */
    public function watermarkConfig(): array
    {
        $raw = $this->watermark_settings ?? [];
        $allowedPositions = ['bottom-right', 'bottom-left', 'top-right', 'top-left', 'bottom-center'];
        $position = in_array($raw['position'] ?? '', $allowedPositions, true)
            ? (string) $raw['position']
            : 'bottom-right';

        return [
            'enabled' => (bool) ($raw['enabled'] ?? false),
            'position' => $position,
            'opacity' => max(15, min(100, (int) ($raw['opacity'] ?? 75))),
            'scale' => max(8, min(35, (int) ($raw['scale'] ?? 18))),
            'tagline' => trim((string) ($raw['tagline'] ?? '')),
        ];
    }

    public function hasActiveWatermark(): bool
    {
        return filled($this->watermark_path) && $this->watermarkConfig()['enabled'];
    }
}
