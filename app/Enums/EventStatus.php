<?php

namespace App\Enums;

enum EventStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Paused = 'paused';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Active => 'Active (Live)',
            self::Paused => 'Paused',
            self::Archived => 'Archived',
        };
    }

    public function isGuestAccessible(): bool
    {
        return $this === self::Active;
    }
}
