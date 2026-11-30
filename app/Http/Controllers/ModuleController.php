<?php

namespace App\Http\Controllers;

use App\Services\SetupSections;
use Illuminate\Http\Request;

/** Section 1.2: optional modules. Off = gone from menus, search, dashboards and routes. Data is kept. */
class ModuleController extends Controller
{
    public function edit()
    {
        return view('admin.modules', SetupSections::data('modules'));
    }

    public function update(Request $request)
    {
        return redirect()->route('modules.edit')->with('ok', SetupSections::save('modules', $request));
    }
}
