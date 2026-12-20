<?php
declare(strict_types=1);

namespace Uploderbot\Core;

/**
 * قرارداد میان‌افزارهای پردازش آپدیت
 */
interface MiddlewareInterface
{
    /** @param callable(): void $next */
    public function process(UpdatePipelineContext $state, callable $next): void;
}
