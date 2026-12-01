<?php

namespace App\Services\Push;

use App\Models\MobileDevice;

/** Sends a notification to a phone. Bound in AppServiceProvider from the push_provider setting. */
interface PushProvider
{
    public function name(): string;

    public function enabled(): bool;

    /** @param array<string, scalar> $data */
    public function send(MobileDevice $device, string $title, string $body, array $data = []): bool;
}
