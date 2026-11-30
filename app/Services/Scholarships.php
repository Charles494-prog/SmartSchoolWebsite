<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Scholarship;
use App\Models\ScholarshipApplication;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Notifications\GeneralNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Scholarship rules: one application per scholarship, student and school year; only while the window is open;
 * approvals never go over the program's slots. Finance applies the linked discount (kept out of here on purpose).
 */
class Scholarships
{
    public static function apply(Scholarship $s, Student $student, User $by, string $reason): ScholarshipApplication
    {
        if (! $s->isOpen()) {
            throw ValidationException::withMessages(['scholarship_id' => 'Applications for this scholarship are closed.']);
        }
        $yearId = SchoolYear::current()?->id;

        return DB::transaction(function () use ($s, $student, $by, $reason, $yearId) {
            $existing = ScholarshipApplication::where(['scholarship_id' => $s->id, 'student_id' => $student->id, 'school_year_id' => $yearId])->lockForUpdate()->first();
            if ($existing && $existing->status !== 'withdrawn') {
                throw ValidationException::withMessages(['scholarship_id' => 'There is already an application for this scholarship this school year.']);
            }
            $data = ['applied_by' => $by->id, 'reason' => $reason, 'status' => 'pending', 'decided_by' => null, 'decided_at' => null, 'decision_note' => null];
            if ($existing) {
                $existing->update($data);

                return $existing;
            }

            return ScholarshipApplication::create($data + ['scholarship_id' => $s->id, 'student_id' => $student->id, 'school_year_id' => $yearId]);
        });
    }

    public static function decide(ScholarshipApplication $app, string $status, ?string $note, User $by): void
    {
        if (! in_array($status, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => 'Choose approve or not approve.']);
        }
        DB::transaction(function () use ($app, $status, $note, $by) {
            $app = ScholarshipApplication::whereKey($app->id)->lockForUpdate()->firstOrFail();
            if ($app->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'This application was already decided.']);
            }
            $s = Scholarship::whereKey($app->scholarship_id)->lockForUpdate()->firstOrFail();
            if ($status === 'approved' && $s->slots !== null) {
                $taken = ScholarshipApplication::where('scholarship_id', $s->id)->where('school_year_id', $app->school_year_id)->where('status', 'approved')->count();
                if ($taken >= $s->slots) {
                    throw ValidationException::withMessages(['status' => 'All '.$s->slots.' slots of this scholarship are already filled.']);
                }
            }
            $app->update(['status' => $status, 'decision_note' => $note, 'decided_by' => $by->id, 'decided_at' => now()]);
        });
        $app->refresh()->load('scholarship', 'student');
        AuditLog::record('scholarship_'.$status, $app, [], ['note' => $note], $app->scholarship->name.' – '.$status);

        $notify = User::whereIn('id', array_filter([$app->applied_by, $app->student->user_id]))->get();
        Notification::send($notify, new GeneralNotice(
            $status === 'approved' ? 'Scholarship approved' : 'Scholarship not approved',
            $app->scholarship->name.': '.($status === 'approved' ? 'approved.' : 'not approved this time.').($note ? ' Note: '.$note : ''),
            route('portal.scholarships', [], false),
        ));
    }

    /** Approved applications per scholarship for a school year: scholarship_id => count (one query). */
    public static function taken(?int $yearId): array
    {
        return ScholarshipApplication::where('school_year_id', $yearId)->where('status', 'approved')
            ->selectRaw('scholarship_id, count(*) n')->groupBy('scholarship_id')->pluck('n', 'scholarship_id')->map(fn ($n) => (int) $n)->all();
    }
}
