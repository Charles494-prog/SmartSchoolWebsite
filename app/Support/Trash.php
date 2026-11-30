<?php

namespace App\Support;

use App\Models;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Trash: which records can be restored, who may see them, and the move/restore/purge rules.
 * A record is only moved to the Trash when a real delete would be allowed (nothing still points at it).
 */
class Trash
{
    /** type => [model, label, roles that see it in the Trash, module or null] */
    public const TYPES = [
        'sections' => [Models\Section::class, 'Section', [Role::ADMIN, Role::REGISTRAR], null],
        'subjects' => [Models\Subject::class, 'Subject', [Role::ADMIN, Role::REGISTRAR], null],
        'assignments' => [Models\Assignment::class, 'Class post', [Role::ADMIN, Role::REGISTRAR], null],
        'fee-items' => [Models\FeeItem::class, 'Fee', [Role::ADMIN], 'finance'],
        'events' => [Models\Event::class, 'Calendar event', [Role::ADMIN, Role::REGISTRAR], null],
        'school-assets' => [Models\SchoolAsset::class, 'School property', [Role::ADMIN], 'assets'],
        'alumni' => [Models\Alumnus::class, 'Alumnus', [Role::ADMIN, Role::REGISTRAR], 'alumni'],
    ];

    public static function typeFor(Model|string $model): ?string
    {
        $class = is_string($model) ? $model : $model::class;
        foreach (self::TYPES as $type => [$c]) {
            if ($c === $class) {
                return $type;
            }
        }

        return null;
    }

    /** Types this user may open in the Trash. */
    public static function typesFor(User $user): array
    {
        return array_keys(array_filter(self::TYPES, fn ($t) => $user->hasRole(...$t[2]) && ($t[3] === null || School::module($t[3]))));
    }

    public static function retentionDays(): int
    {
        return max(1, (int) Setting::get('trash_retention_days'));
    }

    public static function label(Model $m): string
    {
        return match (true) {
            $m instanceof Models\Section => trim(($m->gradeLevel?->name ? $m->gradeLevel->name.' – ' : '').$m->name),
            $m instanceof Models\Subject => trim($m->code.' '.$m->name),
            $m instanceof Models\Alumnus => trim($m->first_name.' '.$m->last_name),
            default => (string) ($m->name ?? $m->title ?? ('#'.$m->getKey())),
        };
    }

    /**
     * True when other records still depend on this one (a real delete would fail or would cascade into them).
     * Uses a rolled-back trial delete so database foreign keys decide, plus explicit checks for cascading links.
     */
    public static function inUse(Model $m): bool
    {
        if ($m instanceof Models\Section && $m->classSubjects()->exists()) {
            return true;
        }
        if ($m instanceof Models\Subject && Models\ClassSubject::where('subject_id', $m->id)->exists()) {
            return true;
        }
        try {
            DB::transaction(function () use ($m) {
                DB::table($m->getTable())->where('id', $m->getKey())->delete();
                throw new RuntimeException('trial');
            });
        } catch (QueryException) {
            return true;
        } catch (RuntimeException) {
        }

        return false;
    }

    /** Soft-delete one record (and what belongs to it). */
    public static function moveToTrash(Model $m, ?int $userId): void
    {
        DB::transaction(function () use ($m, $userId) {
            $m->forceFill(['deleted_by' => $userId])->saveQuietly();
            if ($m instanceof Models\Assignment && $m->assessment_id) {
                Models\Assessment::whereKey($m->assessment_id)->update(['deleted_by' => $userId]);
                Models\Assessment::whereKey($m->assessment_id)->delete();
            }
            $m->delete();
        });
    }

    public static function restore(Model $m): void
    {
        DB::transaction(function () use ($m) {
            $m->restore();
            if ($m instanceof Models\Assignment && $m->assessment_id) {
                Models\Assessment::withTrashed()->whereKey($m->assessment_id)->restore();
            }
            $m->forceFill(['deleted_by' => null])->saveQuietly();
        });
    }

    /** Delete for good. Returns false when other records still need it. */
    public static function forceDelete(Model $m): bool
    {
        try {
            DB::transaction(function () use ($m) {
                if ($m instanceof Models\Assignment && $m->assessment_id) {
                    Models\Assessment::withTrashed()->whereKey($m->assessment_id)->forceDelete();
                }
                $m->forceDelete();
            });

            return true;
        } catch (QueryException $e) {
            Log::warning('trash.force_delete_failed', ['type' => self::typeFor($m), 'id' => $m->getKey(), 'error' => $e->getMessage()]);

            return false;
        }
    }

    /** Delete for good everything in the Trash older than the retention period. Returns [deleted, skipped]. */
    public static function purge(): array
    {
        $cutoff = now()->subDays(self::retentionDays());
        $done = $skipped = 0;
        foreach (self::TYPES as [$class]) {
            $class::onlyTrashed()->where('deleted_at', '<', $cutoff)->orderBy('id')->chunkById(200, function ($rows) use (&$done, &$skipped) {
                foreach ($rows as $m) {
                    self::forceDelete($m) ? $done++ : $skipped++;
                }
            });
        }

        return [$done, $skipped];
    }
}
