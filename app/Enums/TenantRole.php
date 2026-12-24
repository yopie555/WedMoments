<?php

namespace App\Enums;

enum TenantRole: string
{
    case TenantAdmin = 'tenant_admin';
    case EventStaff = 'event_staff';

    public function label(): string
    {
        return match ($this) {
            self::TenantAdmin => 'Event Owner / Tenant Admin',
            self::EventStaff => 'Event Staff',
        };
    }
}
