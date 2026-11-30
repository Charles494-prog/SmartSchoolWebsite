<?php

namespace App\Console\Commands;

use App\Models\ArchiveRun;
use App\Models\SchoolYear;
use App\Services\DbHealthService;
use Illuminate\Console\Command;

/** Moves a closed school year's attendance and activity-log rows to archive tables, or brings them back. */
class ArchiveSchoolYear extends Command
{
    protected $signature = 'eschool:archive {year : School year name or id} {--restore : Bring the archived rows back} {--force : Do not ask for confirmation}';

    protected $description = 'Archive (or restore) a closed school year\'s attendance and activity-log rows';

    public function handle(DbHealthService $health): int
    {
        $arg = (string) $this->argument('year');
        $year = SchoolYear::where('name', $arg)->orWhere('id', ctype_digit($arg) ? (int) $arg : 0)->first();
        if (! $year) {
            $this->error('School year not found.');

            return self::FAILURE;
        }

        if ($this->option('restore')) {
            $run = ArchiveRun::where('school_year_id', $year->id)->whereNull('restored_at')->latest('id')->first();
            if (! $run) {
                $this->error('Nothing archived for this school year.');

                return self::FAILURE;
            }
            if (! $this->option('force') && ! $this->confirm("Restore archived rows for {$year->name}?")) {
                return self::FAILURE;
            }
            $health->restore($run);
            $this->info("Restored {$year->name}.");

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Archive {$year->name}? Its attendance and activity-log rows move to archive tables (reversible).")) {
            return self::FAILURE;
        }
        try {
            $run = $health->archive($year);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Archived '.array_sum($run->counts).' rows from '.$year->name.'.');

        return self::SUCCESS;
    }
}
