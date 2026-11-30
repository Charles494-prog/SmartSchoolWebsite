<?php

namespace App\Services;

use App\Models\Department;
use App\Models\GradeSubmission;
use App\Models\Setting;
use App\Models\User;
use App\Support\Role;
use Illuminate\Database\Eloquent\Builder;

/**
 * The grade approval chain: teacher submits → department head approves → principal/dean (or registrar) gives final approval.
 * With "heads approve first" off in Settings, or when a subject has no head, it goes straight to the final step.
 */
class Approvals
{
    public const FINAL_ROLES = [Role::ADMIN, Role::REGISTRAR, Role::PRINCIPAL, Role::DEAN];

    public static function headsFirst(): bool
    {
        return Setting::get('heads_approve_first', '1') === '1';
    }

    public static function headFor(GradeSubmission $s): ?User
    {
        $dept = $s->classSubject?->subject?->department_id ? Department::find($s->classSubject->subject->department_id) : null;

        return $dept?->head_id ? User::where('id', $dept->head_id)->where('is_active', true)->first() : null;
    }

    /** Which step a new submission starts at. */
    public static function firstStage(GradeSubmission $s): string
    {
        return self::headsFirst() && self::headFor($s) ? 'head' : 'final';
    }

    public static function canReview(User $u, GradeSubmission $s): bool
    {
        if ($s->status !== 'submitted') {
            return false;
        }
        if ($s->stage === 'head') {
            return $u->id === self::headFor($s)?->id || $u->isAdmin();
        }

        return $u->hasRole(...self::FINAL_ROLES);
    }

    /** Submissions this person can act on now. */
    public static function pendingFor(User $u): Builder
    {
        $q = GradeSubmission::query()->where('status', 'submitted');
        if ($u->isAdmin()) {
            return $q;
        }
        $headed = Department::where('head_id', $u->id)->pluck('id');
        $final = $u->hasRole(...self::FINAL_ROLES);

        return $q->where(function ($w) use ($headed, $final) {
            $w->where(fn ($h) => $h->where('stage', 'head')->whereHas('classSubject.subject', fn ($s) => $s->whereIn('department_id', $headed)));
            if ($final) {
                $w->orWhere('stage', 'final');
            }
        });
    }

    /** Who to tell when a submission reaches its next step. */
    public static function reviewersFor(GradeSubmission $s)
    {
        return $s->stage === 'head' && ($h = self::headFor($s))
            ? collect([$h])
            : User::whereIn('role', self::FINAL_ROLES)->where('is_active', true)->get();
    }
}
