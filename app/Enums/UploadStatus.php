<?php

namespace App\Enums;

enum UploadStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Failed = 'failed';
    case Rejected = 'rejected';
}
