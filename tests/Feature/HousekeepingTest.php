<?php

use App\Actions\Booking\CheckInGuestAction;
use App\Actions\Booking\CheckOutGuestAction;
use App\Actions\Housekeeping\AssignHousekeepingTaskAction;
use App\Actions\Housekeeping\CreateHousekeepingTaskAction;
use App\Actions\Housekeeping\UpdateHousekeepingStatusAction;
use App\Actions\Housekeeping\VerifyHousekeepingTaskAction;
use App\Enums\HousekeepingPriorityEnum;
use App\Enums\HousekeepingTaskStatusEnum;
use App\Enums\HousekeepingTaskTypeEnum;
use App\Enums\ReservationStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Models\HousekeepingTask;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\User;
use Database\Seeders\HotelSeeder;
use Database\Seeders\KitchenSeeder;
use Database\Seeders\PosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(HotelSeeder::class);
    $this->seed(PosSeeder::class);
    $this->seed(KitchenSeeder::class);
});

test('checking out a guest auto-creates a high-priority cleaning task and marks room dirty', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $this->actingAs($admin);

    $reservation = Reservation::where('status', ReservationStatusEnum::CheckedIn)->first();
    expect($reservation)->not->toBeNull();
    $room = $reservation->room;
    expect($room)->not->toBeNull();

    // Check out guest
    $action = app(CheckOutGuestAction::class);
    $checkedOutReservation = $action->execute($reservation);

    expect($checkedOutReservation->status)->toBe(ReservationStatusEnum::CheckedOut);
    expect($room->fresh()->status)->toBe(RoomStatusEnum::Dirty);

    // Verify task was automatically created
    $task = HousekeepingTask::where('room_id', $room->id)
        ->where('type', HousekeepingTaskTypeEnum::Cleaning)
        ->latest()
        ->first();

    expect($task)->not->toBeNull();
    expect($task->priority)->toBe(HousekeepingPriorityEnum::High);
    expect($task->status)->toBe(HousekeepingTaskStatusEnum::Pending);
});

test('task lifecycle: assign housekeeper, start cleaning, complete, and supervisor verify returns room to available', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $housekeeper = User::where('email', 'housekeeper@ekograndhotel.com')->first();
    $this->actingAs($admin);

    $room = Room::where('room_number', '101')->first();
    $room->update(['status' => RoomStatusEnum::Dirty->value]);

    // 1. Create cleaning task
    $task = (new CreateHousekeepingTaskAction())->execute(
        room: $room,
        type: HousekeepingTaskTypeEnum::Cleaning,
        priority: HousekeepingPriorityEnum::Normal,
        notes: 'Prepare room for afternoon arrival.'
    );

    expect($task->status)->toBe(HousekeepingTaskStatusEnum::Pending);
    expect($room->fresh()->status)->toBe(RoomStatusEnum::Dirty);

    // 2. Assign task to housekeeper
    (new AssignHousekeepingTaskAction())->execute($task, $housekeeper->id);
    expect($task->fresh()->assigned_to)->toBe($housekeeper->id);

    // 3. Housekeeper starts cleaning (status -> in_progress, room -> cleaning)
    (new UpdateHousekeepingStatusAction())->execute($task, HousekeepingTaskStatusEnum::InProgress);
    expect($task->fresh()->status)->toBe(HousekeepingTaskStatusEnum::InProgress);
    expect($room->fresh()->status)->toBe(RoomStatusEnum::Cleaning);

    // 4. Housekeeper completes cleaning (status -> done)
    (new UpdateHousekeepingStatusAction())->execute($task, HousekeepingTaskStatusEnum::Done);
    expect($task->fresh()->status)->toBe(HousekeepingTaskStatusEnum::Done);
    expect($task->fresh()->completed_at)->not->toBeNull();

    // 5. Supervisor inspects and signs off (status -> verified, room -> available!)
    (new VerifyHousekeepingTaskAction())->execute(
        task: $task,
        verifiedBy: $admin->id,
        notes: 'Room verified. Spotless condition.'
    );

    expect($task->fresh()->status)->toBe(HousekeepingTaskStatusEnum::Verified);
    expect($task->fresh()->verified_by)->toBe($admin->id);
    expect($task->fresh()->verified_at)->not->toBeNull();
    expect($room->fresh()->status)->toBe(RoomStatusEnum::Available);
});

test('maintenance task flips room to maintenance status', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $this->actingAs($admin);

    $room = Room::where('room_number', '105')->first();
    expect($room->status)->toBe(RoomStatusEnum::Available);

    $task = (new CreateHousekeepingTaskAction())->execute(
        room: $room,
        type: HousekeepingTaskTypeEnum::Maintenance,
        priority: HousekeepingPriorityEnum::High,
        notes: 'Air conditioner compressor issue reported.'
    );

    expect($task->type)->toBe(HousekeepingTaskTypeEnum::Maintenance);
    expect($room->fresh()->status)->toBe(RoomStatusEnum::Maintenance);

    // Verify resolving maintenance returns room to available
    (new VerifyHousekeepingTaskAction())->execute($task, $admin->id, 'Compressor replaced and tested.');
    expect($room->fresh()->status)->toBe(RoomStatusEnum::Available);
});

test('housekeeping board and my tasks web endpoints render correctly', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $this->actingAs($admin);

    $boardResponse = $this->get(route('housekeeping.board'));
    $boardResponse->assertStatus(200);

    $myTasksResponse = $this->get(route('housekeeping.myTasks'));
    $myTasksResponse->assertStatus(200);
});
