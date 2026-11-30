<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One uploaded spreadsheet moving through upload → mapping → preview → commit (→ rollback). */
class ImportBatch extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    /** The raw rows are never copied into the audit log. */
    protected function auditValues(array $values): array
    {
        return array_diff_key($values, array_flip(['payload', 'updated_at', 'created_at']));
    }

    protected $casts = [
        'payload' => 'encrypted:array',
        'mapping' => 'array',
        'created_ids' => 'array',
        'committed_at' => 'datetime',
        'rolled_back_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
