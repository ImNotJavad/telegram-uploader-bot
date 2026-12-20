<?php
declare(strict_types=1);

namespace Uploderbot\Core;

use Uploderbot\Shared\Bidi;
use Uploderbot\Shared\Enums\Audience;
use Uploderbot\Shared\Lang;

/**
 * روتر آپدیت‌ها — پشتیبانی از DI کنترلرهای تنبل، Inline Query، کلژر پلاگین، Audience Enum و Reflection تنبل
 */
final class Router
{
    private const string OWNER_ONLY_DENY = '❌ این بخش فقط مخصوص ادمین‌های اصلی است.';

    /** @var callable(App, int, string): bool|null */
    private $permResolver = null;
    /** @var array<string, array<int, array<string, mixed>>> */
    private array $commands = [];

    /** @var array<int, array<string, mixed>> */
    private array $patterns = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $texts = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $callbacks = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $steps = [];

    /** @var array<string, array<string, array<int, string>>> ایندکس پیشوندها برای جستجوی O(1) */
    private array $prefixBuckets = ['cb' => [], 'step' => []];

    /** @var array<string, array<string, bool>> */
    private array $prefixBucketsSorted = ['cb' => [], 'step' => []];

    /** @var array<int, array<string, mixed>> */
    private array $inlines = [];

    /** @var array<string, mixed>|null */
    private ?array $fallback = null;

    /** @var array<string, array<string, mixed>> */
    private array $namedHandlers = [];

    /** @var array<string, bool> کش تنبل نتیجه Reflection برای هندلرهای [Class, method] */
    private array $expectsAppCache = [];

    /** @var \WeakMap<\Closure, bool>|null کش تنبل Reflection برای کلژرها بدون برخورد spl_object_id */
    private ?\WeakMap $closureExpectsAppCache = null;

    public function __construct(
        private readonly ?Container $container = null,
        private readonly ?Logger $logger = null,
    ) {
        $this->closureExpectsAppCache = new \WeakMap();
    }

    /** @param callable|array{0: class-string, 1: string} $handler @param array<string, mixed> $opts */
    public function command(string $command, callable|array $handler, array $opts = []): void
    {
        $this->commands[strtolower($command)][] = $this->entry($handler, $opts);
    }

    /** @param callable|array{0: class-string, 1: string} $handler @param array<string, mixed> $opts */
    public function pattern(string $regex, callable|array $handler, array $opts = []): void
    {
        $this->patterns[] = array_merge($this->entry($handler, $opts), ['regex' => $regex]);
    }

    /** @param callable|array{0: class-string, 1: string} $handler @param array<string, mixed> $opts */
    public function text(string $label, callable|array $handler, array $opts = []): void
    {
        $this->texts[trim($label)][] = $this->entry($handler, $opts);
    }

    /**
     * ثبت هم‌زمان دکمه در همه زبان‌های تعریف‌شده در فایل‌های lang (فارسی + انگلیسی)
     * @param callable|array{0: class-string, 1: string} $handler
     * @param array<string, mixed> $opts
     */
    public function textKey(string $langKey, callable|array $handler, array $opts = []): void
    {
        foreach (Lang::all($langKey) as $label) {
            $this->text($label, $handler, $opts);
        }
    }

    /**
     * @param list<string> $labels
     * @param callable|array{0: class-string, 1: string} $handler
     * @param array<string, mixed> $opts
     */
    public function texts(array $labels, callable|array $handler, array $opts = []): void
    {
        foreach (array_unique(array_map('trim', $labels)) as $label) {
            if ($label !== '') {
                $this->text($label, $handler, $opts);
            }
        }
    }

    /** @param callable|array{0: class-string, 1: string} $handler @param array<string, mixed> $opts */
    public function callback(string $cbData, callable|array $handler, array $opts = []): void
    {
        $this->callbacks[$cbData][] = $this->entry($handler, $opts);
        $this->indexPrefix('cb', $cbData);
    }

    /** @param callable|array{0: class-string, 1: string} $handler @param array<string, mixed> $opts */
    public function step(string $step, callable|array $handler, array $opts = []): void
    {
        $this->steps[$step][] = $this->entry($handler, $opts);
        $this->indexPrefix('step', $step);
    }

    private function indexPrefix(string $group, string $pattern): void
    {
        if ($pattern === '') {
            return;
        }
        $pos = strpos($pattern, '|');
        $bucket = $pos !== false ? substr($pattern, 0, $pos + 1) : '_other';
        $list = $this->prefixBuckets[$group][$bucket] ?? [];
        if (!in_array($pattern, $list, true)) {
            $list[] = $pattern;
            $this->prefixBuckets[$group][$bucket] = $list;
            $this->prefixBucketsSorted[$group][$bucket] = false;
        }
    }

    /** @return array<int, string> */
    private function sortedBucket(string $group, string $bucket): array
    {
        $list = $this->prefixBuckets[$group][$bucket] ?? [];
        if ($list === []) {
            return [];
        }
        if (empty($this->prefixBucketsSorted[$group][$bucket])) {
            usort($list, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
            $this->prefixBuckets[$group][$bucket] = $list;
            $this->prefixBucketsSorted[$group][$bucket] = true;
        }
        return $list;
    }

    /** @param callable|array{0: class-string, 1: string} $handler @param array<string, mixed> $opts */
    public function inline(callable|array $handler, array $opts = []): void
    {
        $this->inlines[] = $this->entry($handler, $opts);
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function fallback(callable|array $handler): void
    {
        $this->fallback = $this->entry($handler, []);
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function named(string $name, callable|array $handler): void
    {
        $this->namedHandlers[$name] = $this->entry($handler, []);
    }

    public function namedHandler(string $name): ?callable
    {
        $meta = $this->namedHandlers[$name] ?? null;
        if ($meta === null) {
            return null;
        }
        return fn (App $app, Context $ctx): mixed => $this->invoke($meta, $app, $ctx);
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    public function textRoutes(): array     { return $this->texts; }
    /** @return array<string, array<int, array<string, mixed>>> */
    public function callbackRoutes(): array { return $this->callbacks; }
    /** @return array<string, array<int, array<string, mixed>>> */
    public function stepRoutes(): array     { return $this->steps; }

    /**
     * فهرست کامل مسیرهای ثبت‌شده برای ممیزی خودکار (tests/check.php)
     * @return list<array{group: string, key: string, handler: mixed, opts: array<string, mixed>}>
     */
    public function allRouteEntries(): array
    {
        $all = [];
        foreach (['command' => $this->commands, 'text' => $this->texts, 'callback' => $this->callbacks, 'step' => $this->steps] as $group => $map) {
            foreach ($map as $key => $entries) {
                foreach ($entries as $entry) {
                    $all[] = ['group' => $group, 'key' => (string)$key, 'handler' => $entry['handler'], 'opts' => (array)$entry['opts']];
                }
            }
        }
        foreach ($this->patterns as $entry) {
            $all[] = ['group' => 'pattern', 'key' => (string)($entry['regex'] ?? ''), 'handler' => $entry['handler'], 'opts' => (array)$entry['opts']];
        }
        foreach ($this->inlines as $i => $entry) {
            $all[] = ['group' => 'inline', 'key' => '#' . $i, 'handler' => $entry['handler'], 'opts' => (array)$entry['opts']];
        }
        if ($this->fallback !== null) {
            $all[] = ['group' => 'fallback', 'key' => '_fallback', 'handler' => $this->fallback['handler'], 'opts' => (array)$this->fallback['opts']];
        }
        foreach ($this->namedHandlers as $name => $entry) {
            $all[] = ['group' => 'named', 'key' => (string)$name, 'handler' => $entry['handler'], 'opts' => (array)$entry['opts']];
        }
        return $all;
    }

    public function reflectionCacheSize(): int
    {
        return count($this->expectsAppCache)
            + ($this->closureExpectsAppCache !== null ? count($this->closureExpectsAppCache) : 0);
    }

    public function dispatch(App $app, Context $ctx): void
    {
        if ($ctx->update->isInlineQuery()) {
            if ($this->runEntries($app, $ctx, $this->inlines)) {
                return;
            }
        } elseif ($ctx->isCallback()) {
            if ($this->dispatchCallback($app, $ctx)) {
                return;
            }
        } else {
            if ($this->dispatchMessage($app, $ctx)) {
                return;
            }
            if ($this->dispatchStep($app, $ctx)) {
                return;
            }
        }
        if ($this->fallback !== null) {
            $this->invoke($this->fallback, $app, $ctx);
        }
    }

    private function dispatchCallback(App $app, Context $ctx): bool
    {
        $data = $ctx->data();
        if ($data !== 'noop' && !$ctx->isAdmin && $ctx->fromId() > 0) {
            $count = $app->cache()->increment('cb_rl_' . $ctx->fromId(), 5);
            if ($count > 30) {
                $app->api()->answerCallback($ctx->callbackId(), Lang::t('cb_rate_limit', $ctx->lang()), true);
                return true;
            }
        }
        return $this->dispatchPrefix($app, $ctx, $this->callbacks, $data, 'cb');
    }

    private function dispatchMessage(App $app, Context $ctx): bool
    {
        $text = $ctx->text();
        if ($text === '') {
            return false;
        }

        foreach ($this->patterns as $entry) {
            if (preg_match((string)$entry['regex'], $text, $m) === 1) {
                if (!$this->inAudience($ctx, $entry['opts'])) {
                    continue;
                }
                if ($this->authorized($app, $ctx, $entry['opts'])) {
                    $this->invoke($entry, $app, $ctx, $m);
                }
                return true;
            }
        }

        $lower = strtolower($text);
        foreach ($this->commands as $command => $entries) {
            if (preg_match('/^' . preg_quote($command, '/') . '(?:$|[\s@])/', $lower) === 1) {
                if ($this->runEntries($app, $ctx, $entries)) {
                    return true;
                }
            }
        }

        $key = Bidi::strip($text);
        if (isset($this->texts[$key])) {
            return $this->runEntries($app, $ctx, $this->texts[$key]);
        }

        return $this->dispatchStep($app, $ctx);
    }

    private function dispatchStep(App $app, Context $ctx): bool
    {
        $step = $ctx->step();
        if ($step === '') {
            return false;
        }
        return $this->dispatchPrefix($app, $ctx, $this->steps, $step, 'step');
    }

    /** @param array<string, array<int, array<string, mixed>>> $map */
    private function dispatchPrefix(App $app, Context $ctx, array $map, string $value, string $group): bool
    {
        if (isset($map[$value]) && $this->runEntries($app, $ctx, $map[$value])) {
            return true;
        }
        $pos = strpos($value, '|');
        if ($pos !== false) {
            $pipeBucket = substr($value, 0, $pos + 1);
            foreach ($this->sortedBucket($group, $pipeBucket) as $prefix) {
                if ($prefix !== $value && str_starts_with($value, $prefix) && $this->runEntries($app, $ctx, $map[$prefix])) {
                    return true;
                }
            }
        }
        foreach ($this->sortedBucket($group, '_other') as $prefix) {
            if ($prefix !== $value && str_starts_with($value, $prefix) && $this->runEntries($app, $ctx, $map[$prefix])) {
                return true;
            }
        }
        return false;
    }

    /** @param array<int, array<string, mixed>> $entries */
    private function runEntries(App $app, Context $ctx, array $entries): bool
    {
        foreach ($entries as $entry) {
            if (!$this->inAudience($ctx, $entry['opts'])) {
                continue;
            }
            if (!$this->authorized($app, $ctx, $entry['opts'])) {
                return true;
            }
            $this->invoke($entry, $app, $ctx);
            return true;
        }
        return false;
    }

    /** @param array<string, mixed> $opts */
    private function inAudience(Context $ctx, array $opts): bool
    {
        $raw = $opts['audience'] ?? Audience::Any;
        $audience = $raw instanceof Audience ? $raw : (Audience::tryFrom((string)$raw) ?? Audience::Any);
        return match ($audience) {
            Audience::Admin => $ctx->isAdmin,
            Audience::User  => !$ctx->isAdmin,
            Audience::Any   => true,
        };
    }

    /** @param callable(App, int, string): bool $resolver */
    public function setPermissionResolver(callable $resolver): void
    {
        $this->permResolver = $resolver;
    }

    /** @param array<string, mixed> $opts */
    private function authorized(App $app, Context $ctx, array $opts): bool
    {
        $lang = $ctx->lang();
        if (!empty($opts['ownerOnly']) && !$ctx->isOwner) {
            $denyKey = $opts['denyKey'] ?? null;
            if (is_string($denyKey) && $denyKey !== '') {
                $msg = Lang::t($denyKey, $lang);
            } elseif (!empty($opts['denyMessage'])) {
                $rawDeny = (string)$opts['denyMessage'];
                $msg = $lang === 'en' && preg_match('/[\x{0600}-\x{06FF}]/u', $rawDeny) === 1
                    ? Lang::t('owner_only_deny', $lang)
                    : $rawDeny;
            } else {
                $msg = Lang::t('owner_only_deny', $lang);
            }
            if ($ctx->isCallback()) {
                $app->api()->answerCallback($ctx->callbackId(), $msg, true);
            } else {
                $app->api()->sendText($msg, null, null, $ctx->chatId());
            }
            return false;
        }
        $perm = (string)($opts['perm'] ?? '');
        if ($perm !== '' && !$ctx->isOwner && $this->permResolver !== null) {
            if (!($this->permResolver)($app, $ctx->fromId(), $perm)) {
                $msg = Lang::t('perm_denied', $lang);
                if ($ctx->isCallback()) {
                    $app->api()->answerCallback($ctx->callbackId(), $msg, true);
                } else {
                    $app->api()->sendText($msg, null, null, $ctx->chatId());
                }
                return false;
            }
        }
        return true;
    }

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     * @param array<string, mixed> $opts
     * @return array<string, mixed>
     */
    private function entry(callable|array $handler, array $opts): array
    {
        $lazy = is_array($handler) && isset($handler[0], $handler[1]) && is_string($handler[0]);
        return [
            'handler'    => $handler,
            'lazy'       => $lazy,
            'expectsApp' => null,
            'opts'       => [
                'audience'    => $opts['audience'] ?? Audience::Any,
                'ownerOnly'   => (bool)($opts['ownerOnly'] ?? false),
                'perm'        => isset($opts['perm']) ? (string)$opts['perm'] : '',
                'denyMessage' => $opts['denyMessage'] ?? null,
                'denyKey'     => $opts['denyKey'] ?? null,
            ],
        ];
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    public function resolveExpectsApp(callable|array $handler): bool
    {
        if (is_array($handler) && isset($handler[0], $handler[1]) && is_string($handler[0])) {
            $cacheKey = $handler[0] . '::' . $handler[1];
            if (array_key_exists($cacheKey, $this->expectsAppCache)) {
                return $this->expectsAppCache[$cacheKey];
            }
            return $this->expectsAppCache[$cacheKey] = $this->detectExpectsApp($handler);
        }
        if ($handler instanceof \Closure) {
            $map = $this->closureExpectsAppCache ??= new \WeakMap();
            if ($map->offsetExists($handler)) {
                return (bool)$map->offsetGet($handler);
            }
            $expects = $this->detectExpectsApp($handler);
            $map->offsetSet($handler, $expects);
            return $expects;
        }
        return $this->detectExpectsApp($handler);
    }

    /** @param callable|array{0: class-string, 1: string} $handler */
    private function detectExpectsApp(callable|array $handler): bool
    {
        try {
            $ref = is_array($handler)
                ? new \ReflectionMethod($handler[0], (string)$handler[1])
                : new \ReflectionFunction(\Closure::fromCallable($handler));
            $params = $ref->getParameters();
            if ($params === []) {
                return false;
            }
            $type = $params[0]->getType();
            if ($type instanceof \ReflectionNamedType && $type->getName() === Context::class) {
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            $this->logger?->warn('router reflection fallback: ' . $e->getMessage());
            return true;
        }
    }

    /**
     * @param array<string, mixed> $entry
     * @param array<int|string, mixed>|null $matches
     */
    private function invoke(array $entry, App $app, Context $ctx, ?array $matches = null): mixed
    {
        $handler = $entry['handler'];
        $expectsApp = $entry['expectsApp'] ?? $this->resolveExpectsApp($handler);

        if (!empty($entry['lazy'])) {
            [$class, $method] = $handler;
            $obj = $this->container !== null ? $this->container->get($class) : new $class();
            $callable = [$obj, $method];
        } else {
            $callable = $handler;
        }

        if ($expectsApp) {
            return $matches !== null ? $callable($app, $ctx, $matches) : $callable($app, $ctx);
        }
        return $matches !== null ? $callable($ctx, $matches) : $callable($ctx);
    }
}
