<?php

namespace App\Http\Controllers;

use App\Services\ConnectionCheck;
use App\Services\SetupSections;
use App\Support\ChatDelivery;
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

    /** "Test connection" for the school's own WebSocket service; uses the typed secret, or the saved one. */
    public function testChat(Request $request)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $d = $request->validate(SetupSections::chatRules(false));
        $secret = ($d['ws_secret'] ?? '') !== '' ? $d['ws_secret'] : ChatDelivery::secret();
        $d['ws_tls'] = $request->boolean('ws_tls') ? '1' : '0';

        return response()->json(ChatDelivery::test(ChatDelivery::customApp($d, $secret)));
    }

    public function testConnection()
    {
        return response()->json(ConnectionCheck::run());
    }
}
