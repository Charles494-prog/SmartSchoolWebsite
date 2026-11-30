<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\RoomBooking;
use App\Services\RoomBookings;
use App\Support\Role;
use Carbon\Carbon;
use Illuminate\Http\Request;

/** Reserve a room (AVR, library, gym, classroom) for a date and time. Staff request; admin, registrar or principal approve. */
class RoomBookingController extends Controller
{
    public const APPROVERS = [Role::ADMIN, Role::REGISTRAR, Role::PRINCIPAL];

    public function index(Request $request)
    {
        $u = $request->user();
        $date = rescue(fn () => Carbon::parse((string) $request->query('date', today()->toDateString()))->toDateString(), today()->toDateString(), false);
        $rooms = Room::where('is_active', true)->orderBy('name')->get();
        $day = RoomBooking::whereDate('date', $date)->whereIn('status', ['pending', 'approved'])->with('user')->orderBy('starts_at')->get()->groupBy('room_id');
        $approver = $u->hasRole(...self::APPROVERS);

        return view('rooms.bookings', [
            'date' => Carbon::parse($date), 'rooms' => $rooms, 'day' => $day, 'approver' => $approver,
            'mine' => RoomBooking::where('user_id', $u->id)->with('room')->latest('date')->paginate(10, ['*'], 'mine')->withQueryString(),
            'queue' => $approver ? RoomBooking::where('status', 'pending')->whereDate('date', '>=', today())->with('room', 'user')->orderBy('date')->orderBy('starts_at')->get() : collect(),
        ]);
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'room_id' => 'required|integer|exists:rooms,id',
            'date' => 'required|date|after_or_equal:today|before:'.today()->addYear()->toDateString(),
            'starts_at' => 'required|date_format:H:i',
            'ends_at' => 'required|date_format:H:i|after:starts_at',
            'purpose' => 'required|string|max:200',
            'attendees' => 'nullable|integer|min:1|max:2000',
        ], ['date.after_or_equal' => 'Pick today or a later date.', 'ends_at.after' => 'The end time must be after the start time.']);
        $room = Room::where('is_active', true)->findOrFail($d['room_id']);
        RoomBookings::request($room, $request->user(), $d);

        return redirect()->route('rooms.bookings', ['date' => $d['date']])->with('ok', 'Request sent. You will get a notice once it is approved.');
    }

    public function decide(Request $request, RoomBooking $booking)
    {
        $d = $request->validate(['status' => 'required|in:approved,rejected', 'note' => 'nullable|string|max:500']);
        RoomBookings::decide($booking, $d['status'], $d['note'] ?? null, $request->user());

        return back()->with('ok', $d['status'] === 'approved' ? 'Approved.' : 'Marked not approved.');
    }

    public function cancel(Request $request, RoomBooking $booking)
    {
        $u = $request->user();
        abort_unless($booking->user_id === $u->id || $u->hasRole(...self::APPROVERS), 403);
        abort_unless(in_array($booking->status, ['pending', 'approved'], true) && $booking->date->gte(today()), 409, 'This reservation can no longer be cancelled.');
        $booking->update(['status' => 'cancelled']);

        return back()->with('ok', 'Reservation cancelled.');
    }
}
