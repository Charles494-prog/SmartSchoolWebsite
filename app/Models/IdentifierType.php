<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IdentifierType extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['is_required' => 'boolean', 'digits_only' => 'boolean', 'show_on_id_card' => 'boolean', 'show_on_forms' => 'boolean', 'is_active' => 'boolean'];

    public const APPLIES = ['student' => 'Students', 'staff' => 'Staff', 'guardian' => 'Parents / guardians'];

    public const REQUIRED_AT = ['application' => 'At application', 'enrollment' => 'At enrollment', 'forms' => 'Before official forms'];

    public const CHECKSUMS = ['luhn' => 'Luhn (mod 10)', 'mod11' => 'Mod 11'];

    public const SCOPES = ['system' => 'Unique in the whole school', 'school_year' => 'Unique per school year', 'none' => 'Not unique'];

    public function values(): HasMany
    {
        return $this->hasMany(PersonIdentifier::class);
    }

    public static function active(string $appliesTo = 'student')
    {
        return static::where('is_active', true)->where('applies_to', $appliesTo)->orderBy('sort_order')->get();
    }
}
