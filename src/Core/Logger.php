<?php
declare(strict_types=1);

namespace Uploderbot\Core;

/**
 * لاگر سطح‌بندی‌شده با پشتیبانی trace_id، قفل هم‌زمان، چرخش ماهانه و چرخش حجم‌محور
 */
final class Logger
{
    public const array LEVELS = ['debug' => 0, 'info' => 1, 'warn' => 2, 'error' => 3];
    public const int DEFAULT_MAX_BYTES   = 10485760; // 10 MB
    public const int DEFAULT_MAX_ROTATED = 5;

    private const int MAX_STACK_FRAMES = 8;
    private const int MAX_TRACE_CHARS  = 1200;

    private readonly string $dir;
    private readonly string $fileStem;
    private readonly string $fileExt;
    private readonly string $level;
    private readonly int $maxFileBytes;
    private readonly int $maxRotatedFiles;
    private readonly string $defaultTraceId;

    private ?string $explicitTraceId = null;

    /** @var list<string> */
    private array $traceScopes = [];

    /** @var array<string, int> */
    private array $throttledAt = [];

    public function __construct(
        string $logFilePath,
        string $level = 'info',
        int $maxFileBytes = self::DEFAULT_MAX_BYTES,
        int $maxRotatedFiles = self::DEFAULT_MAX_ROTATED,
    ) {
        $this->dir             = dirname($logFilePath);
        $base                  = basename($logFilePath);
        $stem                  = pathinfo($base, PATHINFO_FILENAME);
        $ext                   = pathinfo($base, PATHINFO_EXTENSION);
        $this->fileStem        = $stem !== '' ? $stem : 'error';
        $this->fileExt         = $ext !== '' ? $ext : 'log';
        $this->level           = isset(self::LEVELS[$level]) ? $level : 'info';
        $this->maxFileBytes    = max(0, $maxFileBytes);
        $this->maxRotatedFiles = max(1, $maxRotatedFiles);
        $this->defaultTraceId  = (PHP_SAPI === 'cli' ? 'cli_' : 'req_') . bin2hex(random_bytes(4));

        if (!is_dir($this->dir)) {
            @mkdir($this->dir, 0755, true);
        }
        $htaccess = $this->dir . '/.htaccess';
        if (is_dir($this->dir) && basename($this->dir) !== 'tests' && !is_file($htaccess)) {
            @file_put_contents(
                $htaccess,
                "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n"
            );
        }
    }

    public function dir(): string
    {
        return $this->dir;
    }

    public function activeFilePath(?string $ym = null): string
    {
        return $this->dir . '/' . $this->fileStem . '-' . ($ym ?? date('Y-m')) . '.' . $this->fileExt;
    }

    public function activeFileSize(): int
    {
        $file = $this->activeFilePath();
        if (!is_file($file)) {
            return 0;
        }
        clearstatcache(true, $file);
        return max(0, (int)@filesize($file));
    }

    public function setTraceId(?string $traceId): void
    {
        $clean = $traceId !== null ? trim(str_replace(["\r", "\n", ' '], '', $traceId)) : null;
        $this->explicitTraceId = ($clean !== null && $clean !== '') ? $clean : null;
    }

    public function pushTrace(string $scope): void
    {
        $clean = trim(str_replace(["\r", "\n", ' '], '', $scope));
        if ($clean !== '') {
            $this->traceScopes[] = $clean;
        }
    }

    public function popTrace(): void
    {
        array_pop($this->traceScopes);
    }

    public function traceId(): string
    {
        $base = $this->explicitTraceId ?? $this->defaultTraceId;
        if ($this->traceScopes === []) {
            return $base;
        }
        return $base . '|' . implode('|', $this->traceScopes);
    }

    /** @template T @param callable(): T $fn @return T */
    public function withTrace(string $scope, callable $fn): mixed
    {
        $this->pushTrace($scope);
        try {
            return $fn();
        } finally {
            $this->popTrace();
        }
    }

    public function debug(string $message): void { $this->write('debug', $message); }
    public function info(string $message): void  { $this->write('info', $message); }
    public function warn(string $message): void  { $this->write('warn', $message); }
    public function error(string $message): void { $this->write('error', $message); }

    public function warnThrottled(string $bucket, string $message, int $cooldownSeconds = 60): bool
    {
        return $this->writeThrottled('warn', $bucket, $message, $cooldownSeconds);
    }

    public function debugThrottled(string $bucket, string $message, int $cooldownSeconds = 60): bool
    {
        return $this->writeThrottled('debug', $bucket, $message, $cooldownSeconds);
    }

    public function exception(\Throwable $e, string $context = ''): void
    {
        $prefix = $context !== '' ? "[{$context}] " : '';
        $msg = $this->sanitize($e->getMessage());
        $file = $this->shortPath($e->getFile());
        $eClass = $e::class;
        $summary = "{$prefix}EXCEPTION {$eClass}: {$msg} @ {$file}:{$e->getLine()}";

        $prev = $e->getPrevious();
        if ($prev !== null) {
            $prevClass = $prev::class;
            $prevMsg = $this->sanitize($prev->getMessage());
            $summary .= " | prev: {$prevClass}: {$prevMsg} @ {$this->shortPath($prev->getFile())}:{$prev->getLine()}";
        }

        $traceStr = $this->formatBoundedTrace($e);
        if ($traceStr !== '') {
            $summary .= " | trace: {$traceStr}";
        }

        $this->error($summary);
    }

    /** تعداد خطاهای [error] در ماه جاری (برای گزارش /health) */
    public function currentMonthErrorCount(): int
    {
        $baseFile = $this->activeFilePath();
        $candidates = [$baseFile];
        for ($i = 1; $i <= $this->maxRotatedFiles; $i++) {
            $rotated = $baseFile . '.' . $i;
            if (is_file($rotated)) {
                $candidates[] = $rotated;
            }
        }

        $count = 0;
        foreach ($candidates as $file) {
            if (!is_file($file) || !is_readable($file)) {
                continue;
            }
            $fh = @fopen($file, 'rb');
            if ($fh === false) {
                continue;
            }
            try {
                while (($line = fgets($fh)) !== false) {
                    if (str_contains($line, '] [error] ')) {
                        $count++;
                    }
                }
            } finally {
                fclose($fh);
            }
        }
        return $count;
    }

    /** پاک‌سازی فایل‌های لاگ ماه‌های قدیمی‌تر از $keepMonths ماه */
    public function prune(int $keepMonths = 3): int
    {
        if (!is_dir($this->dir)) {
            return 0;
        }
        $cutoffYm = date('Y-m', strtotime('-' . max(1, $keepMonths) . ' months'));
        $removed = 0;
        $pattern = '/^' . preg_quote($this->fileStem, '/') . '-(\d{4}-\d{2})\.' . preg_quote($this->fileExt, '/') . '(?:\.\d+|\.lock)?$/';
        $files = scandir($this->dir) ?: [];
        foreach ($files as $name) {
            if (preg_match($pattern, $name, $m) === 1 && $m[1] < $cutoffYm) {
                if (@unlink($this->dir . '/' . $name)) {
                    $removed++;
                }
            }
        }
        return $removed;
    }

    private function writeThrottled(string $level, string $bucket, string $message, int $cooldownSeconds): bool
    {
        if ((self::LEVELS[$level] ?? 3) < (self::LEVELS[$this->level] ?? 1)) {
            return false;
        }
        $now = time();
        $key = $level . ':' . $bucket;
        if (isset($this->throttledAt[$key]) && ($now - $this->throttledAt[$key]) < max(1, $cooldownSeconds)) {
            return false;
        }
        if (count($this->throttledAt) >= 200) {
            array_shift($this->throttledAt);
        }
        $this->throttledAt[$key] = $now;
        $this->write($level, $message);
        return true;
    }

    private function write(string $level, string $message): void
    {
        if ((self::LEVELS[$level] ?? 3) < (self::LEVELS[$this->level] ?? 1)) {
            return;
        }
        $file = $this->activeFilePath();
        if ($this->maxFileBytes > 0) {
            clearstatcache(true, $file);
            if (is_file($file) && (int)@filesize($file) >= $this->maxFileBytes) {
                $this->rotateIfNeeded($file);
            }
        }
        $clean = $this->sanitize($message);
        $line = '[' . date('Y-m-d H:i:s') . "] [{$level}] [trace_id=" . $this->traceId() . "] {$clean}\n";
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }

    private function rotateIfNeeded(string $file): void
    {
        $lockPath = $file . '.lock';
        $fp = @fopen($lockPath, 'c');
        if ($fp !== false) {
            if (!@flock($fp, LOCK_EX)) {
                fclose($fp);
                return;
            }
        }

        try {
            clearstatcache(true, $file);
            if (!is_file($file) || (int)@filesize($file) < $this->maxFileBytes) {
                return;
            }
            $oldest = $file . '.' . $this->maxRotatedFiles;
            if (is_file($oldest)) {
                @unlink($oldest);
            }
            for ($i = $this->maxRotatedFiles - 1; $i >= 1; $i--) {
                $src = $file . '.' . $i;
                if (is_file($src)) {
                    @rename($src, $file . '.' . ($i + 1));
                }
            }
            @rename($file, $file . '.1');
        } finally {
            if ($fp !== false) {
                @flock($fp, LOCK_UN);
                fclose($fp);
            }
        }
    }

    private function formatBoundedTrace(\Throwable $e): string
    {
        $frames = $e->getTrace();
        if ($frames === []) {
            return '';
        }
        $parts = [];
        $slice = array_slice($frames, 0, self::MAX_STACK_FRAMES);
        foreach ($slice as $idx => $frame) {
            $file = isset($frame['file']) ? $this->shortPath((string)$frame['file']) : '[internal]';
            $line = isset($frame['line']) ? (string)$frame['line'] : '0';
            $call = '';
            if (isset($frame['class'])) {
                $call .= $frame['class'] . ($frame['type'] ?? '->');
            }
            $call .= (string)($frame['function'] ?? '');
            $parts[] = "#{$idx} {$file}({$line}): {$call}()";
        }
        $extra = count($frames) - count($slice);
        if ($extra > 0) {
            $parts[] = "(+{$extra} more)";
        }
        $joined = $this->sanitize(implode(' <- ', $parts));
        if (mb_strlen($joined, 'UTF-8') > self::MAX_TRACE_CHARS) {
            return mb_substr($joined, 0, self::MAX_TRACE_CHARS - 3, 'UTF-8') . '...';
        }
        return $joined;
    }

    private function shortPath(string $path): string
    {
        if (defined('UPLODERBOT_ROOT')) {
            $root = rtrim(str_replace('\\', '/', (string)UPLODERBOT_ROOT), '/') . '/';
            $norm = str_replace('\\', '/', $path);
            if (str_starts_with($norm, $root)) {
                return substr($norm, strlen($root));
            }
        }
        return $path;
    }

    private function sanitize(string $text): string
    {
        $singleLine = trim(str_replace(["\r\n", "\r", "\n"], ' ', $text));
        $redacted = (string)(preg_replace('/bot\d+:[A-Za-z0-9_-]{10,}/', 'bot<REDACTED>', $singleLine) ?? $singleLine);
        return (string)(preg_replace('#([a-zA-Z0-9+.-]+://)[^/\s@]+:[^/\s@]+@#', '$1<REDACTED>@', $redacted) ?? $redacted);
    }
}
