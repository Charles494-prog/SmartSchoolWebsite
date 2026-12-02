<?php

namespace App\Support;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** What a parent may do for one child. The student chooses this (Personal setup → Parents). */
class ParentAccess
{
    public const LABELS = [
        'grades' => 'See grades', 'attendance' => 'See attendance', 'schedule' => 'See class schedule',
        'classes' => 'See my classes (read only)', 'pay' => 'Pay school fees', 'contact' => 'Teachers can message them',
    ];

    /** @return string[] */
    public static function for(User $parent, Student $student): array
    {
        $rows = DB::table('guardian_student')->join('guardians', 'guardians.id', '=', 'guardian_student.guardian_id')
            ->where('guardians.user_id', $parent->id)->where('guardian_student.student_id', $student->id)->pluck('guardian_student.access');
        if ($rows->isEmpty()) {
            return [];
        }

        return collect($rows)->flatMap(fn ($a) => $a === null ? array_keys(self::LABELS) : (array) json_decode($a, true))->unique()->values()->all();
    }

    public static function allows(User $parent, Student $student, string $what): bool
    {
        return in_array($what, self::for($parent, $student), true);
    }

    /** Does this parent have $what for at least one linked child? (Used to hide sidebar links.) */
    public static function anyChild(User $parent, string $what): bool
    {
        return $parent->children()->get()->contains(fn ($c) => self::allows($parent, $c, $what));
    }

    /** Show the "who pays" choice? Only when fees are collected here and a parent is linked. */
    public static function payerChoice(Student $student): bool
    {
        return School::module('finance') && Setting::get('school_type') !== 'public' && $student->guardians()->exists();
    }

    /** Who pays fees for this student: parent, student or both. */
    public static function payer(Student $student): string
    {
        $parentPays = $student->guardians()->withPivot('access')->get()
            ->contains(fn ($g) => $g->pivot->access === null || in_array('pay', (array) json_decode($g->pivot->access, true), true));
        if (! self::studentMayPay($student)) {
            return 'parent';
        }

        return $parentPays ? 'both' : 'student';
    }

    /** May the student's own account pay fees? */
    public static function studentMayPay(Student $student): bool
    {
        return (bool) ($student->student_can_pay ?? true);
    }

    /**
     * Save what each linked parent may do and who pays. Changes are written to the audit log.
     *
     * @param  array<int|string, mixed>  $access  guardian id => list of LABELS keys (missing ids keep their current list)
     */
    public static function apply(Student $student, array $access, ?string $payer): void
    {
        $keys = array_keys(self::LABELS);
        $links = $student->guardians()->withPivot('access')->get();
        if ($links->isEmpty() && $payer !== null) {
            $payer = 'student'; // nobody else could pay
        }
        $old = $new = [];
        foreach ($links as $g) {
            $old[$g->id] = $g->pivot->access === null ? $keys : array_values((array) json_decode($g->pivot->access, true));
            $new[$g->id] = array_key_exists($g->id, $access) ? array_values(array_intersect((array) $access[$g->id], $keys)) : $old[$g->id];
        }
        if ($payer === 'student') {
            $new = array_map(fn ($l) => array_values(array_diff($l, ['pay'])), $new);
        } elseif (in_array($payer, ['parent', 'both'], true) && $new !== [] && ! collect($new)->contains(fn ($l) => in_array('pay', $l, true))) {
            $new = array_map(fn ($l) => array_values(array_unique([...$l, 'pay'])), $new);
        }
        foreach ($new as $gid => $list) {
            if ($list !== $old[$gid]) {
                $student->guardians()->updateExistingPivot($gid, ['access' => json_encode($list)]);
            }
        }
        if ($new !== $old) {
            AuditLog::record('updated', $student, ['parent_access' => $old], ['parent_access' => $new], 'Parent access changed');
        }
        if ($payer !== null) {
            $student->update(['student_can_pay' => $payer !== 'parent']);
        }
    }
}
