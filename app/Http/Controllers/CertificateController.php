<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Certificate;
use App\Models\ClassSubject;
use App\Models\Student;
use App\Services\ClassCards;
use App\Support\Qr;
use App\Support\School;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/** Completion certificates: students (and their parents) download them; anyone can check a serial. */
class CertificateController extends Controller
{
    /** The student or a linked parent, for a class the student is in. */
    private function holder(Request $request, ClassSubject $class): Student
    {
        abort_unless(School::allows('classwork'), 404);
        $u = $request->user();
        $kids = $u->role === 'student' ? Student::where('user_id', $u->id)->get() : $u->children()->get();
        $s = $kids->firstWhere('id', (int) $request->session()->get('child_id')) ?? $kids->first();
        abort_unless($s && $s->currentEnrollment()?->section_id === $class->section_id, 403);

        return $s;
    }

    public function download(Request $request, ClassSubject $class)
    {
        $s = $this->holder($request, $class);
        $cert = ClassCards::issue($class, $s);
        if (! $cert) {
            return redirect()->route('portal.class', $class)->with('error', 'Not yet – finish every graded post'.($class->certificate_min_percent ? ' with at least '.$class->certificate_min_percent.'% overall' : '').' first.');
        }
        $class->load('subject', 'teacher', 'section');
        $url = route('certificates.verify', ['serial' => $cert->serial]);

        return Pdf::loadView('pdf.certificate', ['cert' => $cert, 'class' => $class, 'student' => $s, 'qr' => Qr::dataUri($url, 160), 'url' => $url])
            ->setPaper('a4', 'landscape')->stream('certificate-'.$cert->serial.'.pdf');
    }

    /** Public: is this serial real and still valid? Shows only first name + last initial. */
    public function verify(Request $request)
    {
        $serial = strtoupper(trim((string) $request->query('serial', '')));
        $cert = preg_match('/^EC-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $serial) ? Certificate::with('classSubject.subject', 'student')->where('serial', $serial)->first() : null;

        return view('class-cards.verify', ['serial' => $serial, 'cert' => $cert]);
    }

    /** Unlock a post that needs an access code (student only). */
    public function unlock(Request $request, Assignment $assignment)
    {
        abort_unless(School::allows('classwork'), 404);
        $u = $request->user();
        abort_unless($u->role === 'student', 403);
        $s = Student::where('user_id', $u->id)->firstOrFail();
        abort_unless($s->currentEnrollment()?->section_id === $assignment->classSubject->section_id, 403);
        ClassCards::ensureVisibleTo($assignment, $s);
        $code = (string) $request->validate(['code' => 'required|string|max:40'])['code'];
        if (! ClassCards::checkCode($assignment, $code)) {
            return back()->withErrors(['code' => 'That code is not right. Ask your teacher.'])->withInput();
        }

        return back()->with('ok', 'Unlocked.');
    }
}
