<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FormDefinition extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean'];

    public function versions(): HasMany
    {
        return $this->hasMany(FormVersion::class);
    }

    public function currentVersion(): ?FormVersion
    {
        return $this->versions()->where('is_current', true)->latest('id')->first();
    }
}
