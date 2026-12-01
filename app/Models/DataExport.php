<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One scoped data export (.sql or encrypted .sql.enc) in storage/app/private/exports. */
class DataExport extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'counts' => 'array', 'include_hashes' => 'boolean', 'encrypted' => 'boolean', 'expires_at' => 'datetime', 'size' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function path(): string
    {
        return 'exports/'.$this->file;
    }

    public function downloadable(): bool
    {
        return $this->status === 'ok' && $this->file && $this->expires_at?->isFuture();
    }
}
