<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Pusher\Pusher;
use Throwable;

/**
 * How chat messages reach people: simple refresh (poll, default), Reverb (built-in live server)
 * or the school's own Pusher-compatible WebSocket service. Polling always stays on as the fallback.
 */
class ChatDelivery
{
    public const OPTIONS = ['poll', 'reverb', 'custom'];

    public const REVERB_PORT = 8080;

    public static function mode(): string
    {
        $m = (string) Setting::get('chat.delivery');

        return in_array($m, self::OPTIONS, true) ? $m : 'poll';
    }

    public static function live(): bool
    {
        return self::mode() !== 'poll';
    }

    /** Decrypted secret for the current mode, or '' when missing/broken. */
    public static function secret(string $key = 'chat.ws_secret'): string
    {
        $v = (string) Setting::get($key);
        try {
            return $v === '' ? '' : Crypt::decryptString($v);
        } catch (Throwable) {
            return '';
        }
    }

    public static function putSecret(string $plain, string $key = 'chat.ws_secret'): void
    {
        Setting::put($key, Crypt::encryptString($plain));
    }

    /** Reverb needs an app id/key/secret; made once, the secret stored encrypted. */
    public static function ensureReverbKeys(): void
    {
        if (! Setting::get('chat.reverb_key')) {
            Setting::put('chat.reverb_app_id', (string) random_int(100000, 999999));
            Setting::put('chat.reverb_key', Str::lower(Str::random(20)));
            self::putSecret(Str::random(32), 'chat.reverb_secret');
        }
    }

    /** Points Laravel's broadcaster (and the Reverb server) at the chosen delivery. Called on boot. */
    public static function configure(): void
    {
        try {
            $mode = self::mode();
        } catch (Throwable) {
            return; // no database yet (installing)
        }
        if ($mode === 'reverb') {
            $app = ['key' => (string) Setting::get('chat.reverb_key'), 'secret' => self::secret('chat.reverb_secret'), 'app_id' => (string) Setting::get('chat.reverb_app_id')];
            config([
                'broadcasting.default' => 'reverb',
                'broadcasting.connections.reverb' => $app + ['driver' => 'reverb', 'options' => ['host' => '127.0.0.1', 'port' => self::REVERB_PORT, 'scheme' => 'http', 'useTLS' => false], 'client_options' => ['timeout' => 3, 'connect_timeout' => 2]],
                'reverb.apps.apps.0' => array_merge((array) config('reverb.apps.apps.0'), $app),
                'reverb.servers.reverb.port' => self::REVERB_PORT,
            ]);
        } elseif ($mode === 'custom') {
            config([
                'broadcasting.default' => 'pusher',
                'broadcasting.connections.pusher' => ['driver' => 'pusher'] + self::customApp() + ['client_options' => ['timeout' => 3, 'connect_timeout' => 2]],
            ]);
        } else {
            config(['broadcasting.default' => 'null']);
        }
    }

    /** @return array{key: string, secret: string, app_id: string, options: array} */
    public static function customApp(?array $d = null, ?string $secret = null): array
    {
        $d ??= ['ws_host' => Setting::get('chat.ws_host'), 'ws_port' => Setting::get('chat.ws_port'), 'ws_app_id' => Setting::get('chat.ws_app_id'), 'ws_key' => Setting::get('chat.ws_key'), 'ws_tls' => Setting::get('chat.ws_tls')];
        $tls = (string) ($d['ws_tls'] ?? '1') === '1';

        return [
            'key' => (string) ($d['ws_key'] ?? ''), 'secret' => $secret ?? self::secret(), 'app_id' => (string) ($d['ws_app_id'] ?? ''),
            'options' => ['host' => (string) ($d['ws_host'] ?? ''), 'port' => (int) (($d['ws_port'] ?? null) ?: ($tls ? 443 : 80)), 'scheme' => $tls ? 'https' : 'http', 'useTLS' => $tls],
        ];
    }

    /** What the browser needs to subscribe (never the secret), or null for simple refresh. */
    public static function client(): ?array
    {
        return match (self::mode()) {
            'reverb' => ['key' => (string) Setting::get('chat.reverb_key'), 'host' => request()->getHost(), 'port' => self::REVERB_PORT, 'tls' => false],
            'custom' => ['key' => (string) Setting::get('chat.ws_key'), 'host' => (string) Setting::get('chat.ws_host'), 'port' => (int) (Setting::get('chat.ws_port') ?: 443), 'tls' => Setting::get('chat.ws_tls') !== '0'],
            default => null,
        };
    }

    /** Extra connect-src entries for the CSP. */
    public static function cspSources(): string
    {
        try {
            $c = self::client();
        } catch (Throwable) {
            return '';
        }
        if (! $c || $c['host'] === '') {
            return '';
        }

        return ' '.($c['tls'] ? 'wss' : 'ws').'://'.$c['host'].':'.$c['port'];
    }

    /** Server-side check of a Pusher-compatible service. @return array{ok: bool, message: string} */
    public static function test(array $app): array
    {
        try {
            $o = $app['options'];
            $p = new Pusher($app['key'], $app['secret'], $app['app_id'], ['host' => $o['host'], 'port' => $o['port'], 'scheme' => $o['scheme'], 'useTLS' => $o['useTLS'], 'timeout' => 5]);
            $p->getChannels();

            return ['ok' => true, 'message' => __('chat.test_ok')];
        } catch (Throwable) {
            return ['ok' => false, 'message' => __('chat.test_failed')];
        }
    }
}
