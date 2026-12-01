<?php

namespace App\Services\Push;

use App\Models\MobileDevice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Forwards notifications to a push relay (URL + key in settings; the key is stored encrypted). */
class RelayPush implements PushProvider
{
    public function __construct(private string $url, private string $key) {}

    public function name(): string
    {
        return 'relay';
    }

    public function enabled(): bool
    {
        return $this->url !== '' && $this->key !== '';
    }

    public function send(MobileDevice $device, string $title, string $body, array $data = []): bool
    {
        if (! $this->enabled() || ! $device->isActive() || ! $device->push_token) {
            return false;
        }
        try {
            return Http::timeout(5)->withToken($this->key)->post($this->url, [
                'to' => $device->push_token, 'title' => mb_substr($title, 0, 120), 'body' => mb_substr($body, 0, 500), 'data' => $data,
            ])->successful();
        } catch (Throwable $e) {
            Log::warning('push.relay_failed', ['device_id' => $device->id, 'error' => $e::class]);

            return false;
        }
    }
}
