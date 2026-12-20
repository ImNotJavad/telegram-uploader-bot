<?php
declare(strict_types=1);

namespace Uploderbot\Shared\Enums;

/**
 * وضعیت کار در صف JobQueue
 */
enum JobStatus: string
{
    case Pending = 'pending';
    case Done    = 'done';
    case Failed  = 'failed';
}
