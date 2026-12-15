<?php

namespace App\Http\Middleware;

use App\Models\QuizAttempt;
use App\Models\Student;
use App\Services\Quiz;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class QuizLockIn
{
    private const ALLOWED = ['logout', 'quiz.take', 'quiz.submit', 'quiz.away', 'quiz.start', 'school.logo', 'locale.update', 'profile.photo'];

    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        if (! $u || $u->role !== 'student') {
            return $next($request);
        }
        $name = $request->route()?->getName();
        if ($name && in_array($name, self::ALLOWED, true) && $name !== 'quiz.take') {
            return $next($request);
        }
        $open = self::openAttempt($u->id);
        if (! $open) {
            return $next($request);
        }
        $target = $request->route('assignment');
        if ($name === 'quiz.take' && (int) (is_object($target) ? $target->getKey() : $target) === (int) $open->assignment_id) {
            return $next($request);
        }
        $message = __('quizlock.redirected');
        if ($request->expectsJson() || ! $request->isMethod('GET')) {
            return response()->json(['message' => $message, 'redirect' => route('quiz.take', $open->assignment_id)], 409);
        }

        return redirect()->route('quiz.take', $open->assignment_id)->with('quiz_lock', $message);
    }

    public static function openAttempt(int $userId): ?QuizAttempt
    {
        $sid = Student::where('user_id', $userId)->value('id');
        if (! $sid) {
            return null;
        }
        $open = QuizAttempt::where('student_id', $sid)->whereNull('finished_at')->whereHas('assignment')->latest('id')->first();
        if ($open && ($d = $open->deadline()) && $d->isPast()) {
            Quiz::finish($open);

            return null;
        }

        return $open;
    }
}
