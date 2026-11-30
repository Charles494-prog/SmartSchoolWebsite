<?php

namespace App\Http\Controllers;

use App\Models\SchoolYear;
use App\Models\Section;
use App\Services\Dashboard;
use App\Support\Role;
use App\Support\School;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        if ($u->pref('start', 'Home') !== 'Home' && ! $request->session()->pull('start_done') && ! $request->has('home') && ! $request->session()->has('start_applied')) {
            $request->session()->put('start_applied', true);   // only right after signing in

            return redirect((new WelcomeController)->startUrl($u));
        }
        if ($u->hasRole(Role::STUDENT, Role::PARENT)) {
            return redirect()->route('portal');
        }
        // Pop up the setup wizard once per sign-in until the school is set up.
        if ($u->isAdmin() && ! School::isSetUp() && ! Section::exists() && ! $request->session()->has('wizard_seen')) {
            $request->session()->put('wizard_seen', true);

            return redirect()->route('setup.wizard');
        }
        if ($u->role === Role::GUARD) {
            return redirect()->route('attendance.scan');
        }
        if ($u->role === Role::BOOKSTORE) {
            return redirect()->route('shop.manage');
        }
        $sy = SchoolYear::current();
        $data = ['sy' => $sy, 'u' => $u];

        if ($u->isAdmin()) {
            $data['steps'] = Dashboard::setupSteps($sy);
        }
        if ($u->hasRole(Role::ADMIN, Role::REGISTRAR, Role::CASHIER)) {
            $data += Dashboard::office($sy);
        }
        if (Dashboard::isAcademicLead($u)) {
            $data['academic'] = Dashboard::academic($u, $sy);
        }
        if ($u->role === Role::TEACHER) {
            $data += Dashboard::teacher($u, $sy);
        }

        return view('dashboard.index', $data);
    }
}
