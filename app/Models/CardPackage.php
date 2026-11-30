<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A saved export of a class card's content (sections, posts, quiz questions, prerequisites). Never student data. */
class CardPackage extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['payload' => 'array'];

    /** The payload is large and holds no personal data; the log keeps everything else. */
    protected function auditValues(array $values): array
    {
        return array_diff_key($values, array_flip(['payload', 'created_at', 'updated_at']));
    }

    public function classSubject(): BelongsTo
    {
        return $this->belongsTo(ClassSubject::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
