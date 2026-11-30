<?php

namespace App\Support;

/**
 * Structured names (first, middle, last, suffix) and the named formats forms pick from.
 * Handles Filipino naming: compound surnames ("dela Cruz", "de los Santos"), two given names
 * ("Maria Cristina") and suffixes (Jr., Sr., III).
 */
class PersonName
{
    public const SUFFIXES = ['jr', 'jr.', 'sr', 'sr.', 'ii', 'iii', 'iv', 'v'];

    /** Words that start a compound surname. */
    public const PARTICLES = ['de', 'del', 'dela', 'delos', 'de la', 'de los', 'de las', 'san', 'santa', 'sta.', 'van', 'von', 'da', 'di', 'la', 'los', 'las', 'mac', 'mc'];

    /** Named formats. Each form/template chooses one. */
    public const FORMATS = [
        'full' => 'Juan Miguel dela Cruz Jr.',
        'first_mi_last' => 'Juan M. dela Cruz Jr.',
        'last_first' => 'dela Cruz, Juan Miguel Jr.',
        'last_first_mi' => 'dela Cruz, Juan M. Jr.',
        'last_first_caps' => 'DELA CRUZ, JUAN MIGUEL JR.',
        'first_last' => 'Juan dela Cruz',
    ];

    /**
     * Split a single full name. Returns [first, middle, last, suffix, ambiguous].
     * "ambiguous" is true when the split is a guess (4+ words with no surname particle), so a person can review it.
     */
    public static function split(string $full): array
    {
        $full = trim(preg_replace('/\s+/', ' ', $full));
        if ($full === '') {
            return ['', null, '', null, true];
        }
        // "Last, First Middle" style
        if (str_contains($full, ',')) {
            [$last, $rest] = array_map('trim', explode(',', $full, 2));
            [$f, $m, , $s] = self::split($rest.' X');
            $restWords = explode(' ', $rest);
            $suffix = self::isSuffix(end($restWords)) ? array_pop($restWords) : null;
            $first = $restWords ? array_shift($restWords) : $f;
            $middle = $restWords ? implode(' ', $restWords) : null;

            return [$first, $middle, $last, $suffix ? self::normalSuffix($suffix) : null, false];
        }
        $w = explode(' ', $full);
        $suffix = count($w) > 2 && self::isSuffix(end($w)) ? self::normalSuffix(array_pop($w)) : null;
        if (count($w) === 1) {
            return [$w[0], null, '', $suffix, true];
        }
        // Surname starts at the first particle after the first word ("Juan dela Cruz", "Ana de los Santos").
        $lastStart = count($w) - 1;
        for ($i = 1; $i < count($w) - 1; $i++) {
            if (in_array(mb_strtolower($w[$i]), self::PARTICLES, true)) {
                $lastStart = $i;
                break;
            }
        }
        $last = implode(' ', array_slice($w, $lastStart));
        $given = array_slice($w, 0, $lastStart);
        $first = array_shift($given);
        $middle = $given ? implode(' ', $given) : null;
        $ambiguous = $lastStart === count($w) - 1 && count($w) >= 4;

        return [$first, $middle, $last, $suffix, $ambiguous];
    }

    public static function isSuffix(string $word): bool
    {
        return in_array(mb_strtolower($word), self::SUFFIXES, true);
    }

    private static function normalSuffix(string $s): string
    {
        $l = mb_strtolower(rtrim($s, '.'));

        return in_array($l, ['jr', 'sr'], true) ? ucfirst($l).'.' : mb_strtoupper($l);
    }

    public static function initial(?string $middle): string
    {
        if (! $middle) {
            return '';
        }

        // Compound middle names ("dela Cruz") use the initial of the main word: "C."
        $words = array_values(array_filter(explode(' ', $middle), fn ($x) => ! in_array(mb_strtolower($x), self::PARTICLES, true)));

        return mb_strtoupper(mb_substr($words[0] ?? $middle, 0, 1)).'.';
    }

    public static function format(?string $first, ?string $middle, ?string $last, ?string $suffix, string $format = 'full'): string
    {
        $mi = self::initial($middle);
        $sx = $suffix ? ' '.$suffix : '';
        $out = match ($format) {
            'first_mi_last' => "$first ".($mi ? "$mi " : '').$last.$sx,
            'last_first' => "$last, $first".($middle ? " $middle" : '').$sx,
            'last_first_mi' => "$last, $first".($mi ? " $mi" : '').$sx,
            'last_first_caps' => mb_strtoupper("$last, $first".($middle ? " $middle" : '').$sx),
            'first_last' => "$first $last",
            default => "$first ".($middle ? "$middle " : '').$last.$sx,
        };

        return trim(preg_replace('/\s+/', ' ', $out), ' ,');
    }

    /** Validation rules for a set of name fields, optionally with a prefix (e.g. "guardian_"). */
    public static function rules(string $prefix = '', bool $required = true): array
    {
        $req = $required ? 'required' : 'nullable';

        return [
            $prefix.'first_name' => "$req|max:80",
            $prefix.'middle_name' => 'nullable|max:80',
            $prefix.'last_name' => "$req|max:80",
            $prefix.'suffix' => 'nullable|max:10',
            $prefix.'no_middle_name' => 'boolean',
        ];
    }
}
