<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Services\AccountSetup;
use App\Support\Qr;
use App\Support\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

/** One-time links to set a password (students) or accept an invite (parents), and the printed account slip. */
class AccountSetupController extends Controller
{
    /** Type the student number + code from the slip instead of scanning the QR. */
    public function codeForm()
    {
        return view('account-setup.code');
    }

    public function code(Request $request)
    {
        $d = $request->validate(['login' => 'required|string|max:150', 'code' => 'required|string|max:20']);
        $invite = AccountSetup::findByCode($d['login'], $d['code']);
        if (! $invite) {
            return back()->withInput($request->only('login'))->withErrors(['code' => __('accounts.code_wrong')]);
        }

        return redirect()->to(AccountSetup::url($invite));
    }

    public function show(Request $request, string $token)
    {
        $invite = AccountSetup::find($token);
        if (! $invite) {
            return response()->view('account-setup.expired', [], 410);
        }

        return view('account-setup.form', ['invite' => $invite, 'action' => $request->fullUrl()]);
    }

    public function store(Request $request, string $token)
    {
        $invite = AccountSetup::find($token);
        if (! $invite) {
            return response()->view('account-setup.expired', [], 410);
        }
        $d = $request->validate([
            'name' => $invite->kind === 'parent_invite' ? 'required|string|max:120' : 'nullable',
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);
        $user = AccountSetup::complete($invite, $d['password'], $d['name'] ?? null);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('portal')->with('ok', __('accounts.setup_done'));
    }

    // ---- Staff (registrar / admin) ----

    private function authorizeStaff(): void
    {
        abort_unless(auth()->user()->hasRole(Role::ADMIN, Role::REGISTRAR), 403);
    }

    /** Printable half-A4 slip: student number, setup QR and short code. */
    public function slip(Student $student)
    {
        $this->authorizeStaff();
        $invite = AccountSetup::current($student);
        $url = $invite ? AccountSetup::url($invite) : null;

        return view('account-setup.slip', [
            's' => $student, 'invite' => $invite, 'url' => $url,
            'qr' => $url ? Qr::dataUri($url, 200) : null, 'codeUrl' => route('account.setup.code'),
        ]);
    }

    /** New link (old ones stop working), emailed again; then the slip to print. */
    public function resend(Student $student)
    {
        $this->authorizeStaff();
        AccountSetup::issueForStudent($student);

        return redirect()->route('students.account.slip', $student)->with('ok', __('accounts.resent'));
    }
}
