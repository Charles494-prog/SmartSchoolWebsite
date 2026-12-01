<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Services\MobileConnect;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A one-time code (printed as a QR on the handout) that connects the app to one parent or student account. */
class MobileLinkCode extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $hidden = ['code_hash'];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isUsable(): bool
    {
        return ! $this->used_at && ! $this->revoked_at && $this->expires_at->isFuture() && $this->attempts < MobileConnect::MAX_ATTEMPTS;
    }
}
