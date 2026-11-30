<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * School-assigned numbers from a pattern such as {YEAR}-{SEQ:5} (gives 2026-00041).
 * Tokens: {YEAR}, {YY}, {LEVEL}, {CAMPUS}, {SEQ:n}. The sequence lives in id_sequences and only
 * ever goes up, so a number is never reused even after a deletion or transfer.
 */
class IdPattern
{
    public const DEFAULT_STUDENT = '{YEAR}-{SEQ:5}';

    public static function next(string $kind = 'student', array $ctx = []): string
    {
        $pattern = (string) (Setting::get($kind.'_no_pattern') ?: self::DEFAULT_STUDENT);
        $reset = (string) (Setting::get($kind.'_no_reset') ?: 'year'); // never, year, level
        $year = $ctx['year'] ?? now()->format('Y');
        $scope = $kind.match ($reset) {
            'never' => '',
            'level' => ':'.$year.':'.($ctx['level'] ?? '0'),
            default => ':'.$year,
        };
        $n = DB::transaction(function () use ($scope) {
            $row = DB::table('id_sequences')->where('scope', $scope)->lockForUpdate()->first();
            $value = ($row->last_value ?? 0) + 1;
            DB::table('id_sequences')->updateOrInsert(['scope' => $scope], ['last_value' => $value, 'updated_at' => now(), 'created_at' => $row->created_at ?? now()]);

            return $value;
        });

        return self::render($pattern, $n, $year, $ctx);
    }

    public static function render(string $pattern, int $n, string $year, array $ctx = []): string
    {
        return preg_replace_callback('/\{(YEAR|YY|LEVEL|CAMPUS|SEQ(?::(\d{1,2}))?)\}/', fn ($m) => match (true) {
            $m[1] === 'YEAR' => $year,
            $m[1] === 'YY' => substr($year, -2),
            $m[1] === 'LEVEL' => (string) ($ctx['level'] ?? ''),
            $m[1] === 'CAMPUS' => (string) ($ctx['campus'] ?? ''),
            default => str_pad((string) $n, (int) ($m[2] ?? 1), '0', STR_PAD_LEFT),
        }, $pattern);
    }

    public static function valid(string $pattern): bool
    {
        return str_contains($pattern, '{SEQ') && preg_replace('/\{(YEAR|YY|LEVEL|CAMPUS|SEQ(:\d{1,2})?)\}/', '', $pattern) === preg_replace('/[{}]/', '', preg_replace('/\{(YEAR|YY|LEVEL|CAMPUS|SEQ(:\d{1,2})?)\}/', '', $pattern));
    }
}
