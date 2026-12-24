<?php

namespace App\Enums;

enum PhotoStatus: string
{
    case Processing = 'processing';
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Deleted = 'deleted';

    public function label(): string
    {
        return match ($this) {
            self::Processing => 'Processing',
            self::Pending => 'Pending Moderation',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Deleted => 'Deleted',
        };
    }
}
