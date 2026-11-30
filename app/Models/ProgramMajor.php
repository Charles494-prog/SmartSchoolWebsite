<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A major/specialization of one program, or a minor (program null = open to every program). */
class ProgramMajor extends Model
{
    use Auditable;

    public const KINDS = ['major' => 'Major / specialization', 'minor' => 'Minor'];

    protected $guarded = ['id'];

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function label(): string
    {
        return $this->name.($this->kind === 'minor' ? ' (minor)' : '');
    }
}
