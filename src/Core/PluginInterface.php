<?php
declare(strict_types=1);

namespace Uploderbot\Core;

/**
 * قرارداد هر افزونه ربات
 */
interface PluginInterface
{
    /** نام نمایشی افزونه */
    public function name(): string;

    /** توضیح یک‌خطی افزونه */
    public function description(): string;

    /**
     * راه‌اندازی افزونه: ثبت هوک‌ها/مسیرها/هندلرها
     */
    public function boot(App $app, PluginManager $manager): void;
}
