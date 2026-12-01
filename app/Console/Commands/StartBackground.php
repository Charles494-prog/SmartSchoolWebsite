<?php

namespace App\Console\Commands;

use App\Services\BackgroundWorkers;
use App\Support\School;
use Illuminate\Console\Command;

/** Called by the start scripts: starts the scheduler, and on LAN installs also the queue worker (and Reverb when chat uses it). */
class StartBackground extends Command
{
    protected $signature = 'eschool:start-background';

    protected $description = 'Start the scheduler, queue worker and (if chat uses it) Reverb in the background, unless already running';

    public function handle(BackgroundWorkers $workers): int
    {
        $names = School::isLan() ? BackgroundWorkers::needed() : ['scheduler'];
        foreach ($names as $name) {
            $this->line($name.': '.$workers->start($name, trustHeartbeat: false));
        }

        return self::SUCCESS;
    }
}
