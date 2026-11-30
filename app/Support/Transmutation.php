<?php

namespace App\Support;

use App\Models\Setting;
use App\Services\Grading;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Brief 1.4: the transmutation table that turns an initial grade (weighted average, 0–100) into the
 * quarterly grade. Rows: ['min' => lowest initial grade in the band, 'grade' => transmuted grade].
 * Empty setting = the DepEd table (DepEd Order No. 8, s. 2015). The result is still a 0–100 grade, so
 * each grade level's own grading scale (GradeScale) decides how it is shown afterwards.
 */
class Transmutation
{
    public static function enabled(): bool
    {
        return Setting::get('use_transmutation') === '1';
    }

    /** DepEd's table: 100 → 100, 98.40 → 99 … 60 → 75, 56 → 74 … 0 → 60. Highest band first. */
    public static function deped(): array
    {
        $rows = [];
        for ($g = 100; $g >= 60; $g--) {
            $min = $g === 100 ? 100.0 : ($g >= 75 ? 60 + ($g - 75) * 1.6 : ($g - 60) * 4.0);
            $rows[] = ['min' => round($min, 2), 'grade' => $g];
        }

        return $rows;
    }

    /** The school's own table, or null when it uses DepEd's. */
    public static function custom(): ?array
    {
        $rows = json_decode((string) Setting::get('transmutation_table'), true);

        return is_array($rows) && count($rows) >= 2 ? self::normalize($rows) : null;
    }

    /** @return list<array{min: float, grade: int}> highest band first */
    public static function rows(): array
    {
        return self::custom() ?? self::deped();
    }

    public static function isCustom(): bool
    {
        return self::custom() !== null;
    }

    /** Transmuted grade for an initial grade. DepEd's table uses the exact formula. */
    public static function apply(float $initial): int
    {
        $custom = self::custom();
        if ($custom === null) {
            return Grading::transmute($initial);
        }
        $initial = max(0, min(100, $initial));
        foreach ($custom as $r) {
            if ($initial >= $r['min']) {
                return $r['grade'];
            }
        }

        return end($custom)['grade'];
    }

    private static function normalize(array $rows): array
    {
        return collect($rows)->map(fn ($r) => ['min' => round((float) $r['min'], 2), 'grade' => (int) $r['grade']])
            ->sortByDesc('min')->values()->all();
    }

    /**
     * Validate and store from a form: use_transmutation, transmutation[i][min|grade], transmutation_reset.
     * The table must cover 0–100 with no gaps (last band starts at 0, no two bands start at the same score)
     * and never give a lower grade for a higher initial grade.
     */
    public static function saveFrom(Request $r): void
    {
        if ($r->has('transmutation_present')) {
            Setting::put('use_transmutation', $r->boolean('use_transmutation') ? '1' : '0');
        }
        if ($r->boolean('transmutation_reset')) {
            Setting::put('transmutation_table', '');

            return;
        }
        if (! $r->has('transmutation')) {
            return;
        }
        $d = $r->validate([
            'transmutation' => 'required|array|min:2|max:101',
            'transmutation.*.min' => 'required|numeric|between:0,100',
            'transmutation.*.grade' => 'required|integer|between:0,100',
        ], [], ['transmutation.*.min' => 'initial grade', 'transmutation.*.grade' => 'transmuted grade']);
        $rows = collect(self::normalize($d['transmutation']));
        if ($rows->pluck('min')->unique()->count() !== $rows->count()) {
            throw ValidationException::withMessages(['transmutation' => 'Two rows start at the same initial grade. Each row needs its own starting grade.']);
        }
        if ($rows->last()['min'] !== 0.0) {
            throw ValidationException::withMessages(['transmutation' => 'The last row must start at 0 so every initial grade has a transmuted grade (no gaps).']);
        }
        foreach ($rows->values() as $i => $row) {
            if ($i > 0 && $row['grade'] > $rows[$i - 1]['grade']) {
                throw ValidationException::withMessages(['transmutation' => 'A higher initial grade can never give a lower transmuted grade. Check the row starting at '.$row['min'].'.']);
            }
        }
        // Saving DepEd's own values keeps the exact formula instead of a copy.
        Setting::put('transmutation_table', $rows->all() == self::deped() ? '' : $rows->toJson());
    }
}
