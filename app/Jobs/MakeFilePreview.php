<?php

namespace App\Jobs;

use App\Services\FilePreview;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class MakeFilePreview implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(public string $path) {}

    public function handle(): void
    {
        if (FilePreview::needsPreview($this->path)) {
            FilePreview::convert($this->path);
        }
    }
}
