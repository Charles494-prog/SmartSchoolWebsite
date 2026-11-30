<?php

namespace App\Console\Commands;

use App\Services\AnnouncementNotifier;
use Illuminate\Console\Command;

class PublishAnnouncements extends Command
{
    protected $signature = 'eschool:announcements-publish';

    protected $description = 'Send notifications for scheduled announcements whose publish time has passed (once each).';

    public function handle(): int
    {
        $this->info(AnnouncementNotifier::publishDue().' announcement(s) published.');

        return self::SUCCESS;
    }
}
