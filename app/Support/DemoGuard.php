<?php

namespace App\Support;

use RuntimeException;

class DemoGuard
{
    public const MESSAGE = 'Demo data uses known passwords, so it is not loaded on a live (production) school. Use a sandbox copy instead.';

    public static function allowed(): bool
    {
        return ! app()->environment('production') || School::isSandbox();
    }

    public static function ensure(): void
    {
        if (! self::allowed()) {
            throw new RuntimeException(self::MESSAGE);
        }
    }
}
