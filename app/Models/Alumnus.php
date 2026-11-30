<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A graduate kept on record for alumni contact. Contact details only with consent (RA 10173). */
class Alumnus extends Model
{
    use Auditable, Concerns\Trashable;

    protected $table = 'alumni';

    protected $guarded = ['id'];

    protected $casts = ['consent_given' => 'boolean', 'batch_year' => 'integer'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function getFullNameAttribute(): string
    {
        return $this->last_name.', '.$this->first_name;
    }
}
