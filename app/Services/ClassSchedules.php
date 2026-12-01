<?php

namespace App\Services;

use App\Models\GradeLevel;
use App\Models\SessionTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
            'breaks.*' => 'nullable',
            'breaks.*.*.label' => 'nullable|string|max:40',
            'breaks.*.*.start_time' => 'nullable|date_format:H:i',
            'breaks.*.*.duration_minutes' => 'nullable|integer|between:5,240',
            'break_mode' => 'array',
            'break_mode.*' => 'nullable|in:inherit,override',
        ];
    }

    /** Break presets offered in the editor (label => minutes). */
    public const BREAK_PRESETS = ['Recess' => 20, 'Lunch' => 60];

    /** Rules for one schedule (name, day, period length, ordered breaks). */
    public static function templateRules(): array
    {
        return [
            'name' => 'required|string|max:60',
            'day_start' => 'required|date_format:H:i',
            'day_end' => 'required|date_format:H:i|after:day_start',
            'period_minutes' => 'required|integer|between:15,180',
        ] + self::breakRules('breaks');
    }

    public static function breakRules(string $prefix): array
    {
        return [
            $prefix => 'nullable|array|max:10',
            $prefix.'.*.label' => 'required|string|max:40',
            $prefix.'.*.start_time' => 'required|date_format:H:i',
            $prefix.'.*.duration_minutes' => 'required|integer|between:5,240',
        ];
    }

    /** Throws a validation error when breaks overlap or fall outside the day. */
    public static function assertBreaks(array $breaks, string $start, string $end, string $field = 'breaks'): void
    {
        if ($problems = SchoolDay::breakProblems($breaks, $start, $end)) {
            throw ValidationException::withMessages([$field => $problems]);
        }
    }

    public static function saveTemplate(?SessionTemplate $t, array $d): SessionTemplate
    {
        self::assertBreaks($d['breaks'] ?? [], $d['day_start'], $d['day_end']);
        $t ??= new SessionTemplate;
        $t->fill(['name' => $d['name'], 'day_start' => $d['day_start'], 'day_end' => $d['day_end'], 'period_minutes' => (int) $d['period_minutes'], 'breaks' => SchoolDay::storeBreaks($d['breaks'] ?? [])])->save();

        return $t;
    }

    /** "Only this level": a copy of the schedule with the changes, used by that one level. */
    public static function saveForOneLevel(SessionTemplate $t, GradeLevel $g, array $d): SessionTemplate
    {
        return DB::transaction(function () use ($g, $d) {
            $copy = self::saveTemplate(null, ['name' => mb_substr($d['name'].' ('.$g->name.')', 0, 60)] + $d);
            $g->update(['session_template_id' => $copy->id]);

            return $copy;
        });
    }

    public static function duplicate(SessionTemplate $t): SessionTemplate
    {
        return SessionTemplate::create(['name' => mb_substr(__('schedule.copy_of', ['name' => $t->name]), 0, 60), 'day_start' => $t->day_start, 'day_end' => $t->day_end, 'period_minutes' => $t->period_minutes, 'breaks' => SchoolDay::storeBreaks($t->breaks ?? [])]);
    }

    /** Levels that follow this schedule (levels with no schedule follow the default one). */
    public static function usedBy(SessionTemplate $t): int
    {
        return GradeLevel::where('session_template_id', $t->id)->count() + ($t->is_default ? GradeLevel::whereNull('session_template_id')->count() : 0);
    }

    /**
     * @param  array<int|string, int|string|null>  $templates  grade level id => template id
     * @param  array<int|string, string|array|null>  $breaks  grade level id => rows [{label, start_time, duration_minutes}] or old text "Recess 09:30-09:45; ..."
     * @param  array<int|string, string|null>  $modes  grade level id => inherit|override (missing = override when breaks given)
     */
    public static function save(array $templates, array $breaks, array $modes = []): int
    {
        $levels = GradeLevel::whereIn('id', array_keys($templates + $breaks + $modes))->get();
        $errors = [];
        DB::transaction(function () use ($levels, $templates, $breaks, $modes, &$errors) {
            foreach ($levels as $g) {
                $raw = $breaks[$g->id] ?? null;
                $rows = is_array($raw) ? SchoolDay::storeBreaks($raw) : SchoolDay::storeBreaks(SchoolDay::parseBreaks(trim((string) $raw)));
                $mode = $modes[$g->id] ?? (($rows || (is_array($raw) && $raw !== [])) ? 'override' : 'inherit');
                $override = $mode === 'override' ? $rows : (self::noDefaultBreaks($g) && ! array_key_exists($g->id, $modes) ? [] : null);
                $g->session_template_id = array_key_exists($g->id, $templates) ? ($templates[$g->id] ?: null) : $g->session_template_id;
                if ($override) {
                    $t = SchoolDay::template($g);
                    foreach (SchoolDay::breakProblems($override, $t?->day_start ?? '00:00', $t?->day_end ?? '23:59') as $p) {
                        $errors['breaks.'.$g->id][] = $g->name.': '.$p;
                    }
                }
                $g->break_overrides = $override;
                $g->save();
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
        });

        return $levels->count();
    }
}
