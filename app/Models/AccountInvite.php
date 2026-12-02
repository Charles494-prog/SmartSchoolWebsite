<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A one-time link (and short code) to set a password: student setup or a parent invite. */
class AccountInvite extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $hidden = ['token', 'code'];

    /** Not stored: whether the link was emailed just now. */
    public bool $sent = false;

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'code' => 'encrypted', 'access' => 'array', 'expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** Never write the link or code (even encrypted) to the audit log. */
    protected function auditValues(array $values): array
    {
        return array_diff_key($values, array_flip([...static::$auditHidden, 'token', 'token_hash', 'code', 'code_hash']));
    }

    public function isUsable(): bool
    {
        return ! $this->used_at && $this->expires_at->isFuture();
    }
}
