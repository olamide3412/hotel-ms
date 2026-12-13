<?php

use App\Actions\Booking\CreateReservationAction;
use App\Enums\ReservationSourceEnum;
use App\Enums\ReservationStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\HousekeepingTask;
use App\Models\Log;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function setupHotelWithRooms(): array
{
    (new RolePermissionSeeder())->run();

    $hotel = Hotel::create([
        'name' => 'Grand Test Hotel',
        'slug' => 'grand-test-hotel',
        'is_active' => true,
    ]);

    $deluxeType = RoomType::create([
        'hotel_id' => $hotel->id,
        'name' => 'Deluxe Room',
        'slug' => 'deluxe-room',
        'base_rate' => 50000,
        'max_occupancy' => 2,
        'is_active' => true,
    ]);

    $suiteType = RoomType::create([
        'hotel_id' => $hotel->id,
        'name' => 'Executive Suite',
        'slug' => 'executive-suite',
        'base_rate' => 95000,
        'max_occupancy' => 3,
        'is_active' => true,
    ]);

    $room101 = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $deluxeType->id,
        'room_number' => '101',
        'floor' => '1',
        'status' => RoomStatusEnum::Available->value,
    ]);

    $room102 = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $deluxeType->id,
        'room_number' => '102',
        'floor' => '1',
        'status' => RoomStatusEnum::Available->value,
    ]);

    $room201 = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $suiteType->id,
        'room_number' => '201',
        'floor' => '2',
        'status' => RoomStatusEnum::Available->value,
    ]);

    $frontDeskRole = Role::where('slug', 'front desk')->firstOrFail();
    $housekeepingRole = Role::where('slug', 'housekeeper')->firstOrFail();

    $frontDeskUser = User::factory()->create([
        'role' => 'front desk',
        'current_hotel_id' => $hotel->id,
        'status' => 'active',
    ]);

    $housekeepingUser = User::factory()->create([
        'role' => 'housekeeper',
        'current_hotel_id' => $hotel->id,
        'status' => 'active',
    ]);

    return compact('hotel', 'deluxeType', 'suiteType', 'room101', 'room102', 'room201', 'frontDeskUser', 'housekeepingUser');
}

it('moves a checked-in guest to a free room, marks old room maintenance, creates housekeeping task, and logs diff', function () {
    $ctx = setupHotelWithRooms();
    $hotel = $ctx['hotel'];
    $room101 = $ctx['room101'];
    $room102 = $ctx['room102'];

    $room101->update(['status' => RoomStatusEnum::Occupied->value]);

    $guest = Guest::create([
        'hotel_id' => $hotel->id,
        'first_name' => 'Amina',
        'last_name' => 'Bello',
        'email' => 'amina@example.com',
        'phone' => '+2348011111111',
    ]);

    $reservation = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'room_type_id' => $ctx['deluxeType']->id,
        'room_id' => $room101->id,
        'reservation_number' => 'RES-MOVE-001',
        'arrival_date' => Carbon::today()->toDateString(),
        'departure_date' => Carbon::today()->addDays(3)->toDateString(),
        'adults' => 2,
        'children' => 0,
        'status' => ReservationStatusEnum::CheckedIn->value,
        'source' => ReservationSourceEnum::WalkIn->value,
        'rate_applied' => 50000,
    ]);

    $response = $this->actingAs($ctx['frontDeskUser'])
        ->post(route('frontdesk.reservations.move-room', $reservation->id), [
            'new_room_id' => $room102->id,
            'old_room_status' => 'maintenance',
            'reason' => 'AC not cooling',
        ]);

    $response->assertRedirect();
    $response->assertSessionHas('message');

    expect($reservation->fresh()->room_id)->toBe($room102->id);
    expect($room101->fresh()->status->value)->toBe(RoomStatusEnum::Maintenance->value);
    expect($room102->fresh()->status->value)->toBe(RoomStatusEnum::Occupied->value);

    $task = HousekeepingTask::where('room_id', $room101->id)->latest()->first();
    expect($task)->not->toBeNull();
    expect($task->priority->value)->toBe('high');
    expect($task->notes)->toContain('AC not cooling');

    $auditLog = Log::latest()->first();
    expect($auditLog)->not->toBeNull();
    expect($auditLog->changes)->toBeArray();
    expect(json_encode($auditLog->changes))->toContain('Assigned Room')->toContain('Room #101')->toContain('Room #102');
});

it('blocks moving a guest into a room with an overlapping reservation on any night and reports clash details', function () {
    $ctx = setupHotelWithRooms();
    $hotel = $ctx['hotel'];
    $room101 = $ctx['room101'];
    $room102 = $ctx['room102'];

    $room101->update(['status' => RoomStatusEnum::Occupied->value]);

    $guestA = Guest::create([
        'hotel_id' => $hotel->id,
        'first_name' => 'Chinedu',
        'last_name' => 'Okafor',
        'email' => 'chinedu@example.com',
        'phone' => '+2348022222222',
    ]);

    $guestB = Guest::create([
        'hotel_id' => $hotel->id,
        'first_name' => 'Zainab',
        'last_name' => 'Yusuf',
        'email' => 'zainab@example.com',
        'phone' => '+2348033333333',
    ]);

    $stayA = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guestA->id,
        'room_type_id' => $ctx['deluxeType']->id,
        'room_id' => $room101->id,
        'reservation_number' => 'RES-STAY-A',
        'arrival_date' => Carbon::today()->toDateString(),
        'departure_date' => Carbon::today()->addDays(4)->toDateString(),
        'adults' => 1,
        'children' => 0,
        'status' => ReservationStatusEnum::CheckedIn->value,
        'source' => ReservationSourceEnum::WalkIn->value,
        'rate_applied' => 50000,
    ]);

    // Guest B already booked Room 102 starting on Night 3 of Guest A's stay
    Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guestB->id,
        'room_type_id' => $ctx['deluxeType']->id,
        'room_id' => $room102->id,
        'reservation_number' => 'RES-CLASH-B',
        'arrival_date' => Carbon::today()->addDays(2)->toDateString(),
        'departure_date' => Carbon::today()->addDays(5)->toDateString(),
        'adults' => 1,
        'children' => 0,
        'status' => ReservationStatusEnum::Confirmed->value,
        'source' => ReservationSourceEnum::Online->value,
        'rate_applied' => 50000,
    ]);

    $response = $this->actingAs($ctx['frontDeskUser'])
        ->post(route('frontdesk.reservations.move-room', $stayA->id), [
            'new_room_id' => $room102->id,
            'old_room_status' => 'maintenance',
            'reason' => 'AC issue',
        ]);

    $response->assertSessionHasErrors('new_room_id');
    $errorMsg = session('errors')->first('new_room_id');
    expect($errorMsg)->toContain('RES-CLASH-B');
    expect($errorMsg)->toContain('Zainab Yusuf');

    // Original room remains unchanged
    expect($stayA->fresh()->room_id)->toBe($room101->id);
    expect($room101->fresh()->status->value)->toBe(RoomStatusEnum::Occupied->value);
});

it('forbids staff without reservations.move_room permission from moving a room', function () {
    $ctx = setupHotelWithRooms();
    $hotel = $ctx['hotel'];

    $guest = Guest::create([
        'hotel_id' => $hotel->id,
        'first_name' => 'Tunde',
        'last_name' => 'Ade',
        'email' => 'tunde@example.com',
        'phone' => '+2348044444444',
    ]);

    $reservation = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'room_type_id' => $ctx['deluxeType']->id,
        'room_id' => $ctx['room101']->id,
        'reservation_number' => 'RES-PERM-01',
        'arrival_date' => Carbon::today()->toDateString(),
        'departure_date' => Carbon::today()->addDays(2)->toDateString(),
        'adults' => 1,
        'children' => 0,
        'status' => ReservationStatusEnum::Confirmed->value,
        'source' => ReservationSourceEnum::WalkIn->value,
        'rate_applied' => 50000,
    ]);

    $response = $this->actingAs($ctx['housekeepingUser'])
        ->post(route('frontdesk.reservations.move-room', $reservation->id), [
            'new_room_id' => $ctx['room102']->id,
            'old_room_status' => 'dirty',
            'reason' => 'Guest request',
        ]);

    $response->assertRedirect(route('dashboard'));
    $response->assertSessionHas('error');
    expect($reservation->fresh()->room_id)->toBe($ctx['room101']->id);
});

it('reports exact conflicting booking details when front desk booking clashes with an existing stay', function () {
    $ctx = setupHotelWithRooms();
    $hotel = $ctx['hotel'];

    $existingGuest = Guest::create([
        'hotel_id' => $hotel->id,
        'first_name' => 'Ngozi',
        'last_name' => 'Eze',
        'email' => 'ngozi@example.com',
        'phone' => '+2348055555555',
    ]);

    Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $existingGuest->id,
        'room_type_id' => $ctx['deluxeType']->id,
        'room_id' => $ctx['room101']->id,
        'reservation_number' => 'RES-EXIST-99',
        'arrival_date' => Carbon::today()->addDays(2)->toDateString(),
        'departure_date' => Carbon::today()->addDays(4)->toDateString(),
        'adults' => 1,
        'children' => 0,
        'status' => ReservationStatusEnum::Confirmed->value,
        'source' => ReservationSourceEnum::Online->value,
        'rate_applied' => 50000,
    ]);

    $action = app(CreateReservationAction::class);

    try {
        $action->execute([
            'room_type_id' => $ctx['deluxeType']->id,
            'room_id' => $ctx['room101']->id,
            'arrival_date' => Carbon::today()->addDay()->toDateString(),
            'departure_date' => Carbon::today()->addDays(5)->toDateString(),
            'guest_first_name' => 'Kola',
            'guest_last_name' => 'Balogun',
            'guest_email' => 'kola@example.com',
            'guest_phone' => '+2348066666666',
        ], $hotel);

        $this->fail('Expected ValidationException on date clash.');
    } catch (ValidationException $e) {
        $msg = $e->errors()['room_id'][0] ?? '';
        expect($msg)->toContain('Room #101');
        expect($msg)->toContain('RES-EXIST-99');
        expect($msg)->toContain('Ngozi Eze');
    }
});

it('returns night-by-night breakdown and guided next-step suggestions when a mid-stay booking blocks a 4-night online search', function () {
    $ctx = setupHotelWithRooms();
    $hotel = $ctx['hotel'];

    // Make Deluxe Room have only 1 physical room (mark 102 out_of_service) so a single booking fills it
    $ctx['room102']->update(['status' => RoomStatusEnum::OutOfService->value]);

    $guest = Guest::create([
        'hotel_id' => $hotel->id,
        'first_name' => 'Sadiq',
        'last_name' => 'Musa',
        'email' => 'sadiq@example.com',
        'phone' => '+2348077777777',
    ]);

    $arrival = Carbon::today()->addDays(1)->toDateString();      // Night 1 (open)
    $clashStart = Carbon::today()->addDays(3)->toDateString();   // Night 3 (booked!)
    $departure = Carbon::today()->addDays(5)->toDateString();    // 4-night stay ends Day +5

    Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'room_type_id' => $ctx['deluxeType']->id,
        'room_id' => $ctx['room101']->id,
        'reservation_number' => 'RES-MID-CLASH',
        'arrival_date' => $clashStart,
        'departure_date' => $departure,
        'adults' => 1,
        'children' => 0,
        'status' => ReservationStatusEnum::Confirmed->value,
        'source' => ReservationSourceEnum::Online->value,
        'rate_applied' => 50000,
    ]);

    $res = $this->getJson(route('public.api.availability', [
        'hotel' => $hotel->slug,
        'month' => Carbon::parse($arrival)->format('Y-m'),
        'room_type_id' => $ctx['deluxeType']->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
    ]));

    $res->assertOk();
    $data = $res->json();

    expect($data['available_count'])->toBe(0);
    expect($data['stay_breakdown'])->toHaveCount(4);
    expect($data['stay_breakdown'][0]['is_available'])->toBeTrue();
    expect($data['stay_breakdown'][1]['is_available'])->toBeTrue();
    expect($data['stay_breakdown'][2]['is_available'])->toBeFalse();
    expect($data['stay_breakdown'][3]['is_available'])->toBeFalse();

    expect($data['suggestions']['reason'])->toContain('Night 3 of 4');

    // Option 1: Shorten stay to the 2 open consecutive nights
    expect($data['suggestions']['shorten_stay']['nights'])->toBe(2);
    expect($data['suggestions']['shorten_stay']['arrival_date'])->toBe($arrival);
    expect($data['suggestions']['shorten_stay']['departure_date'])->toBe($clashStart);

    // Option 2: Next uninterrupted 4-night window starts right when the clash checks out
    expect($data['suggestions']['next_consecutive_window']['nights'])->toBe(4);
    expect($data['suggestions']['next_consecutive_window']['arrival_date'])->toBe($departure);
    expect($data['suggestions']['next_consecutive_window']['departure_date'])->toBe(Carbon::parse($departure)->addDays(4)->toDateString());

    // Option 3: Executive Suite is available for the exact same dates
    expect($data['suggestions']['alternative_room_types'])->toHaveCount(1);
    expect($data['suggestions']['alternative_room_types'][0]['name'])->toBe('Executive Suite');
    expect($data['suggestions']['alternative_room_types'][0]['available_count'])->toBe(1);
});

it('enforces per-hotel online advance booking window and max stay nights while keeping front desk unrestricted', function () {
    $ctx = setupHotelWithRooms();
    $hotel = $ctx['hotel'];
    $hotel->update([
        'max_advance_booking_days' => 15,
        'max_online_stay_nights' => 7,
    ]);

    $today = Carbon::today('Africa/Lagos');

    // 1. Online check-in 20 days out (> 15 days) is rejected
    $this->postJson(route('public.api.bookings.store', $hotel->slug), [
        'room_type_id' => $ctx['deluxeType']->id,
        'arrival_date' => $today->copy()->addDays(20)->toDateString(),
        'departure_date' => $today->copy()->addDays(22)->toDateString(),
        'guest_first_name' => 'Far',
        'guest_last_name' => 'Guest',
        'guest_phone' => '+2348012345678',
        'guest_email' => 'far@example.com',
        'payment_option' => 'pay_at_hotel',
    ])->assertStatus(422)
      ->assertJsonFragment(['message' => "Online bookings are only open up to 15 days in advance (check-in on or before {$today->copy()->addDays(15)->format('M j, Y')}). Please contact reception for long-range bookings."]);

    // 2. Online stay of 10 nights (> 7 max nights) within window is rejected
    $this->postJson(route('public.api.bookings.store', $hotel->slug), [
        'room_type_id' => $ctx['deluxeType']->id,
        'arrival_date' => $today->copy()->addDays(2)->toDateString(),
        'departure_date' => $today->copy()->addDays(12)->toDateString(),
        'guest_first_name' => 'Long',
        'guest_last_name' => 'Stay',
        'guest_phone' => '+2348012345679',
        'guest_email' => 'long@example.com',
        'payment_option' => 'pay_at_hotel',
    ])->assertStatus(422)
      ->assertJsonFragment(['message' => 'Online bookings are limited to a maximum of 7 nights per stay. Please contact reception for extended stays.']);

    // 3. Front Desk can still book 120 days ahead despite the 15-day online limit
    $frontDeskBooking = app(CreateReservationAction::class)->execute([
        'room_type_id' => $ctx['deluxeType']->id,
        'room_id' => $ctx['room101']->id,
        'arrival_date' => $today->copy()->addDays(120)->toDateString(),
        'departure_date' => $today->copy()->addDays(123)->toDateString(),
        'guest_first_name' => 'VIP',
        'guest_last_name' => 'Corporate',
        'guest_email' => 'vip@example.com',
        'guest_phone' => '+2348099988877',
    ], $hotel);

    expect($frontDeskBooking->id)->not->toBeNull();
});

it('sends booking confirmation email, returns a signed PDF booking slip, and exposes custom check-in/out policy on storefront', function () {
    \Illuminate\Support\Facades\Mail::fake();

    $ctx = setupHotelWithRooms();
    $hotel = $ctx['hotel'];
    $hotel->update([
        'check_in_time' => '15:00',
        'check_out_time' => '11:30',
        'booking_policy' => 'No smoking indoors. Free cancellation up to 48 hours before arrival.',
    ]);

    // Storefront exposes custom check-in/out times and booking policy
    $this->get(route('storefront.branch', $hotel->slug))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('hotel.check_in_time', '15:00')
            ->where('hotel.check_out_time', '11:30')
            ->where('hotel.booking_policy', 'No smoking indoors. Free cancellation up to 48 hours before arrival.')
        );

    $today = Carbon::today('Africa/Lagos');

    $res = $this->postJson(route('public.api.bookings.store', $hotel->slug), [
        'room_type_id' => $ctx['deluxeType']->id,
        'arrival_date' => $today->copy()->addDays(2)->toDateString(),
        'departure_date' => $today->copy()->addDays(4)->toDateString(),
        'guest_first_name' => 'Folake',
        'guest_last_name' => 'Adeyemi',
        'guest_phone' => '+2348090001122',
        'guest_email' => 'folake@example.com',
        'payment_option' => 'pay_at_hotel',
    ]);

    $res->assertOk();
    $data = $res->json();

    expect($data['email_sent'])->toBeTrue();
    expect($data['slip_url'])->not->toBeEmpty();

    \Illuminate\Support\Facades\Mail::assertQueued(\App\Mail\BookingConfirmationMail::class, function ($mail) {
        return $mail->hasTo('folake@example.com');
    });

    // Signed PDF booking slip downloads cleanly
    $pdfRes = $this->get($data['slip_url']);
    $pdfRes->assertOk();
    expect($pdfRes->headers->get('content-type'))->toContain('application/pdf');
});

it('routes booking confirmations via the reservations mailer with multi-branch reply-to and bcc', function () {
    \Illuminate\Support\Facades\Mail::fake();

    $ctx = setupHotelWithRooms();
    $hotel = $ctx['hotel'];
    $hotel->update(['email' => 'ikeja-branch@myhotel.ng']);

    // Without reservations SMTP username configured, falls back to default mailer
    config(['mail.mailers.reservations.username' => null]);
    expect(\App\Support\HotelMailer::resolveMailer('reservations'))->toBe(config('mail.default'));

    // With reservations cPanel mailbox configured, resolves to 'reservations' mailer
    config([
        'mail.mailers.reservations.host' => 'mail.myhotel.ng',
        'mail.mailers.reservations.username' => 'reservations@myhotel.ng',
        'mail.channels.reservations.from_address' => 'reservations@myhotel.ng',
        'mail.channels.reservations.bcc_branch_email' => true,
    ]);
    expect(\App\Support\HotelMailer::resolveMailer('reservations'))->toBe('reservations');

    $today = Carbon::today('Africa/Lagos');

    $this->postJson(route('public.api.bookings.store', $hotel->slug), [
        'room_type_id' => $ctx['deluxeType']->id,
        'arrival_date' => $today->copy()->addDays(2)->toDateString(),
        'departure_date' => $today->copy()->addDays(4)->toDateString(),
        'guest_first_name' => 'Kunle',
        'guest_last_name' => 'Afolabi',
        'guest_phone' => '+2348091112233',
        'guest_email' => 'kunle@example.com',
        'payment_option' => 'pay_at_hotel',
    ])->assertOk();

    \Illuminate\Support\Facades\Mail::assertQueued(\App\Mail\BookingConfirmationMail::class, function ($mail) {
        return $mail->hasTo('kunle@example.com')
            && $mail->hasBcc('ikeja-branch@myhotel.ng')
            && $mail->hasFrom('reservations@myhotel.ng', 'Grand Test Hotel Reservations')
            && $mail->hasReplyTo('ikeja-branch@myhotel.ng', 'Grand Test Hotel');
    });
});

it('creates a services outlet with cover photo and description, and hides it immediately when toggled off', function () {
    \Illuminate\Support\Facades\Storage::fake('public');

    $ctx = setupHotelWithRooms();
    $hotel = $ctx['hotel'];
    $admin = User::factory()->create([
        'role' => 'super administrator',
        'current_hotel_id' => $hotel->id,
        'status' => 'enable',
    ]);

    // 1. Create a 'services' outlet with description & cover photo
    $this->actingAs($admin)
        ->post(route('pos.outlets.store'), [
            'name' => 'Pool & Wellness Spa',
            'type' => 'services',
            'description' => 'Swimming pool passes, day gym, and relaxing spa sessions.',
            'cover_image' => \Illuminate\Http\UploadedFile::fake()->image('pool.jpg', 600, 400),
            'is_active' => true,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $outlet = \App\Models\PosOutlet::withoutGlobalScopes()->where('name', 'Pool & Wellness Spa')->firstOrFail();
    expect($outlet->type->value)->toBe('services');
    expect($outlet->description)->toContain('Swimming pool passes');
    expect($outlet->cover_image)->not->toBeNull();
    \Illuminate\Support\Facades\Storage::disk('public')->assertExists($outlet->cover_image);

    // 2. Visible on public homepage when enabled
    $this->get(route('storefront.branch', $hotel->slug))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('outlets', 1)
            ->where('outlets.0.name', 'Pool & Wellness Spa')
        );

    // 3. Toggle service OFF -> immediately hidden from public homepage & menu while room booking stays active
    $this->actingAs($admin)
        ->patch(route('pos.outlets.toggle-status', $outlet->id))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($outlet->fresh()->is_active)->toBeFalse();

    $this->get(route('storefront.branch', $hotel->slug))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('outlets', 0)
            ->has('roomTypes', 2)
        );
});
