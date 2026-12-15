<?php

namespace App\Console\Commands;

use App\Jobs\MakeFilePreview;
use App\Models\Assignment;
use App\Models\Submission;
use App\Services\FilePreview;
use Illuminate\Console\Command;

class MakeFilePreviews extends Command
{
    protected $signature = 'eschool:file-previews {--now : Convert right away instead of queueing} {--retry : Also try files that failed before}';

    protected $description = 'Make in-page previews (PDF) for Word, PowerPoint and Excel files already attached to class posts and submissions.';

    public function handle(): int
    {
        if (! FilePreview::available()) {
            $this->warn(__('viewer.cmd_missing', ['path' => FilePreview::binary()]));

            return self::FAILURE;
        }
        $paths = Assignment::withTrashed()->whereNotNull('attachment_path')->pluck('attachment_path')
            ->merge(Submission::whereNotNull('file_path')->pluck('file_path'))
            ->filter(fn ($p) => FilePreview::needsPreview($p));
        $made = $failed = 0;
        foreach ($paths as $path) {
            if ($this->option('retry')) {
                FilePreview::forget($path);
            } elseif (FilePreview::status($path) === 'failed') {
                continue;
            }
            if ($this->option('now')) {
                FilePreview::convert($path) ? $made++ : $failed++;
            } else {
                MakeFilePreview::dispatch($path);
                $made++;
            }
        }
        $this->info($this->option('now')
            ? __('viewer.cmd_done', ['made' => $made, 'failed' => $failed])
            : __('viewer.cmd_queued', ['count' => $made]));

        return self::SUCCESS;
    }
}
