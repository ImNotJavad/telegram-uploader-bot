<?php
declare(strict_types=1);

namespace Uploderbot\Shared\Enums;

/**
 * خروجی بازگشتی هندلر کار در JobQueue
 */
enum JobResult: string
{
    case Done       = 'done';
    case Reschedule = 'reschedule';
    case Fail       = 'fail';
}
