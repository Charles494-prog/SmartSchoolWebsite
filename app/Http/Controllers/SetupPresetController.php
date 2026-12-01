<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\SavedPreset;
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

    /** Phase 5: save the current setup as a named preset on the server. */
    public function saveNamed(Request $request)
    {
        $name = trim((string) $request->validate(['name' => 'required|string|max:80'])['name']);
        if (SavedPreset::count() >= SavedPreset::MAX) {
            return back()->withErrors(['name' => __('settings.preset_limit', ['n' => SavedPreset::MAX])]);
        }
        $file = $this->presets->export();
        $raw = SetupPreset::encode($file);
        SavedPreset::create(['name' => $name, 'checksum' => $file['checksum'], 'size_bytes' => strlen($raw), 'content' => $raw, 'created_by' => $request->user()->id]);

        return back()->with('ok', __('settings.preset_saved'));
    }

    public function rename(Request $request, SavedPreset $preset)
    {
        $preset->update(['name' => trim((string) $request->validate(['name' => 'required|string|max:80'])['name'])]);

        return back()->with('ok', __('settings.preset_renamed'));
    }

    public function destroy(SavedPreset $preset)
    {
        $preset->delete();

        return back()->with('ok', __('settings.preset_deleted'));
    }

    public function download(SavedPreset $preset)
    {
        AuditLog::record('preset_downloaded', $preset, [], ['checksum' => $preset->checksum], 'Downloaded a saved preset');

        return response()->streamDownload(fn () => print ($preset->content), 'eskwela-preset-'.(Str::slug($preset->name) ?: 'preset').'.json', [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Load a saved preset through the same preview (diff) and confirm steps as an uploaded file. */
    public function load(SavedPreset $preset)
    {
        $data = $this->presets->parse($preset->content);
        $token = Str::random(32);
        session()->put('preset_pending', ['token' => $token, 'data' => $data, 'checksum' => $preset->checksum, 'name' => $preset->name]);

        return view('setup.preset-preview', ['changes' => $this->presets->diff($data), 'token' => $token, 'name' => $preset->name]);
    }
}
