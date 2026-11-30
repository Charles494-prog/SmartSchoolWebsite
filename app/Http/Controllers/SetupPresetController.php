<?php

namespace App\Http\Controllers;

use App\Services\SetupPreset;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Save the school's setup as a preset file, or load one (upload, preview, confirm). Superadmin only. */
class SetupPresetController extends Controller
{
    public function __construct(private SetupPreset $presets) {}

    public function export()
    {
        $file = $this->presets->export();

        return response()->streamDownload(fn () => print (SetupPreset::encode($file)), $this->presets->filename(), [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function preview(Request $request)
    {
        $request->validate(
            ['preset' => 'required|file|max:'.SetupPreset::MAX_KB.'|mimetypes:application/json,text/plain'],
            ['preset.max' => 'This file is too large to be a preset (the limit is '.SetupPreset::MAX_KB.' KB).', 'preset.mimetypes' => 'Choose a .json preset file saved from E-Skwela.', 'preset.required' => 'Choose a preset file first.'],
        );
        $raw = (string) file_get_contents($request->file('preset')->getRealPath());
        $data = $this->presets->parse($raw);
        $token = Str::random(32);
        session()->put('preset_pending', ['token' => $token, 'data' => $data, 'checksum' => json_decode($raw, true)['checksum'], 'name' => Str::limit($request->file('preset')->getClientOriginalName(), 80)]);

        return view('setup.preset-preview', ['changes' => $this->presets->diff($data), 'token' => $token, 'name' => session('preset_pending.name')]);
    }

    public function apply(Request $request)
    {
        $pending = session('preset_pending');
        $token = (string) $request->validate(['token' => 'required|string|size:32'])['token'];
        if (! $pending || ! hash_equals($pending['token'], $token)) {
            return redirect()->route('setup.wizard')->withErrors(['preset' => 'That preview has expired. Choose the preset file again.']);
        }
        session()->forget('preset_pending');
        $this->presets->apply($pending['data'], $pending['checksum']);

        return redirect()->route('setup.wizard')->with('wizard_ok', 'Preset loaded. Each part is marked done; open any part to review it.');
    }

    public function cancel()
    {
        session()->forget('preset_pending');

        return redirect()->route('setup.wizard');
    }
}
