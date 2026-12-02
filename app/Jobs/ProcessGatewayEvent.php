<?php

namespace App\Jobs;

use App\Models\GatewayEvent;
use App\Services\PayMongo;
use App\Services\PayPal;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Applies a verified gateway (PayMongo / PayPal) webhook event in the background (idempotent). */
class ProcessGatewayEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $eventId) {}

    public function handle(): void
    {
        $event = GatewayEvent::find($this->eventId);
        if (! $event) {
            return;
        }
        try {
            $event->provider === 'paypal' ? PayPal::process($event) : PayMongo::process($event);
        } catch (Throwable $e) {
            Log::error(($event->provider ?: 'paymongo').'.event_failed', ['event' => $event->event_id, 'error' => $e->getMessage()]);
            $event->update(['status' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 255)]);
            throw $e;
        }
    }
}
