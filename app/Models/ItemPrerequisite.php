<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Finish post B (optionally with at least N%) before post A opens." */
class ItemPrerequisite extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['min_percent' => 'integer'];

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(Assignment::class);
    }

    public function required(): BelongsTo
    {
        return $this->belongsTo(Assignment::class, 'requires_assignment_id');
    }
}
