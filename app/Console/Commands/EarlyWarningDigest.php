<?php

namespace App\Console\Commands;

use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\GeneralNotice;
use App\Services\EarlyWarning;
use App\Support\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class EarlyWarningDigest extends Command
{
    protected $signature = 'eschool:early-warning {--force : Send even if today is not the scheduled day}';

    protected $description = 'Send advisers and guidance a digest of students with rising absences, falling grades or missing work.';

    public function handle(EarlyWarning $ew): int
    {
        if (! $this->option('force') && Setting::get('ew_frequency') !== 'daily' && ! now()->isMonday()) {
            $this->info('Not the digest day.');

            return self::SUCCESS;
        }
        $mail = Setting::get('ew_email') === '1';
        $url = route('early-warning.index', absolute: false);
        $sent = 0;

        $sy = SchoolYear::current();
        $adviserIds = $sy ? Section::where('school_year_id', $sy->id)->whereNotNull('adviser_id')->distinct()->pluck('adviser_id') : collect();
        foreach (User::whereIn('id', $adviserIds)->where('is_active', true)->get() as $adviser) {
            $flags = $ew->flags($adviser);
            if ($flags->isNotEmpty()) {
                $adviser->notify(new GeneralNotice('Early warning: '.$flags->count().' '.Str::plural('student', $flags->count()).' need attention', $this->summary($flags), $url, $mail));
                $sent++;
            }
        }

        $all = $ew->flags();
        if ($all->isNotEmpty()) {
            foreach (User::where('role', Role::GUIDANCE)->where('is_active', true)->get() as $g) {
                $g->notify(new GeneralNotice('Early warning: '.$all->count().' '.Str::plural('student', $all->count()).' need attention', $this->summary($all), $url, $mail));
                $sent++;
            }
        }
        Log::info('early_warning.digest', ['flagged' => $all->count(), 'recipients' => $sent]);
        $this->info("{$all->count()} student(s) flagged; {$sent} digest(s) sent.");

        return self::SUCCESS;
    }

    private function summary($flags): string
    {
        $lines = $flags->take(10)->map(fn ($f) => ($f['enrollment']->student?->full_name ?? 'Student').' ('.$f['enrollment']->section?->name.'): '.implode('; ', $f['reasons']))->implode("\n");

        return $lines.($flags->count() > 10 ? "\n…and ".($flags->count() - 10).' more.' : '');
    }
}
