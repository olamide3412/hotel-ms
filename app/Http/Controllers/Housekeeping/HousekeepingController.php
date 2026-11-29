<?php

namespace App\Http\Controllers\Housekeeping;

use App\Actions\Housekeeping\AssignHousekeepingTaskAction;
use App\Actions\Housekeeping\CreateHousekeepingTaskAction;
use App\Actions\Housekeeping\UpdateHousekeepingStatusAction;
use App\Actions\Housekeeping\VerifyHousekeepingTaskAction;
use App\Enums\HousekeepingPriorityEnum;
use App\Enums\HousekeepingTaskStatusEnum;
use App\Enums\HousekeepingTaskTypeEnum;
use App\Enums\RoomStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\HousekeepingTask;
use App\Models\Room;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class HousekeepingController extends Controller
{
    public function board(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $roomsQuery = Room::where('hotel_id', $hotel->id)
            ->with(['roomType', 'latestHousekeepingTask.assignedTo', 'currentReservation.guest'])
            ->orderBy('floor')
            ->orderBy('room_number');

        if ($request->filled('floor')) {
            $roomsQuery->where('floor', $request->query('floor'));
        }

        if ($request->filled('status')) {
            $roomsQuery->where('status', $request->query('status'));
        }

        $rooms = $roomsQuery->get();

        $activeTasks = HousekeepingTask::where('hotel_id', $hotel->id)
            ->whereIn('status', [
                HousekeepingTaskStatusEnum::Pending->value,
                HousekeepingTaskStatusEnum::InProgress->value,
                HousekeepingTaskStatusEnum::Done->value,
            ])
            ->with(['room.roomType', 'assignedTo'])
            ->latest()
            ->get();

        $recentVerified = HousekeepingTask::where('hotel_id', $hotel->id)
            ->where('status', HousekeepingTaskStatusEnum::Verified->value)
            ->with(['room.roomType', 'assignedTo', 'verifiedBy'])
            ->latest('verified_at')
            ->limit(10)
            ->get();

        $housekeepers = User::where(function ($q) use ($hotel) {
            $q->where('current_hotel_id', $hotel->id)
              ->orWhere('is_super_admin', true);
        })
        ->select('id', 'name', 'role', 'email')
        ->get();

        $allRooms = Room::where('hotel_id', $hotel->id)->get();

        $stats = [
            'total' => $allRooms->count(),
            'available' => $allRooms->where('status', RoomStatusEnum::Available)->count(),
            'occupied' => $allRooms->where('status', RoomStatusEnum::Occupied)->count(),
            'dirty' => $allRooms->where('status', RoomStatusEnum::Dirty)->count(),
            'cleaning' => $allRooms->where('status', RoomStatusEnum::Cleaning)->count(),
            'maintenance' => $allRooms->whereIn('status', [RoomStatusEnum::Maintenance, RoomStatusEnum::OutOfService])->count(),
            'pending_tasks' => $activeTasks->where('status', HousekeepingTaskStatusEnum::Pending)->count(),
            'in_progress_tasks' => $activeTasks->where('status', HousekeepingTaskStatusEnum::InProgress)->count(),
            'awaiting_inspection' => $activeTasks->where('status', HousekeepingTaskStatusEnum::Done)->count(),
        ];

        $floors = Room::where('hotel_id', $hotel->id)->distinct()->orderBy('floor')->pluck('floor');

        return Inertia::render('Housekeeping/Board', [
            'rooms' => $rooms,
            'activeTasks' => $activeTasks,
            'recentVerified' => $recentVerified,
            'housekeepers' => $housekeepers,
            'stats' => $stats,
            'floors' => $floors,
            'filters' => $request->only(['floor', 'status']),
        ]);
    }

    public function myTasks(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();
        $user = auth()->user();

        $tasksQuery = HousekeepingTask::where('hotel_id', $hotel->id)
            ->whereIn('status', [
                HousekeepingTaskStatusEnum::Pending->value,
                HousekeepingTaskStatusEnum::InProgress->value,
                HousekeepingTaskStatusEnum::Done->value,
            ])
            ->with(['room.roomType', 'assignedTo'])
            ->orderByRaw("CASE WHEN priority = 'high' THEN 1 ELSE 2 END")
            ->orderBy('created_at');

        // If user is not super admin/manager and has a role like housekeeper, scope to them
        if (!$request->boolean('show_all') && $user) {
            $tasksQuery->where(function ($q) use ($user) {
                $q->where('assigned_to', $user->id)
                  ->orWhereNull('assigned_to');
            });
        }

        $tasks = $tasksQuery->get();

        $completedToday = HousekeepingTask::where('hotel_id', $hotel->id)
            ->where('assigned_to', $user?->id)
            ->whereDate('completed_at', Carbon::today())
            ->with(['room.roomType'])
            ->latest('completed_at')
            ->get();

        return Inertia::render('Housekeeping/MyTasks', [
            'tasks' => $tasks,
            'completedToday' => $completedToday,
            'currentUser' => $user,
        ]);
    }

    public function store(Request $request, CreateHousekeepingTaskAction $action)
    {
        $validated = $request->validate([
            'room_id' => 'required|exists:rooms,id',
            'type' => 'required|string|in:cleaning,inspection,maintenance',
            'priority' => 'required|string|in:normal,high',
            'notes' => 'nullable|string|max:1000',
            'assigned_to' => 'nullable|exists:users,id',
        ]);

        $room = Room::findOrFail($validated['room_id']);

        $task = $action->execute(
            room: $room,
            type: HousekeepingTaskTypeEnum::from($validated['type']),
            priority: HousekeepingPriorityEnum::from($validated['priority']),
            notes: $validated['notes'] ?? null,
            assignedTo: $validated['assigned_to'] ? (int) $validated['assigned_to'] : null
        );

        return back()->with('success', "Housekeeping task for Room {$room->room_number} created successfully.");
    }

    public function assign(HousekeepingTask $task, Request $request, AssignHousekeepingTaskAction $action)
    {
        $validated = $request->validate([
            'assigned_to' => 'nullable|exists:users,id',
            'start_immediately' => 'nullable|boolean',
        ]);

        $action->execute(
            task: $task,
            userId: $validated['assigned_to'] ? (int) $validated['assigned_to'] : null,
            startImmediately: $validated['start_immediately'] ?? false
        );

        return back()->with('success', 'Task assignment updated successfully.');
    }

    public function updateStatus(HousekeepingTask $task, Request $request, UpdateHousekeepingStatusAction $action)
    {
        $validated = $request->validate([
            'status' => 'required|string|in:pending,in_progress,done',
        ]);

        $action->execute(
            task: $task,
            status: HousekeepingTaskStatusEnum::from($validated['status'])
        );

        return back()->with('success', 'Task status updated.');
    }

    public function verify(HousekeepingTask $task, Request $request, VerifyHousekeepingTaskAction $action)
    {
        $validated = $request->validate([
            'notes' => 'nullable|string|max:500',
        ]);

        $action->execute(
            task: $task,
            verifiedBy: auth()->id(),
            notes: $validated['notes'] ?? null
        );

        return back()->with('success', "Room {$task->room?->room_number} verified and released to Available.");
    }
}
