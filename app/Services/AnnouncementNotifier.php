<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\User;
use App\Notifications\GeneralNotice;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** Sends the in-app notice (and optional email) for an announcement exactly once, when it is live. */
class AnnouncementNotifier
{
    /** Returns the number of recipients, or 0 if not live yet / already notified. */
    public static function send(Announcement $a): int
    {
        if ($a->published_at === null || $a->published_at->isFuture() || $a->isExpired()) {
            return 0;
        }
        // Atomic claim: only one caller (request or scheduler) wins.
        $claimed = Announcement::whereKey($a->id)->whereNull('notified_at')->update(['notified_at' => now()]);
        if ($claimed === 0) {
            return 0;
        }
        $a->refresh();
        $recipients = User::where('is_active', true)->where('id', '!=', $a->author_id)->get()
            ->filter(fn ($r) => Announcement::whereKey($a->id)->visibleTo($r)->exists());
        Notification::send($recipients, new GeneralNotice($a->title, Str::limit($a->body, 200), '/announcements', (bool) $a->notify_email));

        return $recipients->count();
    }

    /** Notify every scheduled post whose publish time has passed. */
    public static function publishDue(): int
    {
        $n = 0;
        Announcement::whereNull('notified_at')->where('published_at', '<=', now())
            ->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderBy('id')->each(function (Announcement $a) use (&$n) {
                self::send($a);
                $n++;
            });

        return $n;
    }
}
