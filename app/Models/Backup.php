<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** One backup run: an encrypted zip in storage/app/private/backups with size and SHA-256. */
class Backup extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['includes_uploads' => 'boolean', 'finished_at' => 'datetime', 'size' => 'integer'];
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function path(): string
    {
        return 'backups/'.$this->file;
    }

    /** true = file matches its recorded checksum, false = changed or missing. */
    public function intact(): bool
    {
        $disk = Storage::disk('local');

        return $this->file && $this->checksum && $disk->exists($this->path())
            && hash_equals($this->checksum, hash_file('sha256', $disk->path($this->path())));
    }

    /** Most recent successful backup, or null. */
    public static function lastGood(): ?self
    {
        return static::where('status', 'ok')->latest('finished_at')->first();
    }
}
