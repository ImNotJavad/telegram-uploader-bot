<?php
declare(strict_types=1);

namespace Uploderbot\Core;

/**
 * وضعیت متحرک عبور آپدیت از میان‌افزارها
 */
final class UpdatePipelineContext
{
    public ?Context $ctx = null;
    public int $antispamInterval = 0;

    public function __construct(
        public readonly App $app,
        public readonly Update $update,
    ) {}
}
