<?php

use App\Actions\Booking\CheckInGuestAction;
use App\Actions\Booking\CheckOutGuestAction;
use App\Actions\Booking\CreateReservationAction;
use App\Enums\ReservationStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\HotelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(HotelSeeder::class);
});

test('creates reservation and prevents overlapping booking for same room', function () {
    $hotel = Hotel::first();
    $admin = User::first();
    $roomType = RoomType::first();
    $room = Room::where('room_type_id', $roomType->id)->first();

    $this->actingAs($admin);

    $createAction = new CreateReservationAction();

    // 1. Create first reservation: Days 1 to 3
    $res1 = $createAction->execute([
        'room_type_id' => $roomType->id,
        'room_id' => $room->id,
        'guest_first_name' => 'Test',
        'guest_last_name' => 'Guest',
        'guest_phone' => '+2348000000001',
        'arrival_date' => Carbon::today()->toDateString(),
        'departure_date' => Carbon::today()->addDays(3)->toDateString(),
        'adults' => 1,
        'children' => 0,
    ], $hotel);

    expect($res1)->toBeInstanceOf(Reservation::class);
    expect($res1->status)->toBe(ReservationStatusEnum::Confirmed);

    // 2. Attempt overlapping booking for same room: Days 2 to 4 (Overlap!)
    expect(function () use ($createAction, $roomType, $room, $hotel) {
        $createAction->execute([
            'room_type_id' => $roomType->id,
            'room_id' => $room->id,
            'guest_first_name' => 'Another',
            'guest_last_name' => 'Guest',
            'guest_phone' => '+2348000000002',
            'arrival_date' => Carbon::today()->addDays(1)->toDateString(),
            'departure_date' => Carbon::today()->addDays(4)->toDateString(),
        ], $hotel);
    })->toThrow(ValidationException::class);
});

test('check-in flips room to occupied and checkout flips room to dirty', function () {
    $hotel = Hotel::first();
    $admin = User::first();
    $roomType = RoomType::first();
    $room = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '999',
        'floor' => '9',
        'status' => RoomStatusEnum::Available->value,
    ]);

    $guest = Guest::create([
        'hotel_id' => $hotel->id,
        'first_name' => 'Lifecycle',
        'last_name' => 'Guest',
        'phone' => '+2348199999999',
    ]);

    $this->actingAs($admin);

    $reservation = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'room_type_id' => $roomType->id,
        'room_id' => $room->id,
        'reservation_number' => 'TEST-RES-999',
        'status' => ReservationStatusEnum::Confirmed->value,
        'arrival_date' => Carbon::today()->toDateString(),
        'departure_date' => Carbon::tomorrow()->toDateString(),
        'rate_applied' => 35000.00,
        'created_by' => $admin->id,
    ]);

    // Check In
    $checkInAction = new CheckInGuestAction();
    $checkInAction->execute($reservation);

    expect($room->fresh()->status)->toBe(RoomStatusEnum::Occupied);
    expect($reservation->fresh()->status)->toBe(ReservationStatusEnum::CheckedIn);

    // Check Out
    $checkOutAction = new CheckOutGuestAction();
    $checkOutAction->execute($reservation);

    expect($room->fresh()->status)->toBe(RoomStatusEnum::Dirty);
    expect($reservation->fresh()->status)->toBe(ReservationStatusEnum::CheckedOut);
});
