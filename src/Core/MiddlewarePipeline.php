<?php
declare(strict_types=1);

namespace Uploderbot\Core;

/**
 * پایپ‌لاین ترکیب‌پذیر میان‌افزارها برای پردازش هر آپدیت
 */
final class MiddlewarePipeline
{
    /** @var array<int, MiddlewareInterface> */
    private array $middlewares = [];

    public function pipe(MiddlewareInterface $middleware): self
    {
        $this->middlewares[] = $middleware;
        return $this;
    }

    /** @param callable(UpdatePipelineContext): void $destination */
    public function run(UpdatePipelineContext $state, callable $destination): void
    {
        $runner = array_reduce(
            array_reverse($this->middlewares),
            static fn (callable $next, MiddlewareInterface $mw): callable => static function () use ($mw, $state, $next): void {
                $mw->process($state, $next);
            },
            static function () use ($state, $destination): void {
                $destination($state);
            }
        );
        $runner();
    }
}
