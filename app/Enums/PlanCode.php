<?php

namespace App\Enums;

enum PlanCode: string
{
    case Starter = 'starter';
    case Premium = 'premium';
    case Business = 'business';
    case Enterprise = 'enterprise';

    /**
     * Default plan limits enforced server-side.
     *
     * @return array{max_events: int, max_storage_mb: int, default_photo_limit_per_session: int, features: array<string, bool>}
     */
    public function defaults(): array
    {
        return match ($this) {
            self::Starter => [
                'max_events' => 1,
                'max_storage_mb' => 2048,
                'default_photo_limit_per_session' => 10,
                'features' => [
                    'custom_branding' => false,
                    'zip_export' => false,
                    'staff_accounts' => false,
                    'custom_domain' => false,
                ],
            ],
            self::Premium => [
                'max_events' => 3,
                'max_storage_mb' => 10240,
                'default_photo_limit_per_session' => 10,
                'features' => [
                    'custom_branding' => true,
                    'zip_export' => true,
                    'staff_accounts' => false,
                    'custom_domain' => false,
                ],
            ],
            self::Business => [
                'max_events' => 15,
                'max_storage_mb' => 51200,
                'default_photo_limit_per_session' => 10,
                'features' => [
                    'custom_branding' => true,
                    'zip_export' => true,
                    'staff_accounts' => true,
                    'custom_domain' => true,
                ],
            ],
            self::Enterprise => [
                'max_events' => 1000,
                'max_storage_mb' => 204800,
                'default_photo_limit_per_session' => 10,
                'features' => [
                    'custom_branding' => true,
                    'zip_export' => true,
                    'staff_accounts' => true,
                    'custom_domain' => true,
                ],
            ],
        };
    }
}
