<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AnnouncementResource;
use App\Http\Resources\AttendanceResource;
use App\Http\Resources\ScheduleSlotResource;
use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\ScheduleSlot;
use App\Models\Setting;
use App\Models\Student;
use App\Services\Grading;
use App\Support\ParentAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Read-only student data for the mobile app. Same rules as the portal: canViewStudent + parent permissions. */
class StudentController extends Controller
{
    private function authorizeStudent(Request $request, Student $student, string $need): void
    {
        $u = $request->user();
        abort_unless($u->canViewStudent($student), 403, 'You cannot view this student.');
        if ($u->role === 'parent') {
            abort_unless(in_array($need, ParentAccess::for($u, $student), true), 403, 'The student has not shared this with you.');
        }
        Log::info('api.student_access', ['user_id' => $u->id, 'student_id' => $student->id, 'what' => $need]);
    }

    public function schedule(Request $request, Student $student)
    {
        $this->authorizeStudent($request, $student, 'schedule');
        $e = $student->currentEnrollment();
        $slots = $e?->section_id
            ? ScheduleSlot::with('classSubject.subject', 'classSubject.teacher')->whereHas('classSubject', fn ($q) => $q->where('section_id', $e->section_id))->orderBy('day_of_week')->orderBy('starts_at')->get()
            : collect();

        return ScheduleSlotResource::collection($slots);
    }

    public function grades(Request $request, Student $student)
    {
        $this->authorizeStudent($request, $student, 'grades');
        $e = $student->currentEnrollment();

        return response()->json(['data' => $e ? Grading::reportCard($e) : ['subjects' => [], 'general_average' => null, 'honor' => null, 'general_average_shown' => '', 'general_average_desc' => '']]);
    }

    public function attendance(Request $request, Student $student)
    {
        $this->authorizeStudent($request, $student, 'attendance');

        return AttendanceResource::collection(
            AttendanceRecord::where('student_id', $student->id)->whereNull('class_subject_id')->latest('date')->paginate(60)
        );
    }

    public function balance(Request $request, Student $student)
    {
        $this->authorizeStudent($request, $student, 'pay');
        $a = $student->currentEnrollment()?->account;

        return response()->json(['data' => ['balance' => $a ? round($a->balance(), 2) : 0.0, 'currency' => Setting::get('currency_code') ?: 'PHP']]);
    }

    public function announcements(Request $request)
    {
        return AnnouncementResource::collection(
            Announcement::visibleTo($request->user())->orderByDesc('is_pinned')->latest('published_at')->paginate(20)
        );
    }
}
