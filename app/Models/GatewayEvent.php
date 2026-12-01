<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A webhook event received from the gateway. The unique event id makes processing idempotent. Not audited: it is itself a log. */
class GatewayEvent extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['payload' => 'array', 'livemode' => 'boolean', 'processed_at' => 'datetime'];
}
