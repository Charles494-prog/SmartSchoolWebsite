<?php

namespace App\Console\Commands;

use App\Services\DbHealthService;
use Illuminate\Console\Command;

class DbHealthCheck extends Command
{
    protected $signature = 'eschool:db-health';

    protected $description = 'Record table row counts and sizes and flag missing indexes (Database health page)';

    public function handle(DbHealthService $health): int
    {
        $n = $health->snapshot();
        $this->info("Checked {$n} tables.");

        return self::SUCCESS;
    }
}
