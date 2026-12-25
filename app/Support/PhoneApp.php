<?php

namespace App\Support;

class PhoneApp
{
    public const AGENT = 'ESkwelaApp/';

    public const CHANGE_SCHOOL = 'eskwela://change-school';

    public static function isOpen(): bool
    {
        return str_contains((string) request()->userAgent(), self::AGENT);
    }
}
