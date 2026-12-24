<?php

namespace App\Enums;

enum ModerationMode: string
{
    case AutoPublish = 'auto_publish';
    case ManualApproval = 'manual_approval';

    public function label(): string
    {
        return match ($this) {
            self::AutoPublish => 'Auto-publish accepted uploads',
            self::ManualApproval => 'Require owner/staff approval before publishing',
        };
    }
}
