<?php

namespace App\Console\Commands;

use App\Support\Trash;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PurgeTrash extends Command
{
    protected $signature = 'eschool:trash-purge';

    protected $description = 'Permanently delete records that have been in the trash longer than the retention period.';

    public function handle(): int
    {
        [$done, $skipped] = Trash::purge();
        Log::info('trash.purge', ['deleted' => $done, 'skipped' => $skipped]);
        $this->info("{$done} record(s) deleted for good; {$skipped} kept because other records still need them.");

        return self::SUCCESS;
    }
}
