<?php

namespace App\Services;

use App\Models\MobileDevice;
use App\Models\MobileLinkCode;
use App\Services\Push\PushProvider;
use App\Support\School;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Health panel for the "Mobile apps" setup part: can phones reach this school, is push on? */
class MobileHealth
{
    /** @return list<array{key: string, label: string, ok: bool|null, detail: string}> */
    public static function run(): array
    {
        $out = [];
        $allowed = School::allows('mobile_app');
        $out[] = ['key' => 'mode', 'label' => 'Mobile app is allowed', 'ok' => $allowed, 'detail' => $allowed ? 'Online mode.' : (string) (School::whyNot('mobile_app') ?? 'Switch to Online mode first.')];

        $url = School::publicUrl();
        $host = (string) parse_url($url, PHP_URL_HOST);
        $public = $host !== '' && ! in_array($host, ['localhost', '127.0.0.1', '::1'], true) 
            && (! filter_var($host, FILTER_VALIDATE_IP) || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
        $https = str_starts_with($url, 'https://');
        $out[] = ['key' => 'url', 'label' => 'Public address', 'ok' => $public && $https, 'detail' => ! $public ? 'Set the address phones use, like https://school.example.ph.' : ($https ? $url : 'Use https:// so sign-ins are protected.')];

        $reach = null;
        $detail = 'Needs a public address first.';
        if ($public) {
            try {
                $r = Http::timeout(5)->acceptJson()->get($url.'/api/v1/public/school-info');
                $reach = $r->successful() && $r->json('api_version') !== null;
                $detail = $reach ? 'Phones can reach this school.' : 'The address answered, but not as this school (status '.$r->status().').';
            } catch (Throwable) {
                $reach = false;
                $detail = 'No answer at that address. Check the domain, port forwarding or tunnel.';
            }
        }
        $out[] = ['key' => 'reachable', 'label' => 'Reachable from phones', 'ok' => $reach, 'detail' => $detail];

        $push = app(PushProvider::class);
        $out[] = ['key' => 'push', 'label' => 'Push notifications', 'ok' => $push->enabled() ? true : null, 'detail' => $push->enabled() ? 'Sent through the relay.' : 'Off. The app checks for news when opened.'];

        $devices = MobileDevice::whereNull('revoked_at')->count();
        $codes = MobileLinkCode::whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count();
        $out[] = ['key' => 'usage', 'label' => 'Connected phones', 'ok' => null, 'detail' => $devices.' phone(s) connected, '.$codes.' invite code(s) waiting.'];

        return $out;
    }
}
