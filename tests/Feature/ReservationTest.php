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

test('front desk can create and immediately check in a reservation when a specific room is assigned', function () {
    $hotel = Hotel::first();
    $admin = User::first();
    $roomType = RoomType::first();
    $room = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '888',
        'floor' => '8',
        'status' => RoomStatusEnum::Available->value,
    ]);

    // 1. check_in_now without room_id is rejected
    $this->actingAs($admin)
        ->post(route('frontdesk.reservations.store'), [
            'room_type_id' => $roomType->id,
            'room_id' => null,
            'guest_first_name' => 'Walkin',
            'guest_last_name' => 'NoRoom',
            'guest_phone' => '+2348012345670',
            'arrival_date' => Carbon::today()->toDateString(),
            'departure_date' => Carbon::tomorrow()->toDateString(),
            'check_in_now' => true,
        ])
        ->assertSessionHasErrors('room_id');

    // 2. check_in_now with specific room_id creates AND checks in immediately
    $this->actingAs($admin)
        ->post(route('frontdesk.reservations.store'), [
            'room_type_id' => $roomType->id,
            'room_id' => $room->id,
            'guest_first_name' => 'Walkin',
            'guest_last_name' => 'Instant',
            'guest_phone' => '+2348012345671',
            'arrival_date' => Carbon::today()->toDateString(),
            'departure_date' => Carbon::tomorrow()->toDateString(),
            'check_in_now' => true,
        ])
        ->assertRedirect();

    $res = Reservation::where('room_id', $room->id)->latest('id')->firstOrFail();
    expect($res->status)->toBe(ReservationStatusEnum::CheckedIn);
    expect($res->actual_check_in_at)->not->toBeNull();
    expect($room->fresh()->status)->toBe(RoomStatusEnum::Occupied);
});

test('require_front_desk_deposit feature enforces full stay deposit and records payment on folio', function () {
    $hotel = Hotel::first();
    $admin = User::first();
    $roomType = RoomType::first();

    // Enable Require Deposit on Front Desk Booking for this branch
    $hotel->setFeature(\App\Enums\HotelFeatureEnum::RequireFrontDeskDeposit, true);

    $arrival = Carbon::today()->toDateString();
    $departure = Carbon::today()->addDays(2)->toDateString(); // 2 nights
    $rate = 40000;
    $expectedStayCost = 80000;

    // 1. Partial or zero deposit is rejected
    $this->actingAs($admin)
        ->post(route('frontdesk.reservations.store'), [
            'room_type_id' => $roomType->id,
            'guest_first_name' => 'Deposit',
            'guest_last_name' => 'Blocked',
            'guest_phone' => '+2348011122233',
            'arrival_date' => $arrival,
            'departure_date' => $departure,
            'rate_applied' => $rate,
            'deposit_paid' => 20000,
            'payment_method' => 'cash',
        ])
        ->assertSessionHasErrors('deposit_paid');

    // 2. Full calculated stay deposit succeeds and posts payment on the Folio
    $this->actingAs($admin)
        ->post(route('frontdesk.reservations.store'), [
            'room_type_id' => $roomType->id,
            'guest_first_name' => 'Deposit',
            'guest_last_name' => 'Paid',
            'guest_phone' => '+2348011122244',
            'arrival_date' => $arrival,
            'departure_date' => $departure,
            'rate_applied' => $rate,
            'deposit_paid' => $expectedStayCost,
            'payment_method' => 'card_terminal',
            'payment_reference' => 'POS-DEP-001',
        ])
        ->assertRedirect();

    $res = Reservation::with('folio.payments')
        ->whereHas('guest', fn ($q) => $q->where('phone', '+2348011122244'))
        ->latest('id')
        ->firstOrFail();

    expect($res->folio)->not->toBeNull();
    expect((float) $res->folio->totalPayments())->toBe(80000.0);
    expect($res->folio->payments->first()->reference)->toBe('POS-DEP-001');
});

test('blocks unpaid checkout for front desk, allows manager or super admin override with reason, and auto-closes settled folios', function () {
    (new \Database\Seeders\RolePermissionSeeder())->run();
    $hotel = Hotel::first();
    $roomType = RoomType::first();

    $room1 = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '701',
        'floor' => '7',
        'status' => RoomStatusEnum::Occupied->value,
    ]);

    $room2 = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '702',
        'floor' => '7',
        'status' => RoomStatusEnum::Occupied->value,
    ]);

    $guest = Guest::create([
        'hotel_id' => $hotel->id,
        'first_name' => 'Checkout',
        'last_name' => 'Guard',
        'phone' => '+2348055566677',
    ]);

    $frontDesk = User::factory()->create([
        'role' => 'front desk',
        'is_super_admin' => false,
        'current_hotel_id' => $hotel->id,
        'status' => 'active',
    ]);

    $manager = User::factory()->create([
        'role' => 'hotel manager',
        'is_super_admin' => false,
        'current_hotel_id' => $hotel->id,
        'status' => 'active',
    ]);

    // Unpaid checked-in reservation
    $unpaidRes = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'room_type_id' => $roomType->id,
        'room_id' => $room1->id,
        'reservation_number' => 'RES-UNPAID-701',
        'status' => ReservationStatusEnum::CheckedIn->value,
        'arrival_date' => Carbon::yesterday()->toDateString(),
        'departure_date' => Carbon::today()->toDateString(),
        'rate_applied' => 50000,
    ]);

    $unpaidFolio = \App\Models\Folio::create([
        'hotel_id' => $hotel->id,
        'reservation_id' => $unpaidRes->id,
        'guest_id' => $guest->id,
        'folio_number' => 'FOL-UNPAID-701',
        'status' => \App\Enums\FolioStatusEnum::Open->value,
        'opened_at' => Carbon::yesterday(),
    ]);

    \App\Models\FolioItem::create([
        'folio_id' => $unpaidFolio->id,
        'source_type' => \App\Enums\FolioItemSourceEnum::RoomCharge->value,
        'description' => 'Room Charge',
        'quantity' => 1,
        'unit_price' => 50000,
        'amount' => 50000,
        'is_void' => false,
    ]);

    // 1. Front Desk is blocked even if sending allow_unpaid = true
    $this->actingAs($frontDesk)
        ->post(route('frontdesk.reservations.checkout', $unpaidRes->id), [
            'allow_unpaid' => true,
            'override_reason' => 'Trying to override',
        ])
        ->assertSessionHasErrors('folio');

    expect($unpaidRes->fresh()->status)->toBe(ReservationStatusEnum::CheckedIn);

    // 2. Manager is blocked without override reason, then succeeds WITH reason
    $this->actingAs($manager)
        ->post(route('frontdesk.reservations.checkout', $unpaidRes->id), [
            'allow_unpaid' => true,
            'override_reason' => '',
        ])
        ->assertSessionHasErrors('override_reason');

    $this->actingAs($manager)
        ->post(route('frontdesk.reservations.checkout', $unpaidRes->id), [
            'allow_unpaid' => true,
            'override_reason' => 'Corporate credit account approved',
        ])
        ->assertRedirect();

    expect($unpaidRes->fresh()->status)->toBe(ReservationStatusEnum::CheckedOut);
    expect($unpaidFolio->fresh()->status)->toBe(\App\Enums\FolioStatusEnum::Open); // stays open until company pays

    // 3. Settled reservation checks out cleanly for Front Desk and auto-closes the folio
    $settledRes = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'room_type_id' => $roomType->id,
        'room_id' => $room2->id,
        'reservation_number' => 'RES-SETTLED-702',
        'status' => ReservationStatusEnum::CheckedIn->value,
        'arrival_date' => Carbon::yesterday()->toDateString(),
        'departure_date' => Carbon::today()->toDateString(),
        'rate_applied' => 50000,
    ]);

    $settledFolio = \App\Models\Folio::create([
        'hotel_id' => $hotel->id,
        'reservation_id' => $settledRes->id,
        'guest_id' => $guest->id,
        'folio_number' => 'FOL-SETTLED-702',
        'status' => \App\Enums\FolioStatusEnum::Open->value,
        'opened_at' => Carbon::yesterday(),
    ]);

    \App\Models\FolioItem::create([
        'folio_id' => $settledFolio->id,
        'source_type' => \App\Enums\FolioItemSourceEnum::RoomCharge->value,
        'description' => 'Room Charge',
        'quantity' => 1,
        'unit_price' => 50000,
        'amount' => 50000,
        'is_void' => false,
    ]);

    \App\Models\Payment::create([
        'hotel_id' => $hotel->id,
        'folio_id' => $settledFolio->id,
        'payment_number' => 'PMT-SETTLED-702',
        'method' => \App\Enums\PaymentMethodEnum::Cash->value,
        'amount' => 50000,
        'received_by' => $frontDesk->id,
        'received_at' => Carbon::now(),
    ]);

    $this->actingAs($frontDesk)
        ->post(route('frontdesk.reservations.checkout', $settledRes->id))
        ->assertRedirect();

    expect($settledRes->fresh()->status)->toBe(ReservationStatusEnum::CheckedOut);
    expect($settledFolio->fresh()->status)->toBe(\App\Enums\FolioStatusEnum::Closed);
});

test('blocks checking in a reservation before its scheduled arrival date', function () {
    $hotel = Hotel::first();
    $admin = User::first();
    $roomType = RoomType::first();
    $room = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '605',
        'floor' => '6',
        'status' => RoomStatusEnum::Available->value,
    ]);

    $guest = Guest::create([
        'hotel_id' => $hotel->id,
        'first_name' => 'Future',
        'last_name' => 'Guest',
        'phone' => '+2348066677788',
    ]);

    $futureRes = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'room_type_id' => $roomType->id,
        'room_id' => $room->id,
        'reservation_number' => 'RES-NEXTWEEK-605',
        'status' => ReservationStatusEnum::Confirmed->value,
        'arrival_date' => Carbon::now('Africa/Lagos')->addDays(7)->toDateString(),
        'departure_date' => Carbon::now('Africa/Lagos')->addDays(9)->toDateString(),
        'rate_applied' => 45000,
    ]);

    $this->actingAs($admin)
        ->post(route('frontdesk.reservations.checkin', $futureRes->id), [
            'room_id' => $room->id,
        ])
        ->assertSessionHasErrors('arrival_date');

    expect($futureRes->fresh()->status)->toBe(ReservationStatusEnum::Confirmed);
    expect($room->fresh()->status)->toBe(RoomStatusEnum::Available);
});

test('blocks front desk from checking out overdue reservations unless extended and paid or overridden by manager', function () {
    $hotel = Hotel::first();
    $hotel->update(['check_out_time' => '12:00']);
    $roomType = RoomType::first();

    $frontDesk = User::factory()->create([
        'role' => 'front desk',
        'current_hotel_id' => $hotel->id,
    ]);
    $manager = User::factory()->create([
        'role' => 'hotel manager',
        'current_hotel_id' => $hotel->id,
    ]);

    $room1 = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '801',
        'floor' => '8',
        'status' => RoomStatusEnum::Occupied->value,
    ]);
    $room2 = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '802',
        'floor' => '8',
        'status' => RoomStatusEnum::Occupied->value,
    ]);

    $guest = Guest::create([
        'hotel_id' => $hotel->id,
        'first_name' => 'Overdue',
        'last_name' => 'Guest',
        'phone' => '+2348077788899',
    ]);

    $yesterday = Carbon::today('Africa/Lagos')->subDay();
    $twoDaysAgo = Carbon::today('Africa/Lagos')->subDays(2);

    // Reservation 1: Due yesterday (1 day overdue), already settled for original stay
    $res1 = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'room_type_id' => $roomType->id,
        'room_id' => $room1->id,
        'reservation_number' => 'RES-OVERDUE-801',
        'status' => ReservationStatusEnum::CheckedIn->value,
        'arrival_date' => $twoDaysAgo->toDateString(),
        'departure_date' => $yesterday->toDateString(),
        'rate_applied' => 40000,
    ]);

    $folio1 = \App\Models\Folio::create([
        'hotel_id' => $hotel->id,
        'reservation_id' => $res1->id,
        'guest_id' => $guest->id,
        'folio_number' => 'FOL-OVERDUE-801',
        'status' => \App\Enums\FolioStatusEnum::Open->value,
        'opened_at' => $twoDaysAgo,
    ]);

    // 1. Front Desk is blocked from checking out overdue stay (even if they try passing allow_overdue)
    $this->actingAs($frontDesk)
        ->post(route('frontdesk.reservations.checkout', $res1->id), [
            'allow_overdue' => true,
            'override_reason' => 'Trying to bypass',
        ])
        ->assertSessionHasErrors('checkout');

    expect($res1->fresh()->status)->toBe(ReservationStatusEnum::CheckedIn);

    // 2. Front Desk extends stay to today and pays the extra night -> checkout succeeds cleanly
    $todayStr = Carbon::today('Africa/Lagos')->toDateString();
    $this->actingAs($frontDesk)
        ->post(route('frontdesk.reservations.extend', $res1->id), [
            'new_departure_date' => $todayStr,
            'reason' => 'Stayed 1 extra night',
        ])
        ->assertRedirect();

    $newBalance = (float) $folio1->fresh()->balance();
    expect($newBalance)->toBeGreaterThan(0);

    \App\Models\Payment::create([
        'hotel_id' => $hotel->id,
        'folio_id' => $folio1->id,
        'payment_number' => 'PMT-OVERDUE-801',
        'method' => \App\Enums\PaymentMethodEnum::Cash->value,
        'amount' => $newBalance,
        'received_by' => $frontDesk->id,
        'received_at' => Carbon::now(),
    ]);

    $this->actingAs($frontDesk)
        ->post(route('frontdesk.reservations.checkout', $res1->id))
        ->assertRedirect();

    expect($res1->fresh()->status)->toBe(ReservationStatusEnum::CheckedOut);
    expect($folio1->fresh()->status)->toBe(\App\Enums\FolioStatusEnum::Closed);

    // 3. Manager can override an overdue checkout with a mandatory reason
    $res2 = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'room_type_id' => $roomType->id,
        'room_id' => $room2->id,
        'reservation_number' => 'RES-OVERDUE-802',
        'status' => ReservationStatusEnum::CheckedIn->value,
        'arrival_date' => $twoDaysAgo->toDateString(),
        'departure_date' => $yesterday->toDateString(),
        'rate_applied' => 40000,
    ]);

    \App\Models\Folio::create([
        'hotel_id' => $hotel->id,
        'reservation_id' => $res2->id,
        'guest_id' => $guest->id,
        'folio_number' => 'FOL-OVERDUE-802',
        'status' => \App\Enums\FolioStatusEnum::Open->value,
        'opened_at' => $twoDaysAgo,
    ]);

    // Missing reason -> blocked
    $this->actingAs($manager)
        ->post(route('frontdesk.reservations.checkout', $res2->id), [
            'allow_overdue' => true,
        ])
        ->assertSessionHasErrors('override_reason');

    // With reason -> succeeds and logs override
    $this->actingAs($manager)
        ->post(route('frontdesk.reservations.checkout', $res2->id), [
            'allow_overdue' => true,
            'override_reason' => 'VIP complimentary late departure',
        ])
        ->assertRedirect();

    expect($res2->fresh()->status)->toBe(ReservationStatusEnum::CheckedOut);
    expect($res2->statusHistory()->latest('id')->first()->note)->toContain('MANAGER OVERRIDE');
});

test('supports split deposit payments across cash, bank transfer, and POS card during front desk reservation', function () {
    $hotel = Hotel::first();
    $hotel->setFeature(\App\Enums\HotelFeatureEnum::RequireFrontDeskDeposit, true);
    $roomType = RoomType::first();
    $roomType->update(['base_rate' => 45000]);

    $receptionist = User::factory()->create([
        'role' => 'front desk',
        'current_hotel_id' => $hotel->id,
        'name' => 'Split Desk Staff',
    ]);

    $today = Carbon::today('Africa/Lagos')->toDateString();
    $tomorrow = Carbon::tomorrow('Africa/Lagos')->toDateString();

    // 1. Short split total (₦15k + ₦15k = ₦30k < ₦45k) -> blocked
    $this->actingAs($receptionist)
        ->post(route('frontdesk.reservations.store'), [
            'guest_first_name' => 'Chidi',
            'guest_last_name' => 'Okafor',
            'guest_phone' => '+2348091112222',
            'room_type_id' => $roomType->id,
            'arrival_date' => $today,
            'departure_date' => $tomorrow,
            'rate_applied' => 45000,
            'payments' => [
                ['method' => 'cash', 'amount' => 15000],
                ['method' => 'bank_transfer', 'amount' => 15000],
            ],
        ])
        ->assertSessionHasErrors('deposit_paid');

    // 2. Full 3-way split (including equal ₦20k Cash + ₦20k Transfer + ₦5k POS = ₦45k) -> succeeds with 3 distinct payments
    $this->actingAs($receptionist)
        ->post(route('frontdesk.reservations.store'), [
            'guest_first_name' => 'Chidi',
            'guest_last_name' => 'Okafor',
            'guest_phone' => '+2348091112222',
            'room_type_id' => $roomType->id,
            'arrival_date' => $today,
            'departure_date' => $tomorrow,
            'rate_applied' => 45000,
            'payments' => [
                ['method' => 'cash', 'amount' => 20000],
                ['method' => 'bank_transfer', 'amount' => 20000, 'bank_name' => 'GTBank', 'reference' => 'GTB-SPLIT-1'],
                ['method' => 'card_terminal', 'amount' => 5000, 'reference' => 'POS-SPLIT-2'],
            ],
        ])
        ->assertRedirect();

    $reservation = Reservation::whereHas('guest', fn ($q) => $q->where('phone', '+2348091112222'))->latest('id')->first();
    expect($reservation)->not->toBeNull();
    expect((float) $reservation->deposit_required)->toBe(45000.0);

    $payments = $reservation->folio->payments()->orderBy('id')->get();
    expect($payments)->toHaveCount(3);
    expect($payments->pluck('method')->map->value->all())->toBe(['cash', 'bank_transfer', 'card_terminal']);
    expect($payments->pluck('amount')->map(fn ($a) => (float) $a)->all())->toBe([20000.0, 20000.0, 5000.0]);
    expect($payments[1]->bank_name)->toBe('GTBank');
    expect($payments[1]->reference)->toBe('GTB-SPLIT-1');
    expect($payments[2]->reference)->toBe('POS-SPLIT-2');
    expect($payments->every(fn ($p) => (int) $p->received_by === (int) $receptionist->id))->toBeTrue();
});
