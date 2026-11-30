<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Announcement extends Model
{
    public function readers()
    {
        return $this->belongsToMany(User::class, 'announcement_reads')->withPivot('read_at');
    }

    /** Announcements this user can see but hasn't marked as read. */
    public static function unreadCount(User $u): int
    {
        return static::visibleTo($u)->whereDoesntHave('readers', fn ($q) => $q->where('users.id', $u->id))->count();
    }

    use Auditable;

    protected $guarded = ['id'];

    protected $casts = ['published_at' => 'datetime', 'is_pinned' => 'boolean', 'event_at' => 'datetime', 'expires_at' => 'datetime', 'notified_at' => 'datetime', 'notify_email' => 'boolean'];

    public const AUDIENCES = ['all' => 'Everyone', 'staff' => 'All staff', 'teachers' => 'Teachers', 'students' => 'Students', 'parents' => 'Parents'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isScheduled(): bool
    {
        return $this->published_at !== null && $this->published_at->isFuture();
    }

    /** Office listing filter: active, scheduled (not yet published) or expired. */
    public function scopeStatus($q, ?string $status)
    {
        return match ($status) {
            'active' => $q->where('published_at', '<=', now())->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now())),
            'scheduled' => $q->where('published_at', '>', now()),
            'expired' => $q->whereNotNull('expires_at')->where('expires_at', '<=', now()),
            default => $q,
        };
    }

    /** Announcements this user may see (published, not expired). */
    public function scopeVisibleTo($q, User $user)
    {
        $aud = ['all'];
        if ($user->isStaff()) {
            $aud[] = 'staff';
        }
        if ($user->role === 'teacher') {
            $aud[] = 'teachers';
        }
        if ($user->role === 'student') {
            $aud[] = 'students';
        }
        if ($user->role === 'parent') {
            $aud[] = 'parents';
        }
        $q->whereNotNull('published_at')->where('published_at', '<=', now())->whereIn('audience', $aud)
            ->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()));
        if (! $user->isStaff()) {
            $sections = $user->visibleSectionIds();
            $q->where(fn ($w) => $w->whereNull('section_id')->orWhereIn('section_id', $sections));
        }

        return $q;
    }
}
