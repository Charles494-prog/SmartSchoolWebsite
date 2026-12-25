<?php

namespace App\Console\Commands;

use Illuminate\Foundation\Console\UpCommand;

class OpenSchool extends UpCommand
{
    public function handle()
    {
        if (rescue(fn () => UpdateSchool::isHalfUpdated(), false)) {
            $this->components->error('An update was cut off before the database was ready, so the school stays closed. Run the SmartSchool installer again. It puts your records back and opens the school.');

            return self::FAILURE;
        }

        rescue(fn () => UpdateSchool::rememberOpened());

        return parent::handle();
    }
}
