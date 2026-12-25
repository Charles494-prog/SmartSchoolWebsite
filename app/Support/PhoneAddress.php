<?php

namespace App\Support;

use App\Models\Setting;
use App\Services\ConnectionCheck;
use Closure;
use Symfony\Component\HttpFoundation\IpUtils;

class PhoneAddress
{
    public const THIS_COMPUTER = 'this_computer';

    public const OLD_NETWORK = 'old_network';

    public const WIFI = 'wifi';

    public const INTERNET = 'internet';

    public const NOT_SECURE = 'not_secure';

    public const SUBFOLDER = 'subfolder';

    public const WRONG = 'wrong';

    public static ?Closure $addresses = null;

    public static ?Closure $listener = null;

    public static function current(): string
    {
        $saved = rtrim((string) Setting::get('public_url'), '/');
        if ($saved !== '') {
            return $saved;
        }
        $installed = rtrim((string) config('app.url'), '/');

        return in_array(self::kind($installed), [self::THIS_COMPUTER, self::OLD_NETWORK], true) ? (self::suggestion() ?? $installed) : $installed;
    }

    public static function read(string $input): array
    {
        if (! preg_match('~^(https?)://([^/?#@\\\\\s:]+)(?::(\d{1,5}))?(/[^?#\s\\\\]*)?$~iu', trim($input), $parts)) {
            return ['problem' => self::WRONG, 'address' => null];
        }
        $scheme = strtolower($parts[1]);
        $host = strtolower(rtrim((string) idn_to_ascii($parts[2], IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46), '.'));
        $port = ($parts[3] ?? '') === '' ? null : (int) $parts[3];
        if (self::isThisComputer($host) && $host !== '') {
            return ['problem' => self::THIS_COMPUTER, 'address' => null];
        }
        if (! self::isHost($host) || ($port !== null && ($port < 1 || $port > 65535))) {
            return ['problem' => self::WRONG, 'address' => null];
        }
        if (! preg_match('~^(/|/app/?|/login/?)?$~i', $parts[4] ?? '')) {
            return ['problem' => self::SUBFOLDER, 'address' => null];
        }
        if ($scheme === 'http' && ! self::isPrivateHost($host)) {
            return ['problem' => self::NOT_SECURE, 'address' => null];
        }
        $usual = $port === null || $port === ($scheme === 'https' ? 443 : 80);

        return ['problem' => null, 'address' => $scheme.'://'.$host.($usual ? '' : ':'.$port)];
    }

    public static function kind(?string $url = null): string
    {
        $url ??= School::publicUrl();
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        if ($host === '' && trim($url) !== '') {
            return self::WRONG;
        }
        if (self::isThisComputer($host)) {
            return self::THIS_COMPUTER;
        }
        if ($problem = self::read($url)['problem']) {
            return $problem;
        }
        if (ConnectionCheck::isPublic($url)) {
            return self::INTERNET;
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $host !== self::openedHost() && ! in_array($host, self::own(), true)) {
            return self::OLD_NETWORK;
        }

        return self::WIFI;
    }

    public static function works(): bool
    {
        return in_array(self::kind(), [self::WIFI, self::INTERNET], true);
    }

    public static function canShowQr(): bool
    {
        return self::works() && ! self::isClosed();
    }

    public static function wifiOnly(): bool
    {
        return in_array(self::kind(), [self::WIFI, self::OLD_NETWORK, self::THIS_COMPUTER], true);
    }

    public static function audience(): array
    {
        if (self::wifiOnly()) {
            $keys = ['mobile.who_wifi'];
        } else {
            $keys = ['mobile.who_online'];
            if (Setting::get('student_lan_only') === '1') {
                $keys[] = Setting::get('parent_lan_only') === '1' ? 'mobile.who_families_school' : 'mobile.who_students_school';
            }
        }

        return $keys;
    }

    public static function status(): array
    {
        $address = School::publicUrl();
        $kind = self::kind();
        $ready = self::works();
        $problem = $ready ? null : $kind;
        $suggestion = $ready ? null : self::suggestion();
        if ($suggestion !== null && in_array($kind, [self::NOT_SECURE, self::SUBFOLDER], true) && self::kind($suggestion) !== self::INTERNET) {
            $suggestion = null;
        }
        if ($kind === self::WIFI && ! self::answers()) {
            $problem = 'closed';
            $other = self::suggestion();
            $suggestion = $other !== null && $other !== $address && self::answers($other) ? $other : null;
            $ready = ! self::isClosed();
        }

        return [
            'address' => $address,
            'url' => self::appUrl(),
            'ready' => $ready,
            'problem' => $problem,
            'suggestion' => $suggestion,
            'wifi_only' => self::wifiOnly(),
            'audience' => self::audience(),
        ];
    }

    public static function steps(?string $locale = null): array
    {
        return array_map(fn ($key) => __($key, [], $locale), ['mobile.step_scan', 'mobile.step_install', 'mobile.step_login']);
    }

    public static function appUrl(): string
    {
        return School::publicUrl().'/app';
    }

    public static function suggestion(): ?string
    {
        $opened = rtrim(request()->root(), '/');
        $kind = self::kind($opened);
        if ($kind === self::INTERNET) {
            return $opened;
        }
        if (in_array($kind, [self::NOT_SECURE, self::SUBFOLDER], true)) {
            return null;
        }
        $ip = filter_var(self::openedHost(), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && ! self::isThisComputer(self::openedHost())
            ? self::openedHost()
            : (self::own()[0] ?? null);
        if ($ip === null) {
            return null;
        }
        $secure = request()->isSecure();
        $port = (int) request()->getPort();

        return self::read(($secure ? 'https' : 'http').'://'.$ip.':'.$port)['address'];
    }

    public static function answers(?string $url = null): bool
    {
        $url ??= School::publicUrl();
        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_PORT) ?: (str_starts_with($url, 'https://') ? 443 : 80);
        if (self::$listener) {
            return (self::$listener)($host, $port);
        }
        $socket = @fsockopen($host, $port, $code, $message, 1);
        if (! $socket) {
            return false;
        }
        fclose($socket);

        return true;
    }

    public static function port(): int
    {
        $url = School::publicUrl();

        return parse_url($url, PHP_URL_PORT) ?: (str_starts_with($url, 'https://') ? 443 : 80);
    }

    private static function isClosed(): bool
    {
        $host = (string) parse_url(School::publicUrl(), PHP_URL_HOST);

        return self::kind() === self::WIFI && filter_var($host, FILTER_VALIDATE_IP) !== false && ! self::answers();
    }

    private static function isHost(string $host): bool
    {
        if ($host === '' || strlen($host) > 253) {
            return false;
        }
        $labels = explode('.', $host);
        foreach ($labels as $label) {
            if (! preg_match('/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/D', $label)) {
                return false;
            }
        }

        return ! preg_match('/^([0-9]+|0x[0-9a-f]*)$/D', end($labels)) || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
    }

    private static function isPrivateHost(string $host): bool
    {
        return str_ends_with($host, '.local') || IpUtils::checkIp($host, ['10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10']);
    }

    private static function own(): array
    {
        if (self::$addresses) {
            return (self::$addresses)();
        }

        return PerRequest::remember('phone.addresses', function () {
            $found = array_filter([School::lanIp()]);
            foreach (function_exists('net_get_interfaces') ? (net_get_interfaces() ?: []) : [] as $name => $card) {
                if (! ($card['up'] ?? false) || preg_match('/^(lo|docker|br-|veth|virbr|vboxnet|vmnet)/', (string) $name)) {
                    continue;
                }
                foreach ($card['unicast'] ?? [] as $entry) {
                    $found[] = $entry['address'] ?? '';
                }
            }

            return array_values(array_unique(array_filter($found, fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                && ! str_starts_with($ip, '127.') && ! str_starts_with($ip, '169.254.'))));
        });
    }

    private static function openedHost(): string
    {
        return trim(request()->getHost(), '[]');
    }

    private static function isThisComputer(string $host): bool
    {
        return $host === '' || $host === 'localhost' || str_ends_with($host, '.localhost') || str_starts_with($host, '127.') || in_array($host, ['::1', '0.0.0.0'], true);
    }
}
