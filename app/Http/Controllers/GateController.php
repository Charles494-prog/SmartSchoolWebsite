<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\VisitorPass;
use App\Services\VisitorPasses;
use App\Support\Qr;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Gate visitor passes and the visitor logbook (guard and admin). */
class GateController extends Controller
{
    private const SESSION_KEY = 'visitor_pass_codes';

    public function index(Request $request)
    {
        $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => ['nullable', Rule::in(array_keys(VisitorPass::STATUSES))],
            'day' => ['nullable', Rule::in(['today', 'yesterday', 'week', 'month'])],
        ]);
        $q = trim((string) $request->query('q'));
        $passes = VisitorPass::with('issuer')->withCount(['scans as entries_count' => fn ($s) => $s->where('direction', 'in')])
            ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('visitor_name', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('purpose', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('visiting', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->when($request->filled('status'), fn ($w) => $w->status($request->query('status')))
            ->when($request->filled('day'), fn ($w) => $w->where('created_at', '>=', match ($request->query('day')) {
                'today' => today(), 'yesterday' => today()->subDay(), 'week' => today()->subDays(6), default => today()->subDays(29),
            })->when($request->query('day') === 'yesterday', fn ($y) => $y->where('created_at', '<', today())))
            ->latest('id')->paginate(25)->withQueryString();

        return view('gate.visitors', [
            'passes' => $passes,
            'inside' => VisitorPass::status('inside')->count(),
            'todayCount' => VisitorPass::where('created_at', '>=', today())->count(),
            'hours' => min((int) Setting::get('visitor_pass_hours', 8), VisitorPasses::maxHours()),
            'maxHours' => VisitorPasses::maxHours(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'visitor_name' => 'required|string|max:120',
            'purpose' => 'required|string|max:160',
            'visiting' => 'nullable|string|max:120',
            'id_presented' => 'nullable|string|max:60',
            'mode' => ['nullable', Rule::in(array_keys(VisitorPass::MODES))],
            'hours' => 'required|integer|min:1|max:'.VisitorPasses::maxHours(),
        ]);
        [$pass, $code] = VisitorPasses::issue($data, $request->user());
        $this->remember($pass, $code);

        return redirect()->route('gate.passes.print', $pass)->with('ok', 'Pass ready. Print it or show the QR to the visitor.');
    }

    public function print(VisitorPass $pass)
    {
        $code = session(self::SESSION_KEY.'.'.$pass->id);

        return view('gate.pass', [
            'pass' => $pass->load(['issuer', 'scans.guardUser']),
            'qr' => $code && $pass->state() === 'expected' ? Qr::svg($code, 220) : null,
        ]);
    }

    public function reissue(Request $request, VisitorPass $pass)
    {
        abort_unless($pass->state() === 'expected', 422, 'Only passes not yet used can get a new QR.');
        $this->remember($pass, VisitorPasses::reissue($pass));

        return redirect()->route('gate.passes.print', $pass)->with('ok', 'New QR made. The old one no longer works.');
    }

    public function scan(Request $request)
    {
        $request->validate(['code' => 'required|string|max:100']);
        $r = VisitorPasses::scan($request->input('code'), $request->user());

        return response()->json([
            'ok' => $r['ok'],
            'status' => $r['status'],
            'message' => $r['message'],
            'name' => $r['pass']?->visitor_name,
            'section' => $r['pass'] ? 'Visitor · '.$r['pass']->purpose : null,
        ]);
    }

    public function checkOut(Request $request, VisitorPass $pass)
    {
        return back()->with(...(VisitorPasses::checkOut($pass, $request->user())
            ? ['ok', $pass->visitor_name.' marked as left.']
            : ['error', 'Only visitors who are inside can be marked as left.']));
    }

    public function revoke(VisitorPass $pass)
    {
        if ($pass->state() !== 'expected') {
            return back()->with('error', 'Only passes not yet used can be cancelled.');
        }
        $pass->update(['revoked_at' => now()]);
        session()->forget(self::SESSION_KEY.'.'.$pass->id);

        return back()->with('ok', 'Pass cancelled. Its QR will be refused at the gate.');
    }

    /** Gate settings (admin only): default and longest pass validity. */
    public function settings(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'visitor_pass_max_hours' => 'required|integer|min:1|max:72',
            'visitor_pass_hours' => 'required|integer|min:1|lte:visitor_pass_max_hours',
        ]);
        foreach ($data as $k => $v) {
            Setting::put($k, (string) $v);
        }

        return back()->with('ok', 'Gate settings saved.');
    }

    private function remember(VisitorPass $pass, string $code): void
    {
        // Kept only in this person's session so the pass can be reprinted; never stored in the database.
        session()->put(self::SESSION_KEY.'.'.$pass->id, $code);
    }

    /** Used by the view to show times consistently. */
    public static function when(?Carbon $t): string
    {
        return $t ? $t->format('M j, Y').' '.ampm($t->format('H:i')) : '—';
    }
}
