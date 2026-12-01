<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Subject;
use App\Models\User;
use App\Support\Role;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phase 10: departments (who approves a subject's grades first) shared by the setup wizard and Manage → Departments.
 * A department groups subjects and has one head; a subject belongs to at most one department.
 */
class Departments
{
    /** Subject name patterns that point to a department name pattern (case-insensitive). */
    public const KEYWORDS = [
        'math' => '/math|algebra|geometry|calculus|statistic|trigonometry/i',
        'science' => '/science|biology|chemistry|physics|earth/i',
        'english' => '/english|reading|literature|oral comm/i',
        'filipino' => '/filipino|pagbasa|komunikasyon/i',
        'araling' => '/araling|social studies|history|kasaysayan|\bap\b/i',
        'mapeh' => '/mapeh|music|arts?\b|physical education|\bpe\b|health/i',
        'technology' => '/tle|epp|technology|livelihood|ict|computer/i',
        'edukasyon' => '/esp|edukasyon sa pagpapakatao|values|gmrc/i',
    ];

    public static function list(): Collection
    {
        return Department::with('head:id,name,role')->withCount('subjects')->orderBy('sort_order')->orderBy('name')->get();
    }

    /** Teaching staff who can head a department. */
    public static function people(): Collection
    {
        return User::whereIn('role', [Role::TEACHER, Role::HEAD, Role::PRINCIPAL, Role::DEAN])->where('is_active', true)->orderBy('name')->get(['id', 'name', 'role']);
    }

    public static function add(string $name, string $kind): Department
    {
        self::assertUnique($name);

        return Department::create(['name' => $name, 'kind' => $kind, 'sort_order' => (int) Department::max('sort_order') + 1]);
    }

    public static function rename(Department $d, string $name): void
    {
        self::assertUnique($name, $d->id);
        $d->update(['name' => $name]);
    }

    /** @param  list<int>  $ids  department ids in the new order */
    public static function reorder(array $ids): void
    {
        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $i => $id) {
                Department::whereKey($id)->first()?->update(['sort_order' => $i + 1]);
            }
        });
    }

    public static function setHead(Department $d, ?int $userId): void
    {
        if ($userId !== null && ! self::people()->contains('id', $userId)) {
            throw ValidationException::withMessages(['head_id' => __('departments.err_head')]);
        }
        $d->update(['head_id' => $userId]);
    }

    /** Remove a department; its subjects move to another department or to "Needs a department". */
    public static function remove(Department $d, ?int $moveTo): int
    {
        if ($moveTo === $d->id) {
            throw ValidationException::withMessages(['move_to' => __('departments.err_move_self')]);
        }

        return DB::transaction(function () use ($d, $moveTo) {
            $n = 0;
            foreach ($d->subjects()->get() as $s) {
                $s->update(['department_id' => $moveTo]);
                $n++;
            }
            Department::where('parent_id', $d->id)->get()->each->update(['parent_id' => null]);
            $d->delete();

            return $n;
        });
    }

    /** Heads of more than one department: user id => list of department names. */
    public static function multiHeads(): array
    {
        return Department::whereNotNull('head_id')->get(['name', 'head_id'])->groupBy('head_id')
            ->filter(fn ($g) => $g->count() > 1)->map(fn ($g) => $g->pluck('name')->all())->all();
    }

    public static function needsDepartment(): Collection
    {
        return Subject::whereNull('department_id')->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']);
    }

    /** The department a subject most likely belongs to, by name. */
    public static function guess(Subject $s, Collection $departments): ?Department
    {
        $exact = $departments->first(fn ($d) => stripos($s->name, $d->name) !== false || stripos($d->name, $s->name) !== false);
        if ($exact) {
            return $exact;
        }
        foreach (self::KEYWORDS as $deptWord => $pattern) {
            if (preg_match($pattern, $s->name.' '.$s->code)) {
                $d = $departments->first(fn ($d) => stripos($d->name, $deptWord) !== false);
                if ($d) {
                    return $d;
                }
            }
        }

        return null;
    }

    /** Give every subject without a department its likely department. Returns [mapped, still unmapped]. */
    public static function autoMap(): array
    {
        $departments = Department::orderBy('sort_order')->get();
        $mapped = 0;
        $left = 0;
        DB::transaction(function () use ($departments, &$mapped, &$left) {
            foreach (Subject::whereNull('department_id')->get() as $s) {
                if ($d = self::guess($s, $departments)) {
                    $s->update(['department_id' => $d->id]);
                    $mapped++;
                } else {
                    $left++;
                }
            }
        });

        return [$mapped, $left];
    }

    private static function assertUnique(string $name, ?int $except = null): void
    {
        if (Department::where('name', $name)->when($except, fn ($q) => $q->whereKeyNot($except))->exists()) {
            throw ValidationException::withMessages(['name' => __('departments.err_taken')]);
        }
    }
}
