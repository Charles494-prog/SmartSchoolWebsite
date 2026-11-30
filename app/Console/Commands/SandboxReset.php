<?php

namespace App\Console\Commands;

use App\Support\School;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/** Wipe and refill the demo data. Refuses unless this copy is a sandbox (SMARTSCHOOL_SANDBOX=true). */
class SandboxReset extends Command
{
    protected $signature = 'school:sandbox-reset {--force : Skip the confirmation question}';

    protected $description = 'Erase everything in this sandbox copy and load fresh demo data';

    public function handle(): int
    {
        if (! School::isSandbox()) {
            $this->error('This copy is not a sandbox, so nothing was changed. Live school data is never reset.');

            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm('Erase all data in this sandbox and load fresh demo data?')) {
            $this->info('Cancelled. Nothing was changed.');

            return self::SUCCESS;
        }
        Log::warning('sandbox.reset');
        $this->call('migrate:fresh', ['--force' => true, '--seed' => true, '--seeder' => DemoSeeder::class]);
        $this->info('Sandbox reset with fresh demo data.');

        return self::SUCCESS;
    }
}
