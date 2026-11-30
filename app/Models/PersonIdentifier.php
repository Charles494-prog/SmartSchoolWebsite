<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class PersonIdentifier extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    public function type(): BelongsTo
    {
        return $this->belongsTo(IdentifierType::class, 'identifier_type_id');
    }

    public function person(): MorphTo
    {
        return $this->morphTo();
    }
}
