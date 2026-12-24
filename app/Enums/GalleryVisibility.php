<?php

namespace App\Enums;

enum GalleryVisibility: string
{
    case Public = 'public';
    case PinProtected = 'pin_protected';
    case PrivateOwnerStaffOnly = 'private_owner_staff_only';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Public (Anyone with event link/QR)',
            self::PinProtected => 'PIN Protected',
            self::PrivateOwnerStaffOnly => 'Private (Owner & Staff only)',
        };
    }
}
