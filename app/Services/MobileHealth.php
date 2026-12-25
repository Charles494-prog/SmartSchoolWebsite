<?php

namespace App\Services;

use App\Support\PhoneAddress;
use App\Support\School;
use Illuminate\Support\Facades\Http;
use Throwable;

class MobileHealth
{
    /** @return list<array{key: string, label: string, ok: bool|null, detail: string}> */
    public static function run(): array
    {
        $url = School::publicUrl();
        $kind = PhoneAddress::kind($url);
        $wifi = PhoneAddress::wifiOnly();

        return [
            self::row('mode', null, implode(' ', array_map(fn ($key) => __($key), PhoneAddress::audience()))),
            self::address($url, $kind),
            self::answer($url, $kind),
            self::row('phone', null, $wifi ? __('mobile.h_phone_wifi') : __('mobile.h_phone_online')),
        ];
    }

    private static function address(string $url, string $kind): array
    {
        return match (true) {
            $kind === PhoneAddress::THIS_COMPUTER => self::row('url', false, __('mobile.h_url_this_computer', ['address' => $url])),
            $kind === PhoneAddress::OLD_NETWORK => self::row('url', false, __('mobile.h_url_old_network', ['address' => $url])),
            $kind === PhoneAddress::WIFI => self::row('url', false, __('mobile.h_url_online_wifi', ['address' => $url])),
            $kind === PhoneAddress::INTERNET => self::row('url', true, $url),
            default => self::row('url', false, __('mobile.fix_'.$kind, ['address' => $url])),
        };
    }

    private static function answer(string $url, string $kind): array
    {
        if ($kind === PhoneAddress::WIFI) {
            $answers = PhoneAddress::answers($url);

            return self::row('reach', $answers, $answers ? __('mobile.h_reach_wifi') : __('mobile.h_reach_wifi_none'));
        }
        if ($kind !== PhoneAddress::INTERNET) {
            return self::row('reach', null, __('mobile.h_reach_need_url'));
        }
        try {
            $r = Http::timeout(5)->acceptJson()->get($url.'/api/v1/public/school-info');
        } catch (Throwable) {
            return self::row('reach', false, __('mobile.h_reach_none'));
        }
        $answers = $r->successful() && $r->json('api_version') !== null;

        return self::row('reach', $answers, $answers ? __('mobile.h_reach_ok') : __('mobile.h_reach_wrong', ['status' => $r->status()]));
    }

    private static function row(string $key, ?bool $ok, string $detail): array
    {
        return ['key' => $key, 'label' => __('mobile.h_'.$key), 'ok' => $ok, 'detail' => $detail];
    }
}
