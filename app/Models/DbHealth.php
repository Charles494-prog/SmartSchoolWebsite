<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One row per table per daily check (eschool:db-health). Snapshot data, not audited. */
class DbHealth extends Model
{
    protected $table = 'db_health';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected $casts = ['missing_indexes' => 'array', 'checked_at' => 'datetime'];
}
