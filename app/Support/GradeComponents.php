<?php

namespace App\Support;

use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\GradeComponent;
use App\Models\GradeLevel;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The parts a grade is made of. Four are built in (written work, performance tasks, exam, attendance);
 * the school can add its own (e.g. "Culminating activity"), for everyone or one grade level.
 * Attendance is computed from daily attendance, the rest from scores.
 */
class GradeComponents
{
    public const BUILTIN = ['ww' => 'Written work / quizzes', 'pt' => 'Performance tasks / projects', 'qa' => 'Exams / summative', 'at' => 'Attendance'];

    public const COLORS = ['bg-brand-500', 'bg-emerald-500', 'bg-amber-500', 'bg-sky-500', 'bg-fuchsia-500', 'bg-rose-500', 'bg-teal-500', 'bg-lime-500', 'bg-orange-500', 'bg-violet-500'];

    private static ?array $custom = null;

    /** @return array<string, array{label: string, level: ?int}> */
    private static function custom(): array
    {
        if (self::$custom === null || app()->runningUnitTests()) {
            try {
                self::$custom = GradeComponent::orderBy('sort_order')->orderBy('id')->get()
                    ->mapWithKeys(fn ($c) => [$c->key => ['label' => $c->label, 'level' => $c->grade_level_id]])->all();
            } catch (\Throwable) {
                self::$custom = [];
            }
        }

        return self::$custom;
    }

    /** key => label for a grade level (school-wide + that level's own). */
    public static function all(?int $levelId = null): array
    {
        $extra = collect(self::custom())->filter(fn ($c) => $c['level'] === null || $c['level'] === $levelId)->map(fn ($c) => $c['label'])->all();

        return self::BUILTIN + $extra;
    }

    /** Parts that get scored columns (everything but attendance). */
    public static function scorable(?int $levelId = null): array
    {
        return array_diff_key(self::all($levelId), ['at' => true]);
    }

    public static function label(string $key): string
    {
        return self::BUILTIN[$key] ?? (self::custom()[$key]['label'] ?? $key);
    }

    public static function color(string $key, ?int $levelId = null): string
    {
        $i = array_search($key, array_keys(self::all($levelId)), true);

        return self::COLORS[($i === false ? 0 : $i) % count(self::COLORS)];
    }

    /** Built-in columns + extra weights → one key => weight map, limited to the parts that exist for the level. */
    public static function merge(array $builtin, ?array $extra, ?int $levelId = null): array
    {
        $keys = array_keys(self::all($levelId));
        $w = [];
        foreach ($keys as $k) {
            $w[$k] = (int) ($builtin[$k] ?? $extra[$k] ?? 0);
        }

        return $w;
    }

    /** Split a key => weight map into the built-in columns and extra_weights. */
    public static function split(array $weights): array
    {
        $cols = [];
        foreach (['ww', 'pt', 'qa', 'at'] as $k) {
            $cols[$k.'_weight'] = (int) ($weights[$k] ?? 0);
        }
        $extra = array_map('intval', array_diff_key($weights, self::BUILTIN));

        return $cols + ['extra_weights' => $extra ?: null];
    }

    /**
     * Grade levels ticked in a form (levels[]). Null = every level (none or all ticked).
     *
     * @return list<int>|null
     */
    public static function pickedLevels(Request $r, string $field = 'levels'): ?array
    {
        $ids = collect((array) $r->input($field, []))->map(fn ($v) => (int) $v)->filter()->unique()->values();
        $all = GradeLevel::count();

        return $ids->isEmpty() || $ids->count() >= $all ? null : $ids->all();
    }

    public static function flush(): void
    {
        self::$custom = null;
    }

    /**
     * Save categories and weights from a form: ww/pt/qa/at plus custom[i][id|label|weight].
     * Weights go to every subject, or only one grade level's subjects (weights_level).
     */
    public static function saveFrom(Request $r): void
    {
        $d = $r->validate([
            'ww' => 'required|integer|between:0,100', 'pt' => 'required|integer|between:0,100', 'qa' => 'required|integer|between:0,100', 'at' => 'nullable|integer|between:0,100',
            'custom' => 'nullable|array|max:10', 'custom.*.id' => 'nullable|integer|exists:grade_components,id',
            'custom.*.label' => 'nullable|string|max:60', 'custom.*.weight' => 'nullable|integer|between:0,100',
            'levels' => 'nullable|array', 'levels.*' => 'integer|exists:grade_levels,id',
        ], [], ['custom.*.label' => 'category name']);
        $rows = collect($d['custom'] ?? [])->filter(fn ($c) => trim((string) ($c['label'] ?? '')) !== '');
        $weights = ['ww' => (int) $d['ww'], 'pt' => (int) $d['pt'], 'qa' => (int) $d['qa'], 'at' => (int) ($d['at'] ?? 0)];
        $weights += $rows->mapWithKeys(fn ($c, $i) => ['new'.$i => (int) ($c['weight'] ?? 0)])->all();
        if (array_sum($weights) !== 100) {
            throw ValidationException::withMessages(['ww' => 'The weights must add up to 100%. Right now they add up to '.array_sum($weights).'%.']);
        }
        $levels = self::pickedLevels($r);
        DB::transaction(function () use ($rows, $weights, $levels, $r) {
            $keep = [];
            $final = array_intersect_key($weights, self::BUILTIN);
            foreach ($rows as $i => $c) {
                $comp = ! empty($c['id']) ? GradeComponent::find($c['id']) : null;
                if ($comp) {
                    $comp->update(['label' => trim($c['label'])]);
                } else {
                    $comp = GradeComponent::create(['key' => 'tmp'.uniqid(), 'label' => trim($c['label']), 'sort_order' => $i]);
                    $comp->update(['key' => 'c'.$comp->id]);
                }
                $keep[] = $comp->id;
                $final[$comp->key] = $weights['new'.$i];
            }
            if ($r->boolean('custom_present')) {
                // Removed categories: delete only if no score uses them yet; otherwise keep them at 0%.
                foreach (GradeComponent::whereNotIn('id', $keep)->get() as $old) {
                    $used = Assessment::where('component', $old->key)->exists() || Assignment::where('component', $old->key)->exists();
                    $used ? $final[$old->key] = 0 : $old->delete();
                }
            }
            self::flush();
            $cols = self::split($final);
            $cols['extra_weights'] = $cols['extra_weights'] ? json_encode($cols['extra_weights']) : null;
            Subject::query()->when($levels, fn ($q, $l) => $q->whereIn('grade_level_id', $l))->update($cols);
        });
    }
}
