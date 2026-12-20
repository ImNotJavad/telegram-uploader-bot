<?php
declare(strict_types=1);

namespace Uploderbot\Shared;

/**
 * ابزار جهت‌دهی دوطرفه متن (RTL برای فارسی و LTR برای انگلیسی) مطابق استاندارد Unicode Bidi برای تلگرام
 *
 * - هر خط در فارسی با RLM (\u{200F}) لنگر می‌شود تا تلگرام پاراگراف را همیشه راست‌چین رندر کند.
 * - هر خط در انگلیسی با LRM (\u{200E}) لنگر می‌شود تا حتی با نام/کپشن فارسی، پاراگراف چپ‌چین بماند.
 * - توکن‌های LTR دارای علائم نگارشی (لینک‌ها، @آیدی‌ها، فرمان‌های /cmd، تاریخ‌ها و <code>های حاوی علامت)
 *   در فارسی با LRI..PDI ایزوله می‌شوند (بیرون از تگ <code> تا کپی تک‌لمسی در تلگرام تمیز بماند).
 * - عبارات فارسی درون متن انگلیسی با RLI..PDI ایزوله می‌شوند تا علائم انگلیسی برعکس نشوند.
 */
final class Bidi
{
    public const string RLM = "\u{200F}";
    public const string LRM = "\u{200E}";
    public const string LRI = "\u{2066}";
    public const string RLI = "\u{2067}";
    public const string PDI = "\u{2069}";

    public static function isRtl(string $lang): bool
    {
        return Lang::normalize($lang) !== 'en';
    }

    /** حذف کاراکترهای نامرئی جهت‌دهی برای تطبیق تمیز دکمه‌ها در Router */
    public static function strip(string $text): string
    {
        $clean = str_replace([self::RLM, self::LRM, self::LRI, self::RLI, self::PDI], '', $text);
        return trim($clean);
    }

    /** جهت‌دهی متن HTML تلگرام (ایمن نسبت به تگ‌ها و بلوک‌های <code>/<pre>) */
    public static function formatHtml(string $text, string $lang): string
    {
        if ($text === '') {
            return '';
        }
        $rtl = self::isRtl($lang);
        $anchor = $rtl ? self::RLM : self::LRM;
        $lines = explode("\n", $text);
        $inPre = false;
        $inCode = false;

        foreach ($lines as $idx => $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            if (!$inPre && !$inCode) {
                $line = $rtl
                    ? self::isolateLtrInHtmlLine($line)
                    : self::isolateRtlInHtmlLine($line);

                if (!str_starts_with($line, $anchor)) {
                    // اگر خط با لنگر مخالف شروع شده باشد، جایگزینش کن
                    $opposite = $rtl ? self::LRM : self::RLM;
                    if (str_starts_with($line, $opposite)) {
                        $line = substr($line, strlen($opposite));
                    }
                    $line = $anchor . $line;
                }
                $lines[$idx] = $line;
            }

            // پیگیری تگ‌های چندخطی <pre> و <code>
            $openPre = preg_match_all('/<pre(?:\s[^>]*)?>/i', $line);
            $closePre = preg_match_all('/<\/pre>/i', $line);
            if ($openPre > $closePre) {
                $inPre = true;
            } elseif ($closePre > $openPre) {
                $inPre = false;
            }

            $openCode = preg_match_all('/<code(?:\s[^>]*)?>/i', $line);
            $closeCode = preg_match_all('/<\/code>/i', $line);
            if ($openCode > $closeCode) {
                $inCode = true;
            } elseif ($closeCode > $openCode) {
                $inCode = false;
            }
        }

        return implode("\n", $lines);
    }

    /** جهت‌دهی متن ساده (toast/alert دکمه‌ها، عنوان/توضیح inline) */
    public static function formatPlain(string $text, string $lang): string
    {
        if ($text === '') {
            return '';
        }
        $rtl = self::isRtl($lang);
        $anchor = $rtl ? self::RLM : self::LRM;
        $opposite = $rtl ? self::LRM : self::RLM;
        $lines = explode("\n", $text);

        foreach ($lines as $idx => $line) {
            if (trim($line) === '') {
                continue;
            }
            $line = $rtl
                ? self::isolateLtrPlain($line)
                : self::isolateRtlPlain($line);

            if (str_starts_with($line, $opposite)) {
                $line = substr($line, strlen($opposite));
            }
            if (!str_starts_with($line, $anchor)) {
                $line = $anchor . $line;
            }
            $lines[$idx] = $line;
        }

        return implode("\n", $lines);
    }

    /** محدود کردن ایمن طول کپشن پس از اعمال نشانگرهای Bidi به سقف ۱۰۲۴ کاراکتر تلگرام */
    public static function limitCaption(string $caption, int $max = 1024): string
    {
        if (mb_strlen($caption, 'UTF-8') <= $max) {
            return $caption;
        }
        $plain = strip_tags($caption);
        return mb_substr($plain, 0, max(1, $max - 1), 'UTF-8') . '…';
    }

    private static function isolateLtrInHtmlLine(string $line): string
    {
        // ایزوله‌سازی <code>...</code> فقط برای توکن‌های غیرفارسیِ دارای علائم نگارشی (- / @ : . فاصله)
        // تا هم کدهای ساده مثل <code>ABC123</code> بدون تغییر بمانند، هم متن فارسی داخل <code> چپ‌چین نشود،
        // و هم آیدی‌های منفی/لینک/تاریخ/فرمان برعکس نشوند
        $line = preg_replace_callback(
            '/(?<!' . self::LRI . ')(<code(?:\s[^>]*)?>([^<]+)<\/code>)(?!' . self::PDI . ')/u',
            static function (array $m): string {
                $inner = $m[2];
                if (
                    preg_match('/[\x{0600}-\x{06FF}]/u', $inner) !== 1
                    && preg_match('/[A-Za-z0-9]/', $inner) === 1
                    && preg_match('/[^A-Za-z0-9]/', $inner) === 1
                ) {
                    return self::LRI . $m[1] . self::PDI;
                }
                return $m[1];
            },
            $line
        ) ?? $line;

        $parts = preg_split('/(<[^>]+>)/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) {
            return $line;
        }

        $codeDepth = 0;
        $preDepth = 0;
        $aDepth = 0;
        foreach ($parts as $i => $part) {
            if ($part === '') {
                continue;
            }
            if ($part[0] === '<') {
                if (preg_match('/^<code(?:\s|>)/i', $part)) {
                    $codeDepth++;
                } elseif (preg_match('/^<\/code>/i', $part)) {
                    $codeDepth = max(0, $codeDepth - 1);
                } elseif (preg_match('/^<pre(?:\s|>)/i', $part)) {
                    $preDepth++;
                } elseif (preg_match('/^<\/pre>/i', $part)) {
                    $preDepth = max(0, $preDepth - 1);
                } elseif (preg_match('/^<a(?:\s|>)/i', $part)) {
                    $aDepth++;
                } elseif (preg_match('/^<\/a>/i', $part)) {
                    $aDepth = max(0, $aDepth - 1);
                }
                continue;
            }
            if ($codeDepth > 0 || $preDepth > 0 || $aDepth > 0) {
                continue;
            }
            $parts[$i] = self::isolateLtrPlain($part);
        }

        return implode('', $parts);
    }

    private static function isolateRtlInHtmlLine(string $line): string
    {
        $parts = preg_split('/(<[^>]+>)/u', $line, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) {
            return $line;
        }

        $codeDepth = 0;
        $preDepth = 0;
        foreach ($parts as $i => $part) {
            if ($part === '') {
                continue;
            }
            if ($part[0] === '<') {
                if (preg_match('/^<code(?:\s|>)/i', $part)) {
                    $codeDepth++;
                } elseif (preg_match('/^<\/code>/i', $part)) {
                    $codeDepth = max(0, $codeDepth - 1);
                } elseif (preg_match('/^<pre(?:\s|>)/i', $part)) {
                    $preDepth++;
                } elseif (preg_match('/^<\/pre>/i', $part)) {
                    $preDepth = max(0, $preDepth - 1);
                }
                continue;
            }
            if ($codeDepth > 0 || $preDepth > 0) {
                continue;
            }
            $parts[$i] = self::isolateRtlPlain($part);
        }

        return implode('', $parts);
    }

    private static function isolateLtrPlain(string $text): string
    {
        if (str_contains($text, self::LRI)) {
            return $text;
        }
        return preg_replace(
            '/(https?:\/\/[^\s<>]+|(?<![\w@])@[A-Za-z][A-Za-z0-9_]{2,}|(?<![\w\/])\/[a-z][a-z0-9_]*|\b\d{4}[-\/]\d{2}[-\/]\d{2}(?:\s+\d{2}:\d{2}(?::\d{2})?)?\b)/u',
            self::LRI . '$1' . self::PDI,
            $text
        ) ?? $text;
    }

    private static function isolateRtlPlain(string $text): string
    {
        if (str_contains($text, self::RLI) || preg_match('/[\x{0600}-\x{06FF}]/u', $text) !== 1) {
            return $text;
        }
        return preg_replace(
            '/([\x{0600}-\x{06FF}](?:[\x{0600}-\x{06FF}\x{200C}\s]*[\x{0600}-\x{06FF}])?)/u',
            self::RLI . '$1' . self::PDI,
            $text
        ) ?? $text;
    }
}
