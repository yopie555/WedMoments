<?php

namespace App\Enums;

enum GuestSessionStatus: string
{
    case Active = 'active';
    case Exhausted = 'exhausted';
    case Expired = 'expired';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Exhausted => 'Quota Exhausted',
            self::Expired => 'Expired',
            self::Revoked => 'Revoked',
        };
    }
}
