<?php

use App\Http\Controllers\AllocationController;
use App\Http\Controllers\ConferenceController;
use App\Models\SectionAllocation;
use App\Support\AdminAlerts;
use App\Support\Heartbeat;
use Illuminate\Support\Facades\Schedule;

// Encrypted backup of the database and uploads; keeps the newest N (Settings → Data and backups).
Schedule::command('eschool:backup')->dailyAt('01:00')->withoutOverlapping();

// Heartbeats for /health: the scheduler beats every minute and also sends a tiny job through the queue.
Schedule::call(fn () => Heartbeat::scheduler())->everyMinute()->name('heartbeat');

// Student section-choice windows: place everyone left once the deadline passes.
Schedule::call(function () {
    SectionAllocation::where('status', 'open')->where('deadline', '<=', now())->get()
        ->each(fn ($a) => AllocationController::closeWindow($a));
})->everyMinute()->name('close-section-choice')->withoutOverlapping();

// Retention: old messages, routine activity-log rows, read notifications, expired visitor passes (Settings → Data and backups).
Schedule::command('eschool:prune')->dailyAt('02:00')->withoutOverlapping();

// Scheduled announcements: notify recipients once "Publish at" passes.
Schedule::command('eschool:announcements-publish')->everyMinute()->withoutOverlapping();

// Database health: row counts, sizes and missing indexes for Settings → Database health.
Schedule::command('eschool:db-health')->dailyAt('03:00')->withoutOverlapping();

// Superadmin daily summary of the alerts set to "Once a day" (Section 1.8).
Schedule::call(fn () => AdminAlerts::sendDigest())->dailyAt('07:00')->name('admin-digest');

// Trash: delete for good what has been in the trash longer than the retention period (Settings default 30 days).
Schedule::command('eschool:trash-purge')->dailyAt('02:30')->withoutOverlapping();

// Early-warning digest for advisers and guidance (weekly on Mondays, or daily per Settings).
Schedule::command('eschool:early-warning')->dailyAt('06:00')->withoutOverlapping();

// Parent-teacher conferences: remind both sides about bookings in the next 24 hours.
Schedule::call(fn () => ConferenceController::sendReminders())->hourly()->name('conference-reminders')->withoutOverlapping();
