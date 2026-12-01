<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\MobileDevice;
use App\Models\MobileLinkCode;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Services\MobileConnect;
use App\Services\MobileHealth;
use App\Support\Qr;
use App\Support\Role;
use App\Support\School;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/** Admin: mobile app invites (QR handouts), revocation, connected phones, settings and the health check. */
class MobileInviteController extends Controller
{
    public function index()
    {
        $year = SchoolYear::current();

        return view('admin.mobile-invites', [
            'codes' => MobileLinkCode::with('user')->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now())->latest()->paginate(School::perPage(), ['*'], 'codes'),
            'devices' => MobileDevice::with('user')->whereNull('revoked_at')->latest('last_seen_at')->paginate(School::perPage(), ['*'], 'devices'),
            'sections' => $year ? Section::where('school_year_id', $year->id)->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }

    /** Creates one code per chosen account and returns the printable handout. Plain codes exist only in this PDF. */
    public function store(Request $request)
    {
        $d = $request->validate([
            'user_ids' => 'required_without:section_id|array|max:200',
            'user_ids.*' => 'integer|exists:users,id',
            'section_id' => 'nullable|integer|exists:sections,id',
            'audience' => 'nullable|in:student,parent',
        ]);
        $users = isset($d['section_id'])
            ? $this->sectionUsers((int) $d['section_id'], $d['audience'] ?? 'parent')
            : User::whereIn('id', $d['user_ids'])->get();
        $users = $users->filter(fn ($u) => in_array($u->role, [Role::STUDENT, Role::PARENT], true) && $u->is_active)->values();
        if ($users->isEmpty()) {
            return back()->with('error', 'No parent or student accounts to invite.');
        }
        $slips = $users->map(function ($u) use ($request) {
            [, $plain] = MobileConnect::createLinkCode($u, $request->user());
            $url = MobileConnect::linkUrl($plain);

            return ['name' => $u->name, 'code' => $plain, 'qr' => Qr::dataUri($url, 160)];
        });
        AuditLog::record('created', $request->user(), [], ['invites' => $users->count()], 'Printed mobile app invites');

        return Pdf::loadView('pdf.mobile-invites', ['slips' => $slips, 'school' => School::name(), 'server' => School::publicUrl(), 'days' => MobileConnect::LINK_DAYS])
            ->download('mobile-app-invites.pdf');
    }

    private function sectionUsers(int $sectionId, string $audience)
    {
        $year = SchoolYear::current();
        $studentUserIds = Enrollment::where('section_id', $sectionId)->when($year, fn ($q) => $q->where('school_year_id', $year->id))
            ->join('students', 'students.id', '=', 'enrollments.student_id');
        if ($audience === 'student') {
            return User::whereIn('id', $studentUserIds->whereNotNull('students.user_id')->pluck('students.user_id'))->get();
        }
        $studentIds = $studentUserIds->pluck('students.id');

        return User::whereIn('id', Guardian::whereNotNull('user_id')->whereHas('students', fn ($q) => $q->whereIn('students.id', $studentIds))->pluck('user_id'))->get();
    }

    public function revoke(MobileLinkCode $code)
    {
        $code->update(['revoked_at' => now()]);

        return back()->with('ok', 'Invite cancelled. That QR code no longer works.');
    }

    public function revokeDevice(MobileDevice $device)
    {
        MobileConnect::revoke($device, 'admin');

        return back()->with('ok', 'Phone disconnected. It must be connected again to use the app.');
    }

    /** Settings shown in the Mobile apps setup part. The relay key is stored encrypted and never shown again. */
    public function settings(Request $request)
    {
        $d = $request->validate([
            'public_url' => 'nullable|url:http,https|max:255',
            'push_provider' => 'required|in:disabled,relay',
            'push_relay_url' => 'nullable|required_if:push_provider,relay|url:https|max:255',
            'push_relay_key' => 'nullable|string|max:255',
        ]);
        Setting::put('public_url', isset($d['public_url']) ? rtrim($d['public_url'], '/') : '');
        Setting::put('push_provider', $d['push_provider']);
        Setting::put('push_relay_url', $d['push_relay_url'] ?? '');
        if (! empty($d['push_relay_key'])) {
            Setting::put('push_relay_key', Crypt::encryptString($d['push_relay_key']));
        }
        if ($d['push_provider'] === 'relay' && ! Setting::get('push_relay_key')) {
            return back()->withErrors(['push_relay_key' => 'Enter the relay key.'])->withInput();
        }

        return back()->with('wizard_ok', 'Mobile app settings saved.');
    }

    public function check()
    {
        return back()->with('mobile_health', MobileHealth::run());
    }

    /** Opened from the QR when the app is not installed. Signed, so codes cannot be guessed through it. */
    public function link(Request $request)
    {
        abort_unless($request->hasValidSignature(false), 403);
        $code = (string) $request->query('code');
        abort_unless(preg_match('/^\d+-[A-Z0-9]{5}-[A-Z0-9]{5}$/', $code), 404);

        return view('public.mobile-link', ['code' => $code, 'server' => School::publicUrl(), 'school' => School::name()]);
    }
}
