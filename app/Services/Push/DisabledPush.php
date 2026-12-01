<?php

namespace App\Services\Push;

use App\Models\MobileDevice;

/** Default: no push. The app checks for news when it opens. */
class DisabledPush implements PushProvider
{
    public function name(): string
    {
        return 'disabled';
    }

    public function enabled(): bool
    {
        return false;
    }

    public function send(MobileDevice $device, string $title, string $body, array $data = []): bool
    {
        return false;
    }
}
