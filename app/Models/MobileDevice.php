<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A phone signed in to an account. Its refresh tokens form one family; revoking the device ends them all. */
class MobileDevice extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $hidden = ['push_token'];

    protected $casts = ['push_token' => 'encrypted', 'last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function refreshTokens(): HasMany
    {
        return $this->hasMany(MobileRefreshToken::class);
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null;
    }
}
