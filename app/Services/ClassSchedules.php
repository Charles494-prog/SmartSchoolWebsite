<?php

namespace App\Services;

use App\Models\GradeLevel;
use App\Models\SessionTemplate;
use Illuminate\Support\Facades\DB;

/**
 * Section 1.3: which class schedule (session template) each grade level follows, and per-level breaks.
 * Used by the setup wizard and Settings → Class schedules (same partial, same rules).
 */
class ClassSchedules
{
    /** Divisions that get no breaks unless typed in (college classes run back to back). */
    public const NO_DEFAULT_BREAKS = ['college'];

    /** The usual Philippine shifts, created once so a school can pick them right away. */
    public static function ensurePresets(): void
    {
        $presets = [
            'Morning shift' => ['06:00', '12:00', 'Recess 09:00-09:20'],
            'Afternoon shift' => ['12:30', '18:30', 'Recess 15:30-15:50'],
        ];
        foreach ($presets as $name => [$start, $end, $breaks]) {
            if (! SessionTemplate::where('name', $name)->exists()) {
                SessionTemplate::create(['name' => $name, 'day_start' => $start, 'day_end' => $end, 'period_minutes' => 60, 'breaks_text' => $breaks]);
            }
        }
    }

    public static function noDefaultBreaks(GradeLevel $g): bool
    {
        return in_array($g->department, self::NO_DEFAULT_BREAKS, true);
    }

    public static function rules(): array
    {
        return [
            'template' => 'array',
            'template.*' => 'nullable|integer|exists:session_templates,id',
            'breaks' => 'array',
            'breaks.*' => 'nullable|string|max:255',
        ];
    }

    /**
     * @param  array<int|string, int|string|null>  $templates  grade level id => template id
     * @param  array<int|string, string|null>  $breaks  grade level id => "Recess 09:30-09:45; ..." (blank = template's breaks)
     */
    public static function save(array $templates, array $breaks): int
    {
        $levels = GradeLevel::whereIn('id', array_keys($templates + $breaks))->get();
        DB::transaction(function () use ($levels, $templates, $breaks) {
            foreach ($levels as $g) {
                $text = trim((string) ($breaks[$g->id] ?? ''));
                $override = $text !== '' ? SchoolDay::parseBreaks($text) : (self::noDefaultBreaks($g) ? [] : null);
                $g->session_template_id = array_key_exists($g->id, $templates) ? ($templates[$g->id] ?: null) : $g->session_template_id;
                $g->break_overrides = $override;
                $g->save();
            }
        });

        return $levels->count();
    }
}
