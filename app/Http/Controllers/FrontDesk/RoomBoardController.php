<?php

namespace App\Http\Controllers\FrontDesk;

use App\Enums\RoomStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\RoomType;
use Illuminate\Http\Request;
use Inertia\Inertia;

class RoomBoardController extends Controller
{
    public function index(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $rooms = Room::with([
            'roomType',
            'reservations' => function ($query) {
                $query->whereIn('status', ['checked_in', 'confirmed'])
                      ->latest()
                      ->with('guest');
            }
        ])
        ->orderBy('floor')
        ->orderBy('room_number')
        ->get();

        // Flag any occupied rooms whose checked-in guest is Due Out Today or Overdue (past 12:00 PM Africa/Lagos)
        $nowLagos = \Carbon\Carbon::now('Africa/Lagos');
        $todayCarbon = $nowLagos->copy()->startOfDay();
        $todayStr = $nowLagos->toDateString();
        $overdueCheckouts = [];
        $dueOutTodayCount = 0;

        foreach ($rooms as $room) {
            $activeRes = $room->reservations->firstWhere('status', \App\Enums\ReservationStatusEnum::CheckedIn);
            $isOverdue = $activeRes ? $activeRes->isOverdueCheckout($nowLagos) : false;
            $depStr = $activeRes && $activeRes->departure_date
                ? \Carbon\Carbon::parse($activeRes->departure_date)->toDateString()
                : null;
            $isDueToday = ! $isOverdue && $activeRes && $depStr === $todayStr;

            $room->setAttribute('is_overdue_checkout', $isOverdue);
            $room->setAttribute('is_due_out_today', $isDueToday);

            if ($isDueToday) {
                $dueOutTodayCount++;
            }

            if ($isOverdue && $activeRes) {
                $depDate = \Carbon\Carbon::parse($activeRes->departure_date)->startOfDay();
                $overdueCheckouts[] = [
                    'reservation_id' => $activeRes->id,
                    'reservation_number' => $activeRes->reservation_number,
                    'room_number' => $room->room_number,
                    'guest_name' => $activeRes->guest?->full_name ?? 'Guest',
                    'departure_date' => $depDate->toDateString(),
                    'days_overdue' => max(0, (int) $depDate->diffInDays($todayCarbon, false)),
                ];
            }
        }

        // Calculate counts
        $stats = [
            'total' => $rooms->count(),
            'available' => $rooms->where('status', RoomStatusEnum::Available)->count(),
            'occupied' => $rooms->where('status', RoomStatusEnum::Occupied)->count(),
            'dirty' => $rooms->where('status', RoomStatusEnum::Dirty)->count(),
            'cleaning' => $rooms->where('status', RoomStatusEnum::Cleaning)->count(),
            'maintenance' => $rooms->where('status', RoomStatusEnum::Maintenance)->count(),
            'out_of_service' => $rooms->where('status', RoomStatusEnum::OutOfService)->count(),
            'overdue' => count($overdueCheckouts),
            'due_out_today' => $dueOutTodayCount,
        ];

        $floors = $rooms->pluck('floor')->unique()->values()->all();
        $roomTypes = RoomType::where('is_active', true)->get();

        return Inertia::render('FrontDesk/RoomBoard', [
            'rooms' => $rooms,
            'stats' => $stats,
            'overdueCheckouts' => $overdueCheckouts,
            'floors' => $floors,
            'roomTypes' => $roomTypes,
            'statuses' => array_map(fn($s) => $s->value, RoomStatusEnum::cases()),
        ]);
    }

    public function updateStatus(Request $request, Room $room)
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', array_map(fn($s) => $s->value, RoomStatusEnum::cases()))],
            'notes' => ['nullable', 'string'],
        ]);

        $canOverride = $request->user()?->hasPermission('rooms.override_status') ?? false;
        $restrictedTargets = [
            RoomStatusEnum::Occupied->value,
            RoomStatusEnum::OutOfService->value,
        ];

        if (! $canOverride) {
            if ($room->status === RoomStatusEnum::Occupied) {
                $msg = 'Occupied rooms can only be released via Guest Check-Out (requires Override Room Status permission).';
                return $request->expectsJson()
                    ? response()->json(['error' => $msg], 403)
                    : back()->with('error', $msg);
            }

            if (in_array($validated['status'], $restrictedTargets, true)) {
                $msg = 'You do not have permission to manually set Occupied or Out of Service status.';
                return $request->expectsJson()
                    ? response()->json(['error' => $msg], 403)
                    : back()->with('error', $msg);
            }
        }

        $oldStatus = $room->status->value;
        $oldNotes = $room->notes;
        $room->update($validated);

        if (function_exists('log_new')) {
            $changes = build_change_diff(
                [
                    'Status' => strtoupper(str_replace('_', ' ', $oldStatus)),
                    'Notes' => $oldNotes,
                ],
                [
                    'Status' => strtoupper(str_replace('_', ' ', $room->status->value)),
                    'Notes' => $room->notes,
                ]
            );
            log_new("Updated Room {$room->room_number} status from {$oldStatus} to {$room->status->value}", $changes);
        }

        return back()->with('message', "Room {$room->room_number} status changed to {$room->status->value}.");
    }
}
