<?php

namespace App\Models;

use App\Enums\PlanCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerInvitation extends Model
{
    protected $fillable = [
        'token',
        'label',
        'workspace_name',
        'email',
        'plan_code',
        'initial_event_credits',
        'created_by',
        'expires_at',
        'used_at',
        'used_by_user_id',
        'created_tenant_id',
        'revoked_at',
    ];

    protected function casts(): array
    {
        return [
            'plan_code' => PlanCode::class,
            'initial_event_credits' => 'integer',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function usedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by_user_id');
    }

    public function createdTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'created_tenant_id');
    }

    public function isUsable(): bool
    {
        if ($this->used_at !== null || $this->revoked_at !== null) {
            return false;
        }

        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return false;
        }

        return true;
    }

    public function statusLabel(): string
    {
        if ($this->used_at !== null) {
            return 'used';
        }

        if ($this->revoked_at !== null) {
            return 'revoked';
        }

        if ($this->expires_at !== null && $this->expires_at->isPast()) {
            return 'expired';
        }

        return 'active';
    }
}
