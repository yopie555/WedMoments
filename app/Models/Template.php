<?php

namespace App\Models;

use Database\Factories\TemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'tenant_id',
    'event_id',
    'name',
    'description',
    'overlay_object_id',
    'config',
    'is_published',
    'is_default',
    'sort_order',
])]
class Template extends Model
{
    /** @use HasFactory<TemplateFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'config' => 'array',
            'is_published' => 'boolean',
            'is_default' => 'boolean',
            'sort_order' => 'integer',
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

    public function overlayObject(): BelongsTo
    {
        return $this->belongsTo(StorageObject::class, 'overlay_object_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(TemplateAsset::class);
    }
}
