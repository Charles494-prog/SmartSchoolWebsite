<?php

namespace App\Http\Controllers;

use App\Support\PhoneAddress;
use App\Support\Qr;
use App\Support\School;
use Illuminate\Http\Request;

class PhoneAppController extends Controller
{
    public const APK_URL = 'https://github.com/Charles494-prog/SmartSchoolWebsite/releases/latest/download/E-Skwela.apk';

    public const DEVICES = ['android', 'iphone', 'computer'];

    public function __invoke(Request $request)
    {
        $locales = array_keys(config('smartschool.locales'));
        if (in_array($request->query('lang'), $locales, true)) {
            app()->setLocale($request->query('lang'));
        } elseif (! $request->user() && ! $request->session()->has('locale')) {
            app()->setLocale($request->getPreferredLanguage($locales));
        }
        if (! School::allows('mobile_app')) {
            return response()->view('public.phone-app-school-only', [
                'school' => School::name() ?: 'E-Skwela',
                'computer' => $this->device((string) $request->userAgent()) === 'computer',
            ])->header('Vary', 'User-Agent, Accept-Language');
        }
        $device = in_array($request->query('device'), self::DEVICES, true) ? $request->query('device') : $this->device((string) $request->userAgent());
        $address = School::publicUrl();
        $ready = PhoneAddress::works();

        return response()->view('public.phone-app', [
            'school' => School::name() ?: 'E-Skwela',
            'device' => $device,
            'chosen' => array_filter($request->only('device', 'lang'), 'is_string'),
            'address' => $address,
            'ready' => $ready,
            'wifiOnly' => PhoneAddress::wifiOnly(),
            'audience' => PhoneAddress::audience(),
            'apk' => self::APK_URL,
            'open' => 'eskwela://connect?server='.urlencode($address),
            'qr' => $ready && PhoneAddress::canShowQr() ? Qr::dataUri(PhoneAddress::appUrl(), 280) : null,
        ])->header('Vary', 'User-Agent, Accept-Language');
    }

    private function device(string $agent): string
    {
        return match (true) {
            (bool) preg_match('/iphone|ipad|ipod/i', $agent) => 'iphone',
            stripos($agent, 'android') !== false => 'android',
            default => 'computer',
        };
    }
}
