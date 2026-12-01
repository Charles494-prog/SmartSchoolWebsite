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
        $out[] = ['key' => 'mode', 'label' => __('mobile.h_mode'), 'ok' => $allowed, 'detail' => $allowed ? __('mobile.h_mode_ok') : __('mobile.h_mode_off')];

        $url = School::publicUrl();
        $host = (string) parse_url($url, PHP_URL_HOST);
        $public = $host !== '' && ! in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            && (! filter_var($host, FILTER_VALIDATE_IP) || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
        $https = str_starts_with($url, 'https://');
        $out[] = ['key' => 'url', 'label' => __('mobile.h_url'), 'ok' => $public && $https, 'detail' => ! $public ? __('mobile.h_url_missing') : ($https ? $url : __('mobile.h_url_http'))];

        $reach = null;
        $detail = __('mobile.h_reach_need_url');
        if ($public) {
            try {
                $r = Http::timeout(5)->acceptJson()->get($url.'/api/v1/public/school-info');
                $reach = $r->successful() && $r->json('api_version') !== null;
                $detail = $reach ? __('mobile.h_reach_ok') : __('mobile.h_reach_wrong', ['status' => $r->status()]);
            } catch (Throwable) {
                $reach = false;
                $detail = __('mobile.h_reach_none');
            }
        }
        $out[] = ['key' => 'reachable', 'label' => __('mobile.h_reach'), 'ok' => $reach, 'detail' => $detail];

        $push = app(PushProvider::class);
        $out[] = ['key' => 'push', 'label' => __('mobile.h_push'), 'ok' => $push->enabled() ? true : null, 'detail' => $push->enabled() ? __('mobile.h_push_on') : __('mobile.h_push_off')];

        $devices = MobileDevice::whereNull('revoked_at')->count();
        $codes = MobileLinkCode::whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count();
        $out[] = ['key' => 'usage', 'label' => __('mobile.h_usage'), 'ok' => null, 'detail' => __('mobile.h_usage_detail', ['devices' => $devices, 'codes' => $codes])];

        return $out;
    }
}
