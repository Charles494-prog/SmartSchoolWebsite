<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A college degree program, e.g. BSIT, with its CHED memorandum order (CMO) reference. */
class Program extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    public const MODES = ['block' => 'Block sections only', 'self' => 'Students pick their own classes', 'mixed' => 'Block sections or own classes'];

    public const APPROVALS = ['none' => 'No approval needed', 'adviser' => 'Adviser approves', 'dean' => 'Dean approves', 'both' => 'Adviser, then dean'];

    protected $casts = ['is_active' => 'boolean', 'lecture_rate' => 'float', 'lab_rate' => 'float', 'years' => 'integer',
        'min_units' => 'float', 'max_units' => 'float', 'enlistment_opens_at' => 'datetime', 'enlistment_closes_at' => 'datetime'];

    public function adviser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adviser_id');
    }

    /** Is the self-enlistment window open now? No dates = always open. */
    public function windowOpen(): bool
    {
        return (! $this->enlistment_opens_at || now()->gte($this->enlistment_opens_at))
            && (! $this->enlistment_closes_at || now()->lte($this->enlistment_closes_at));
    }

    public function maxUnits(): ?float
    {
        $v = $this->max_units ?? Setting::get('college_max_units');

        return $v === null || $v === '' ? null : (float) $v;
    }

    public function minUnits(): ?float
    {
        $v = $this->min_units ?? Setting::get('college_min_units');

        return $v === null || $v === '' ? null : (float) $v;
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function majors(): HasMany
    {
        return $this->hasMany(ProgramMajor::class)->where('kind', 'major')->orderBy('name');
    }

    public function curricula(): HasMany
    {
        return $this->hasMany(Curriculum::class)->orderByDesc('effective_year');
    }
}
