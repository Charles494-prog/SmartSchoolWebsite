<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Phase 5: a named setup preset saved on the server. `content` is the same JSON as a downloaded preset file. */
class SavedPreset extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $hidden = ['content'];

    /** Keep the preset body out of the activity log; the checksum identifies it. */
    protected function auditValues(array $values): array
    {
        return array_diff_key($values, array_flip([...static::$auditHidden, 'content']));
    }

    public const MAX = 20;

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
