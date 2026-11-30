<?php

namespace App\Http\Controllers;

use App\Services\ConnectionCheck;
use App\Services\SetupSections;
use App\Support\SchoolProfile;
use Illuminate\Http\Request;

/** Settings home for every setup-wizard section: same partials and save rules as the wizard. */
class SchoolSetupController extends Controller
{
    public function edit(string $section = 'connect')
    {
        abort_unless(isset(SetupSections::SECTIONS[$section]), 404);

        return view('admin.school-setup', [
            'section' => $section,
            'sectionData' => SetupSections::data($section),
            'blocked' => SchoolProfile::blockedForms(),
        ]);
    }

    public function update(Request $request, string $section)
    {
        $message = SetupSections::save($section, $request);

        return redirect()->route('school-setup.edit', $section)->with('ok', $message);
    }

    public function testConnection()
    {
        return response()->json(ConnectionCheck::run());
    }
}
