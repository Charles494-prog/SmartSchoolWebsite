<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A request to copy a package into a class card. Applied only after a head, principal, dean or admin approves. */
class CardImport extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['payload' => 'array', 'reviewed_at' => 'datetime'];

    /** The payload is large and holds no personal data; the log keeps everything else. */
    protected function auditValues(array $values): array
    {
        return array_diff_key($values, array_flip(['payload', 'created_at', 'updated_at']));
    }

    public function classSubject(): BelongsTo
    {
        return $this->belongsTo(ClassSubject::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
