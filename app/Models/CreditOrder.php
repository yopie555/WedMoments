<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditOrder extends Model
{
    protected $fillable = [
        'order_code',
        'tenant_id',
        'user_id',
        'credits',
        'amount_idr',
        'status',
        'payment_method',
        'snap_token',
        'snap_redirect_url',
        'gateway_payload',
        'paid_at',
        'confirmed_by',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'credits' => 'integer',
            'amount_idr' => 'integer',
            'gateway_payload' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function confirmedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
