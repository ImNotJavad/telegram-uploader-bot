<?php
declare(strict_types=1);

namespace Uploderbot\Core;

/**
 * کانتینر سبک تزریق وابستگی (DI Container) بدون وابستگی خارجی
 */
final class Container
{
    /** @var array<string, callable(self): object> */
    private array $bindings = [];

    /** @var array<string, bool> */
    private array $singletons = [];

    /** @var array<string, object> */
    private array $instances = [];

    /** @var array<int, string> */
    private array $resolving = [];

    public function instance(string $abstract, object $instance): void
    {
        $this->instances[$abstract] = $instance;
    }

    /** @param callable(self): object $factory */
    public function singleton(string $abstract, callable $factory): void
    {
        $this->bindings[$abstract] = $factory;
        $this->singletons[$abstract] = true;
    }

    /** @param callable(self): object $factory */
    public function bind(string $abstract, callable $factory): void
    {
        $this->bindings[$abstract] = $factory;
        $this->singletons[$abstract] = false;
    }

    public function has(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->bindings[$id]) || class_exists($id);
    }

    /** حذف نمونه‌های کش‌شده کلاس‌های غیرهسته‌ای (مثلاً هنگام جایگزینی API در تست‌ها) */
    public function forgetTransientServices(string ...$keep): void
    {
        $kept = array_flip($keep);
        foreach (array_keys($this->instances) as $key) {
            if (!isset($kept[$key])) {
                unset($this->instances[$key]);
            }
        }
    }

    public function get(string $id): object
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }
        return $this->make($id);
    }

    /** ساخت نمونه با تزریق خودکار سازنده (Autowiring) */
    public function make(string $class): object
    {
        if (isset($this->bindings[$class])) {
            $obj = ($this->bindings[$class])($this);
            if (!empty($this->singletons[$class])) {
                $this->instances[$class] = $obj;
            }
            return $obj;
        }

        if (isset($this->resolving[$class])) {
            throw new \RuntimeException("وابستگی چرخه‌ای در Container: {$class}");
        }
        if (!class_exists($class)) {
            throw new \RuntimeException("کلاس {$class} یافت نشد");
        }

        $this->resolving[$class] = $class;
        try {
            $ref = new \ReflectionClass($class);
            if (!$ref->isInstantiable()) {
                throw new \RuntimeException("کلاس {$class} قابل نمونه‌سازی نیست");
            }
            $ctor = $ref->getConstructor();
            if ($ctor === null || $ctor->getNumberOfParameters() === 0) {
                $obj = $ref->newInstance();
            } else {
                $args = [];
                foreach ($ctor->getParameters() as $param) {
                    $type = $param->getType();
                    if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                        $args[] = $this->get($type->getName());
                        continue;
                    }
                    if ($param->isDefaultValueAvailable()) {
                        $args[] = $param->getDefaultValue();
                        continue;
                    }
                    throw new \RuntimeException("امکان تزریق پارامتر \${$param->getName()} در {$class} وجود ندارد");
                }
                $obj = $ref->newInstanceArgs($args);
            }
            // سرویس‌ها و کنترلرها به‌طور پیش‌فرض یک‌بار در چرخه عمر کانتینر ساخته می‌شوند
            $this->instances[$class] = $obj;
            return $obj;
        } finally {
            unset($this->resolving[$class]);
        }
    }
}
