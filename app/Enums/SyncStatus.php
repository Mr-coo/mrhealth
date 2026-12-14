<?php

namespace App\Enums;

/** State of one resource sent to SatuSehat. Pending means the bundle was built but no answer has been recorded yet. */
enum SyncStatus: string
{
    case Pending = 'pending';
    case Success = 'success';
    case Failed = 'failed';
}
