<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\SoftDeletes;

/** Soft delete for records that go to the Trash (restore or delete forever; purged after the retention period). */
trait Trashable
{
    use SoftDeletes;
}
