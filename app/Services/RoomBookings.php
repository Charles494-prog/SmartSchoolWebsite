<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Room;
use App\Models\RoomBooking;
use App\Models\ScheduleSlot;
use App\Models\SchoolYear;
use App\Models\User;
use App\Notifications\GeneralNotice;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Room reservations. A room can't be reserved over an approved reservation or a class in the timetable.
 * Requests wait for approval; approval re-checks the clash so two requests for the same time can't both win.
 */
class RoomBookings
{
    /** Why this time can't be used, or null when it is free. */
    public static function clash(Room $room, string $date, string $start, string $end, ?int $ignoreId = null): ?string
    {
        $start = substr($start, 0, 5);
        $end = substr($end, 0, 5);
        $other = RoomBooking::where('room_id', $room->id)->whereDate('date', $date)->where('status', 'approved')
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where('starts_at', '<', $end.':00')->where('ends_at', '>', $start.':00')->with('user')->first();
        if ($other) {
            return $room->name.' is already reserved '.ampm(substr($other->starts_at, 0, 5)).'–'.ampm(substr($other->ends_at, 0, 5)).' for "'.$other->purpose.'".';
        }
        $yearId = SchoolYear::current()?->id;
        $class = ScheduleSlot::where('room', $room->name)->where('day_of_week', Carbon::parse($date)->isoWeekday())
            ->where('starts_at', '<', $end.':00')->where('ends_at', '>', $start.':00')
            ->whereHas('classSubject.section', fn ($q) => $q->where('school_year_id', $yearId))
            ->with('classSubject.subject', 'classSubject.section')->first();
        if ($class) {
            return $room->name.' has a class then: '.$class->classSubject->subject->name.' ('.$class->classSubject->section->name.') '.ampm(substr($class->starts_at, 0, 5)).'–'.ampm(substr($class->ends_at, 0, 5)).'.';
        }

        return null;
    }

    public static function request(Room $room, User $by, array $d): RoomBooking
    {
        if ($why = self::clash($room, $d['date'], $d['starts_at'], $d['ends_at'])) {
            throw ValidationException::withMessages(['starts_at' => $why]);
        }
        if (! empty($d['attendees']) && $d['attendees'] > $room->capacity) {
            throw ValidationException::withMessages(['attendees' => $room->name.' only has '.$room->capacity.' seats.']);
        }

        return RoomBooking::create([
            'room_id' => $room->id, 'user_id' => $by->id, 'date' => $d['date'], 'starts_at' => $d['starts_at'], 'ends_at' => $d['ends_at'],
            'purpose' => $d['purpose'], 'attendees' => $d['attendees'] ?? null, 'status' => 'pending',
        ]);
    }

    public static function decide(RoomBooking $b, string $status, ?string $note, User $by): void
    {
        if (! in_array($status, ['approved', 'rejected'], true)) {
            throw ValidationException::withMessages(['status' => 'Choose approve or not approve.']);
        }
        DB::transaction(function () use ($b, $status, $note, $by) {
            // Lock the room's reservations for that day so two approvals can't overlap.
            RoomBooking::where('room_id', $b->room_id)->whereDate('date', $b->date)->lockForUpdate()->get();
            $b->refresh();
            if ($b->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'This request was already decided.']);
            }
            if ($status === 'approved' && ($why = self::clash($b->room, $b->date->toDateString(), $b->starts_at, $b->ends_at, $b->id))) {
                throw ValidationException::withMessages(['status' => $why]);
            }
            $b->update(['status' => $status, 'decision_note' => $note, 'decided_by' => $by->id, 'decided_at' => now()]);
        });
        AuditLog::record('room_booking_'.$status, $b, [], ['note' => $note], $b->room->name.' '.$b->date->format('M j, Y').' – '.$status);
        Notification::send($b->user, new GeneralNotice(
            $status === 'approved' ? 'Room reservation approved' : 'Room reservation not approved',
            $b->room->name.', '.$b->date->format('M j, Y').' '.ampm(substr($b->starts_at, 0, 5)).'–'.ampm(substr($b->ends_at, 0, 5)).($note ? '. Note: '.$note : '.'),
            route('rooms.bookings', [], false),
        ));
    }
}
