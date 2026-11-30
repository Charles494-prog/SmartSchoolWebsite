<?php

namespace App\Http\Controllers;

use App\Services\SetupSections;
use Illuminate\Http\Request;

/** Sections 1.5 and 1.6: activity log level and retention, backup and message retention (shared with the setup wizard). */
class DataSettingsController extends Controller
{
    public function edit()
    {
        return view('admin.data', SetupSections::data('data'));
    }

    public function update(Request $request)
    {
        return back()->with('ok', SetupSections::save('data', $request));
    }
}
