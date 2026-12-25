<?php

namespace App\Http\Controllers;

use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\GradeLevel;
use App\Models\SchoolYear;
use App\Models\Setting;
use App\Models\User;
use App\Services\Tuition;
use App\Support\Admission;
use App\Support\AuditPresenter;
use App\Support\BrandColor;
use App\Support\GradeComponents;
use App\Support\GradeScale;
use App\Support\IdPattern;
use App\Support\Nav;
use App\Support\PerRequest;
use App\Support\School;
use App\Support\SchoolMail;
use App\Support\Transmutation;
use App\Support\TwoStep;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AdminController extends Controller
{
    public const SETTINGS = [
        'School' => ['school_name' => 'School name', 'school_address' => 'Address', 'school_head' => 'Principal / school head (signs report cards)', 'school_email' => 'Email', 'school_phone' => 'Phone'],
        'Grading' => ['heads_approve_first' => 'Department heads approve grades before the principal', 'use_transmutation' => 'Curve grades with a transmutation table', 'passing_grade' => 'Passing grade', 'honors_with_highest' => 'With Highest Honors – minimum average', 'honors_with_high' => 'With High Honors – minimum average', 'honors_with' => 'With Honors – minimum average', 'honors_top_n' => 'Top achievers to list (e.g. 10, 15 or 20)'],
        'Attendance & notifications' => ['late_after' => 'Students are late after', 'attendance_grace_minutes' => 'Grace period for class attendance (minutes)', 'notify_absent' => 'Notify parents when a student is absent', 'notify_late' => 'Notify parents when a student is late'],
        'Numbers & money' => ['student_no_pattern' => 'Student number pattern ({YEAR}, {YY}, {LEVEL}, {SEQ:5})', 'student_no_reset' => 'Start numbering again (year / level / never)', 'currency_symbol' => 'Currency symbol', 'currency_code' => 'Currency code (e.g. PHP)'],
        'Library' => ['library_loan_days' => 'Loan period (days)', 'library_fine_per_day' => 'Fine per day late (₱)'],
    ];

    /** How each setting is edited: toggle switch, time picker or number. */
    public const TYPES = [
        'use_transmutation' => 'toggle', 'heads_approve_first' => 'toggle', 'notify_absent' => 'toggle', 'notify_late' => 'toggle',
        'late_after' => 'time', 'attendance_grace_minutes' => 'number', 'passing_grade' => 'number', 'honors_with_highest' => 'number', 'honors_with_high' => 'number',
        'honors_with' => 'number', 'honors_top_n' => 'number', 'library_loan_days' => 'number', 'library_fine_per_day' => 'number', 'school_email' => 'email',
    ];

    public function settings()
    {
        return view('admin.settings', [
            'groups' => self::SETTINGS,
            'levels' => GradeLevel::orderBy('sort_order')->pluck('name', 'id'),
            'tuition' => Tuition::current(),
            'year' => SchoolYear::current(),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $rules = ['school_name' => 'required|max:150', 'passing_grade' => 'required|numeric|between:50,100', 'late_after' => 'required|date_format:H:i', 'attendance_grace_minutes' => 'nullable|integer|min:0|max:60', 'use_transmutation' => 'boolean', 'heads_approve_first' => 'boolean', 'notify_absent' => 'boolean', 'notify_late' => 'boolean',
            'honors_with_highest' => 'required|numeric', 'honors_with_high' => 'required|numeric', 'honors_with' => 'required|numeric', 'honors_top_n' => 'nullable|integer|between:3,100', 'library_loan_days' => 'required|integer|min:1', 'library_fine_per_day' => 'required|numeric|min:0',
            'privacy_notice' => 'required|max:5000',
            'deployment_mode' => 'nullable|in:lan,lan_outbound,hosted', 'grading_periods' => 'nullable|in:2,3,4', 'honors_titles_when' => 'nullable|in:each_period,year_end', 'honors_titles_levels' => 'nullable|array', 'honors_titles_levels.*' => 'integer', 'school_type' => 'nullable|in:public,private,tertiary,both', 'tuition_mode' => 'required_if:school_type,private|in:same,per_level',
            'tuition_all' => 'nullable|required_if:tuition_mode,same|numeric|min:0|max:10000000', 'tuition' => 'array', 'tuition.*' => 'nullable|numeric|min:0|max:10000000'];
        $rules += Setting::logoRules();
        $rules['student_no_pattern'] = ['nullable', 'max:60', fn ($a, $v, $fail) => $v && ! IdPattern::valid($v) ? $fail('The pattern must include {SEQ} (for example {YEAR}-{SEQ:5}) and only use {YEAR}, {YY}, {LEVEL}, {CAMPUS} and {SEQ:n}.') : null];
        $rules['student_no_reset'] = 'nullable|in:year,level,never';
        $rules['currency_code'] = 'nullable|alpha|size:3';
        $rules['brand_color'] = ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'];
        $data = $request->validate($rules + Admission::rules() + collect(self::SETTINGS)->flatMap(fn ($g) => $g)->map(fn () => 'nullable|max:255')->except(array_keys($rules))->all(), Setting::logoMessages() + ['brand_color.regex' => __('settings.brand_invalid')]);
        foreach (collect(self::SETTINGS)->flatMap(fn ($g) => array_keys($g))->push('privacy_notice') as $k) {
            $v = (self::TYPES[$k] ?? '') === 'toggle' ? ($request->boolean($k) ? '1' : '0') : ($data[$k] ?? '');
            Setting::put($k, $v);
        }
        if ($request->boolean('locked_present')) {
            $locked = collect((array) $request->input('locked', []))->map(fn ($l) => array_values(array_filter((array) $l, 'is_string')))->all();
            foreach (['teacher', 'student', 'parent', 'registrar', 'cashier', 'guard', 'nurse', 'guidance', 'librarian', 'hr'] as $role) {
                $shown = collect(Nav::full(new User(['role' => $role])))->flatten(1)->pluck('label')->all();
                $locked[$role] = array_values(array_unique([...$locked[$role] ?? [], ...array_diff(Nav::locked($role), $shown, ['Home', 'How it works'])]));
            }
            Setting::put('locked_features', json_encode($locked));
        }
        GradeScale::saveFrom($request);
        Transmutation::saveFrom($request);
        if ($request->boolean('weights_apply')) {
            GradeComponents::saveFrom($request);
        }
        if ($request->has('honors_titles_when')) {
            Setting::put('honors_titles_when', $data['honors_titles_when'] ?? 'each_period');
            Setting::put('honors_titles_levels', implode(',', $data['honors_titles_levels'] ?? []));
        }
        if (isset($data['grading_periods']) && (int) $data['grading_periods'] !== School::periods()) {
            $n = (int) $data['grading_periods'];
            $used = Assessment::where('term', '>', $n)->exists();
            if ($used) {
                return back()->withInput()->with('error', 'Some classes already have scores in '.School::term($n + 1, School::periods()).' or later. Remove those first, or keep the current grading periods.');
            }
            GradeLevel::query()->update(['terms' => $n]);
            PerRequest::forget('school.periods'); // bulk update fires no model events
        }
        if (isset($data['deployment_mode']) && $data['deployment_mode'] !== School::mode()) {
            $switched = ' '.School::modeMessage(School::mode(), $data['deployment_mode']);
            Setting::put('deployment_mode', $data['deployment_mode']);
        }
        if (isset($data['school_type'])) {
            Tuition::save($data['school_type'], $data['tuition_mode'] ?? 'per_level', isset($data['tuition_all']) ? (float) $data['tuition_all'] : null, $data['tuition'] ?? []);
        }
        if ($request->boolean('mail_present')) {
            SchoolMail::save($data);
        }
        if (isset($data['two_step'])) {
            if ($data['two_step'] !== 'off' && ! TwoStep::available()) {
                return back()->withInput()->withErrors(['two_step' => 'Two-step sign-in needs Online mode and working email (SMTP). Set up email first and send a test.']);
            }
            Setting::put('two_step', $data['two_step']);
        }
        if ($request->has('docs') || $request->boolean('docs_present')) {
            Admission::save($request->input('docs', []));
        }
        if (! empty($data['brand_color'])) {
            Setting::put('brand_color', strtolower($data['brand_color']));
        }
        if ($request->hasFile('logo')) {
            Setting::storeLogo($request->file('logo'));
        }

        $darkened = ! empty($data['brand_color']) && BrandColor::base($data['brand_color'])[1] ? ' '.__('settings.brand_darkened', ['hex' => strtoupper(BrandColor::base($data['brand_color'])[0])]) : '';

        return back()->with('ok', 'Settings saved.'.$darkened.($switched ?? ''));
    }

    /** Sends a test email with the saved SMTP settings to the signed-in admin. */
    public function testEmail(Request $request)
    {
        if (! SchoolMail::configured()) {
            return back()->with('error', 'Save the email (SMTP) settings first.');
        }
        SchoolMail::apply();
        try {
            Mail::raw('This is a test from E-Skwela. Email is working.', fn ($m) => $m->to($request->user()->email)->subject('E-Skwela test email'));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'The test email could not be sent. Check the server, port, username and password. ('.Str::limit($e->getMessage(), 140).')');
        }

        return back()->with('ok', 'Test email sent to '.$request->user()->email.'. Check the inbox (and spam).');
    }

    /** The school logo (also the browser-tab icon). Versioned URLs (?v=) are cached for a year. */
    public function logo(Request $request)
    {
        $p = Setting::get('logo_path');
        abort_unless($p && Storage::disk('local')->exists($p), 404);

        $versioned = $request->query('v') === substr(md5($p), 0, 8);

        return response()->file(Storage::disk('local')->path($p), [
            'Cache-Control' => $versioned ? 'public, max-age=31536000, immutable' : 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function audit(Request $request)
    {
        $q = AuditLog::with('user')->latest('id');
        foreach (['action', 'auditable_type', 'user_id'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }
        if ($request->filled('id')) {
            $q->where('auditable_id', $request->query('id'));
        }

        if ($request->filled('from')) {
            $q->whereDate('created_at', '>=', $request->date('from'));
        }
        $logs = $q->paginate(40)->withQueryString();

        return view('admin.audit', [
            'logs' => $logs,
            'entries' => AuditPresenter::present($logs->getCollection()),
            'types' => AuditLog::distinct()->whereNotNull('auditable_type')->orderBy('auditable_type')->pluck('auditable_type'),
            'users' => User::whereIn('id', AuditLog::distinct()->select('user_id'))->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function backups()
    {
        return view('admin.backups', ['backups' => Backup::with('starter')->latest('id')->paginate(30), 'keep' => (int) (Setting::get('backup_keep_days') ?: 365)]);
    }

    public function runBackup()
    {
        $code = Artisan::call('eschool:backup');

        return back()->with($code === 0 ? 'ok' : 'error', trim(Artisan::output()));
    }

    public function downloadBackup(Backup $backup)
    {
        abort_unless($backup->status === 'ok' && Storage::disk('local')->exists($backup->path()), 404);
        AuditLog::record('download', $backup, [], ['file' => $backup->file], 'Backup downloaded');
        Log::warning('backup.download', ['backup_id' => $backup->id, 'user_id' => auth()->id()]);

        return Storage::disk('local')->download($backup->path());
    }

    public function deleteBackup(Backup $backup)
    {
        if ($backup->file) {
            Storage::disk('local')->delete($backup->path());
        }
        $backup->delete();

        return back()->with('ok', 'Backup deleted.');
    }
}
