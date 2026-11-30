<?php

namespace App\Services;

use App\Support\School;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Section 1.10 "Test connection": can the server reach the internet, is there a public address,
 * does a request to that address come back to us, is the clock right, is a captive portal in the way?
 */
class ConnectionCheck
{
    public const PROBE = 'https://connectivitycheck.gstatic.com/generate_204';

    /** Replaceable in tests so no real DNS lookup is made. */
    public static $resolver = null;

    /** @return array{checks: list<array{key: string, label: string, ok: bool|null, detail: string}>, suggested: string} */
    public static function run(): array
    {
        $checks = [];
        $resolve = self::$resolver ?? fn (string $h) => gethostbyname($h);
        $host = (string) parse_url(self::PROBE, PHP_URL_HOST);
        $ip = $resolve($host);
        $dns = $ip !== $host && filter_var($ip, FILTER_VALIDATE_IP) !== false;
        $checks[] = ['key' => 'dns', 'label' => 'Look up internet addresses (DNS)', 'ok' => $dns, 'detail' => $dns ? 'Working.' : 'The server cannot look up internet names. Check the network or DNS settings.'];

        $https = false;
        $portal = false;
        $drift = null;
        try {
            $r = Http::timeout(5)->withoutRedirecting()->get(self::PROBE);
            $https = $r->status() === 204;
            $portal = ! $https && $r->status() > 0;
            if ($r->header('Date')) {
                $drift = abs(Carbon::parse($r->header('Date'))->diffInSeconds(now(), true));
            }
        } catch (Throwable) {
        }
        $checks[] = ['key' => 'https', 'label' => 'Reach the internet (secure web request)', 'ok' => $https, 'detail' => $https ? 'Working.' : ($portal ? 'Something answered instead of the internet.' : 'No answer from the internet.')];
        $checks[] = ['key' => 'portal', 'label' => 'No Wi-Fi sign-in page in the way', 'ok' => $https ? true : ($portal ? false : null), 'detail' => $portal ? 'A Wi-Fi sign-in page (captive portal) is blocking the server. Sign it in or ask your IT person to allow it.' : ($https ? 'None found.' : 'Could not check without internet.')];
        $clockOk = $drift === null ? null : $drift <= 120;
        $checks[] = ['key' => 'clock', 'label' => 'Server clock is correct', 'ok' => $clockOk, 'detail' => $drift === null ? 'Could not check without internet.' : ($clockOk ? 'Off by '.$drift.' seconds at most.' : 'Off by about '.round($drift / 60).' minutes. Sign-in codes and receipts need the right time; fix the computer clock.')];

        $url = (string) config('app.url');
        $public = self::isPublic($url);
        $checks[] = ['key' => 'public', 'label' => 'Public web address set', 'ok' => $public, 'detail' => $public ? $url : 'The address is '.($url ?: 'not set').', which only works inside the school.'];

        $inbound = false;
        if ($public && $https) {
            try {
                $inbound = Http::timeout(5)->get(rtrim($url, '/').'/health')->successful();
            } catch (Throwable) {
            }
        }
        $checks[] = ['key' => 'inbound', 'label' => 'Reachable from outside at that address', 'ok' => $public && $https ? $inbound : null, 'detail' => $inbound ? 'A test request came back to this server.' : ($public && $https ? 'A request to the public address did not reach this server.' : 'Needs internet and a public address first.')];

        $suggested = $inbound ? School::HOSTED : ($https ? School::LAN_OUTBOUND : School::LAN);

        return ['checks' => $checks, 'suggested' => $suggested, 'mismatch' => $suggested !== School::mode()];
    }

    public static function isPublic(string $url): bool
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        if ($host === '' || in_array($host, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($host, '.local') || str_ends_with($host, '.test')) {
            return false;
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return str_contains($host, '.');
    }
}
