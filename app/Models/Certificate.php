<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Certificate of completion for one class card. The serial can be checked on the public verify page. */
class Certificate extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['issued_at' => 'datetime', 'revoked_at' => 'datetime', 'percent' => 'float'];

    public function classSubject(): BelongsTo
    {
        return $this->belongsTo(ClassSubject::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function isValid(): bool
    {
        return $this->revoked_at === null;
    }
}
