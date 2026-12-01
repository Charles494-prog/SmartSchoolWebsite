<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One link in a device's refresh-token chain (only the SHA-256 hash is stored).
 * Not audited: a row is written on every refresh; sign-ins, revokes and reuse are audited on the device.
 */
class MobileRefreshToken extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime'];

    public function device(): BelongsTo
    {
        return $this->belongsTo(MobileDevice::class, 'mobile_device_id');
    }
}
