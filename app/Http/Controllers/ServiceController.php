<?php

namespace App\Http\Controllers;

use App\Models\AccountCharge;
use App\Models\SchoolService;
use App\Models\ServiceRequest;
use App\Models\Student;
use App\Models\StudentAccount;
use App\Models\User;
use App\Notifications\GeneralNotice;
use App\Services\Billing;
use App\Services\DocumentRequests;
use App\Support\ParentAccess;
use App\Support\Role;
use App\Support\RowLock;
use App\Support\School;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Requests for documents/services (TOR, good moral, certificates…). The registrar sets them up with a fee;
 * a request with a fee goes on the student's balance; the registrar releases it once it's paid.
 */
class ServiceController extends Controller
{
    // ------------------------------------------------------------ registrar

    public function manage(Request $request)
    {
        $status = in_array($request->query('status'), array_keys(ServiceRequest::STATUSES), true) ? $request->query('status') : 'paid';
        $q = trim((string) $request->query('q'));

        return view('services.manage', [
            'services' => SchoolService::withCount('requests')->orderBy('name')->get(),
            'requests' => ServiceRequest::with('service', 'charge', 'student')->where('status', $status)
                ->when($q !== '', fn ($w) => $w->whereHas('student', fn ($s) => $s->where('last_name', 'like', "%{$q}%")->orWhere('first_name', 'like', "%{$q}%")->orWhere('student_no', 'like', "%{$q}%")))
                ->latest()->paginate(25)->withQueryString(),
            'q' => $q,
            'status' => $status,
            'counts' => ServiceRequest::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function save(Request $request, ?SchoolService $service = null)
    {
        $d = $request->validate(['name' => 'required|max:120', 'description' => 'nullable|max:255', 'fee' => 'required|numeric|min:0|max:100000', 'days' => 'required|integer|min:0|max:120', 'is_active' => 'boolean']);
        $d['is_active'] = $request->boolean('is_active', true);
        $service ? $service->update($d) : SchoolService::create($d);

        return back()->with('ok', 'Saved.');
    }

    /** Registrar steps: start, ready, complete, send back, decline. Order and role are enforced in DocumentRequests. */
    public function update(Request $request, ServiceRequest $req)
    {
        $d = $request->validate(['action' => 'required|in:start,ready,complete,send_back,decline', 'note' => 'nullable|required_if:action,send_back,decline|max:255'],
            ['note.required_if' => __('requests.err.reason')]);

        return $this->step($request, $req, $d);
    }

    private function step(Request $request, ServiceRequest $req, array $d)
    {
        try {
            return back()->with('ok', DocumentRequests::apply($req, $request->user(), $d['action'], $d['note'] ?? null));
        } catch (HttpException $e) {
            throw_if($e->getStatusCode() !== 422 || $request->expectsJson(), $e);

            return back()->with('error', $e->getMessage());
        }
    }

    // ------------------------------------------------------------ finance

    /** Requests waiting at the payment step: paid ones first so finance can confirm them. */
    public function finance(Request $request)
    {
        $reqs = ServiceRequest::with('service', 'student', 'charge')->where('status', 'requested')->whereNotNull('account_charge_id')->oldest()->paginate(25);

        $enrollments = StudentAccount::whereIn('id', $reqs->pluck('charge.student_account_id')->filter())->pluck('enrollment_id', 'id');

        return view('services.finance', ['requests' => $reqs, 'enrollments' => $enrollments]);
    }

    public function financeAct(Request $request, ServiceRequest $req)
    {
        $d = $request->validate(['action' => 'required|in:confirm_payment,decline', 'note' => 'nullable|required_if:action,decline|max:255'],
            ['note.required_if' => __('requests.err.reason')]);

        return $this->step($request, $req, $d);
    }

    /** Tell the student and their parents where the request is: being prepared, or ready (and whether it still needs paying). */
    public function notify(ServiceRequest $req)
    {
        abort_unless(in_array($req->status, ['ready', 'processing'], true), 422);
        if ($req->status === 'ready' && $req->isPaid()) {
            $n = $req->tellFamilyReady();

            return back()->with('ok', 'Reminded '.$n.' '.str('account')->plural($n).' to come get it.');
        }
        $paid = $req->isPaid();
        $due = $paid ? '' : Billing::peso($req->charge->remaining());
        $name = $req->service->name;
        [$title, $body] = $req->status === 'processing'
            ? ['Your document is being prepared', $name.' is being prepared by the registrar. We will tell you when it is ready.'.($paid ? '' : ' You can pay the '.$due.' now (Payments) so you can get it right away.')]
            : ['Your document is ready', $paid ? $name.' is ready. You can get it at the registrar\'s office now.'
                : $name.' is ready, but '.$due.' is still unpaid. Please pay first (Payments), then get it at the registrar.'];
        $people = collect([$req->student->user])->merge($req->student->guardians()->with('user')->get()->pluck('user'))->filter()->unique('id');
        Notification::send($people, new GeneralNotice($title, $body, $paid ? '/portal/services' : '/portal/account'));

        return back()->with('ok', 'Told '.$people->count().' '.str('account')->plural($people->count()).' that it is '.($req->status === 'processing' ? 'being prepared' : 'ready').'.');
    }

    // ------------------------------------------------------------ students / parents

    private function kid(Request $request): ?Student
    {
        $u = $request->user();
        $kids = $u->role === Role::STUDENT ? Student::where('user_id', $u->id)->get() : $u->children()->get();

        return $kids->firstWhere('id', (int) $request->query('child', session('child_id'))) ?? $kids->first();
    }

    public function index(Request $request)
    {
        $child = $this->kid($request);

        return view('services.portal', [
            'child' => $child,
            'services' => SchoolService::where('is_active', true)->orderBy('name')->get(),
            'requests' => $child ? ServiceRequest::with('service', 'charge')->where('student_id', $child->id)->latest()->get() : collect(),
        ]);
    }

    /** "My requests": every request for this student, with the step tracker and what to do next. */
    public function mine(Request $request)
    {
        $child = $this->kid($request);

        return view('services.mine', [
            'child' => $child,
            'requests' => $child ? ServiceRequest::with('service', 'charge')->where('student_id', $child->id)->latest()->paginate(15) : collect(),
        ]);
    }

    public function request(Request $request, Student $student)
    {
        $u = $request->user();
        abort_unless($u->role === Role::STUDENT ? $student->user_id === $u->id && ParentAccess::studentMayPay($student) : ParentAccess::allows($u, $student, 'pay'), 403);
        $d = $request->validate(['school_service_id' => 'required|exists:school_services,id', 'copies' => 'required|integer|min:1|max:10', 'purpose' => 'nullable|max:255']);
        $service = SchoolService::where('is_active', true)->findOrFail($d['school_service_id']);
        $total = round($service->fee * $d['copies'], 2);
        $en = $student->currentEnrollment();
        abort_if($total > 0 && ! $en, 422, 'You are not enrolled this school year – ask the registrar.');
        $account = $total > 0 ? Billing::accountFor($en) : $en?->account;
        RowLock::transaction(function () use ($d, $service, $student, $u, $total, $account) {
            // Free documents skip the payment step and go straight to the registrar.
            $req = ServiceRequest::create($d + ['student_id' => $student->id, 'requested_by' => $u->id, 'status' => $total > 0 ? 'requested' : 'paid']);
            if ($total > 0) {
                $c = AccountCharge::create(['student_account_id' => $account->id, 'description' => $service->name.($d['copies'] > 1 ? ' ×'.$d['copies'] : ''), 'amount' => $total]);
                $req->update(['account_charge_id' => $c->id]);
            }
        });
        Notification::send(User::whereIn('role', [Role::REGISTRAR, Role::ADMIN])->where('is_active', true)->get(),
            new GeneralNotice('New request: '.$service->name, $student->full_name, route('services.manage', [], false)));

        return redirect()->route('portal.requests')->with('ok', $total > 0 ? __(School::payText('requests.created_fee'), ['amount' => Billing::peso($total)]) : __('requests.created_free'));
    }
}
