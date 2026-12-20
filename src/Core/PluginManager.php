<?php
declare(strict_types=1);

namespace Uploderbot\Core;

/**
 * مدیر افزونه‌ها (کشف از plugins/<Name>/Plugin.php و مدیریت هوک‌ها)
 */
final class PluginManager
{
    /** @var array<string, array<int, callable>> */
    private array $hooks = [];

    /** @var array<string, string> */
    private array $loaded = [];

    /** @var array<int, string> */
    private readonly array $disabled;

    /** @param array<int, mixed> $disabled */
    public function __construct(
        private readonly App $app,
        array $disabled = [],
    ) {
        $this->disabled = array_map('strval', $disabled);
    }

    public function discover(string $pluginsDir): void
    {
        if (!is_dir($pluginsDir)) {
            return;
        }
        $entries = scandir($pluginsDir) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || !is_dir($pluginsDir . '/' . $entry)) {
                continue;
            }
            if (in_array($entry, $this->disabled, true)) {
                continue;
            }
            $file = $pluginsDir . '/' . $entry . '/Plugin.php';
            if (!is_file($file)) {
                continue;
            }
            $class = 'Uploderbot\\Plugins\\' . $entry . '\\Plugin';
            if (!class_exists($class)) {
                require_once $file;
            }
            if (!class_exists($class)) {
                $this->app->logger()->warn("plugin {$entry}: کلاس {$class} یافت نشد");
                continue;
            }
            try {
                $plugin = new $class();
                if (!$plugin instanceof PluginInterface) {
                    $this->app->logger()->warn("plugin {$entry}: کلاس {$class} باید PluginInterface را پیاده کند");
                    continue;
                }
                $plugin->boot($this->app, $this);
                $this->loaded[$entry] = $class;
                $this->app->logger()->debug("plugin {$entry} loaded");
            } catch (\Throwable $e) {
                $this->app->logger()->exception($e);
            }
        }
    }

    /** @return array<string, string> */
    public function loaded(): array
    {
        return $this->loaded;
    }

    public function on(string $hook, callable $callback): void
    {
        $this->hooks[$hook][] = $callback;
    }

    /** @param array<string, mixed> $payload */
    public function fire(string $hook, array $payload = []): bool
    {
        $cancelled = false;
        foreach ($this->hooks[$hook] ?? [] as $callback) {
            try {
                if ($callback($payload) === true) {
                    $cancelled = true;
                }
            } catch (\Throwable $e) {
                $this->app->logger()->exception($e);
            }
        }
        return $cancelled;
    }
}
