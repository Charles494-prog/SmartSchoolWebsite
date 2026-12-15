<?php

namespace App\Support;

use App\Models\Setting;

class BrandColor
{
    public const DEFAULT = '#2f6f62';

    public const PRESETS = [
        'green' => '#2f6f62',
        'blue' => '#1d4ed8',
        'navy' => '#1e3a8a',
        'maroon' => '#800020',
        'purple' => '#6b21a8',
        'red' => '#b91c1c',
        'orange' => '#c2410c',
        'gold' => '#a16207',
    ];

    private const LIGHT_BG = '#f7f7f5';

    public static function valid(?string $hex): bool
    {
        return is_string($hex) && preg_match('/^#[0-9a-fA-F]{6}$/', $hex) === 1;
    }

    public static function current(): string
    {
        $v = Setting::get('brand_color');

        return self::valid($v) ? strtolower($v) : self::DEFAULT;
    }

    public static function isDefault(?string $hex = null): bool
    {
        return strtolower($hex ?? self::current()) === self::DEFAULT;
    }

    public static function base(string $hex): array
    {
        $c = strtolower($hex);
        $adjusted = false;
        for ($i = 0; $i < 25 && (self::contrast('#ffffff', $c) < 4.5 || self::contrast($c, self::LIGHT_BG) < 4.5); $i++) {
            $c = self::mix($c, '#000000', 0.08);
            $adjusted = true;
        }

        return [$c, $adjusted];
    }

    public static function scale(string $hex): array
    {
        [$b] = self::base($hex);
        $out = [];
        foreach ([50 => 0.93, 100 => 0.86, 200 => 0.7, 300 => 0.52, 400 => 0.32, 500 => 0.14] as $k => $t) {
            $out[$k] = self::mix($b, '#ffffff', $t);
        }
        $out[600] = $b;
        foreach ([700 => 0.18, 800 => 0.34, 900 => 0.48, 950 => 0.62] as $k => $t) {
            $out[$k] = self::mix($b, '#000000', $t);
        }

        return $out;
    }

    public static function css(?string $hex = null): string
    {
        $hex ??= self::current();
        if (self::isDefault($hex) || ! self::valid($hex)) {
            return '';
        }
        $vars = fn (array $s) => collect($s)->map(fn ($v, $k) => "--color-brand-{$k}: {$v};")->implode(' ');

        return ':root:not(.dark) { '.$vars(self::scale($hex)).' }';
    }

    public static function note(string $hex): ?string
    {
        return self::valid($hex) && self::base($hex)[1] ? __('settings.brand_adjusted') : null;
    }

    public static function mix(string $a, string $b, float $t): string
    {
        $x = self::rgb($a);
        $y = self::rgb($b);

        return sprintf('#%02x%02x%02x', ...array_map(fn ($i) => (int) round($x[$i] + ($y[$i] - $x[$i]) * $t), [0, 1, 2]));
    }

    public static function contrast(string $a, string $b): float
    {
        $l1 = self::luminance($a);
        $l2 = self::luminance($b);

        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function ($v) {
            $v /= 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    private static function rgb(string $hex): array
    {
        $h = ltrim($hex, '#');

        return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))];
    }
}
