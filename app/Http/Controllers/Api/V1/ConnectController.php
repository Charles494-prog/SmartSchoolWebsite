<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MobileDevice;
use App\Models\Setting;
use App\Services\MobileConnect;
use App\Services\Push\PushProvider;
use App\Support\School;
use Illuminate\Http\Request;

/** Phase 13: school info for the QR connect screen, linking codes, refresh tokens and devices. */
class ConnectController extends Controller
{
    public const API_VERSION = '1.1';

    /** Public, throttled, nothing sensitive: the app shows it before the user connects. */
    public function schoolInfo(PushProvider $push)
    {
        $logo = Setting::get('logo_path');

        return response()->json([
            'name' => School::name(),
            'logo_url' => $logo ? School::publicUrl().route('school.logo', ['v' => substr(md5($logo), 0, 8)], false) : null,
            'api_version' => self::API_VERSION,
            'base_url' => School::publicUrl().'/api/v1',
            'features' => [
                'finance' => School::module('finance'),
                'push' => $push->enabled(),
                'mobile_app' => School::allows('mobile_app'),
                'link_codes' => School::allows('mobile_app'),
            ],
        ])->header('Cache-Control', 'public, max-age=300');
    }

    public function link(Request $request)
    {
        $d = $request->validate(['code' => 'required|string|max:40', 'device_name' => 'required|string|max:100', 'platform' => 'nullable|in:ios,android,web', 'app_version' => 'nullable|string|max:20']);

        return response()->json(MobileConnect::redeem($d['code'], $d['device_name'], $d['platform'] ?? null, $d['app_version'] ?? null), 201);
    }

    public function refresh(Request $request)
    {
        $d = $request->validate(['refresh_token' => 'required|string|size:64']);

        return response()->json(MobileConnect::refresh($d['refresh_token']));
    }

    public function devices(Request $request)
    {
        $current = MobileConnect::deviceForToken($request->user()->currentAccessToken());
        $list = MobileDevice::where('user_id', $request->user()->id)->whereNull('revoked_at')->latest('last_seen_at')->get();

        return response()->json(['data' => $list->map(fn ($d) => [
            'id' => $d->id, 'name' => $d->name, 'platform' => $d->platform, 'app_version' => $d->app_version,
            'last_seen_at' => $d->last_seen_at?->toIso8601String(), 'current' => $current?->id === $d->id,
        ])]);
    }

    public function revokeDevice(Request $request, MobileDevice $device)
    {
        abort_unless($device->user_id === $request->user()->id, 404);
        MobileConnect::revoke($device, 'user');

        return response()->noContent();
    }

    public function pushToken(Request $request)
    {
        $d = $request->validate(['push_token' => 'nullable|string|max:512']);
        $device = MobileConnect::deviceForToken($request->user()->currentAccessToken());
        abort_unless($device, 404);
        $device->update(['push_token' => $d['push_token'] ?? null]);

        return response()->noContent();
    }
}
