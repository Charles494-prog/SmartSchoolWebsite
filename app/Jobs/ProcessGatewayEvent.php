<?php

namespace App\Jobs;

use App\Models\GatewayEvent;
use App\Services\PayMongo;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Applies a verified PayMongo webhook event in the background (idempotent). */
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
            PayMongo::process($event);
        } catch (Throwable $e) {
            Log::error('paymongo.event_failed', ['event' => $event->event_id, 'error' => $e->getMessage()]);
            $event->update(['status' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 255)]);
            throw $e;
        }
    }
}
