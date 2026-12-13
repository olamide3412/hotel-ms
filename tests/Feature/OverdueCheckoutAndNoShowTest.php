<?php

use App\Enums\ReservationSourceEnum;
use App\Enums\ReservationStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Models\Folio;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

function setupAutomationHotel(): array
{
    (new RolePermissionSeeder())->run();

    $hotel = Hotel::create([
        'name' => 'Automation Test Hotel',
        'slug' => 'automation-test-hotel',
        'is_active' => true,
    ]);

    $roomType = RoomType::create([
        'hotel_id' => $hotel->id,
        'name' => 'Standard Room',
        'slug' => 'standard-room',
        'base_rate' => 40000,
        'max_occupancy' => 2,
        'is_active' => true,
    ]);

    $room1 = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '101',
        'floor' => '1',
        'status' => RoomStatusEnum::Available->value,
    ]);

    $room2 = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '102',
        'floor' => '1',
        'status' => RoomStatusEnum::Available->value,
    ]);

    $guest = Guest::create([
        'hotel_id' => $hotel->id,
        'first_name' => 'Ibrahim',
        'last_name' => 'Sule',
        'email' => 'ibrahim@example.com',
        'phone' => '+2348099999999',
    ]);

    $frontDesk = User::factory()->create([
        'role' => 'front desk',
        'current_hotel_id' => $hotel->id,
        'status' => 'active',
    ]);

    return compact('hotel', 'roomType', 'room1', 'room2', 'guest', 'frontDesk');
}

it('auto-marks past-due unpaid reservations as no_show while protecting paid multi-night confirmed stays', function () {
    $ctx = setupAutomationHotel();
    $hotel = $ctx['hotel'];
    $today = Carbon::today('Africa/Lagos');

    // 1. Unpaid tentative booking whose arrival date passed yesterday -> should become no_show
    $unpaidTentative = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $ctx['guest']->id,
        'room_type_id' => $ctx['roomType']->id,
        'room_id' => $ctx['room1']->id,
        'reservation_number' => 'RES-NOSHOW-1',
        'arrival_date' => $today->copy()->subDay()->toDateString(),
        'departure_date' => $today->copy()->addDays(2)->toDateString(),
        'adults' => 1,
        'children' => 0,
        'status' => ReservationStatusEnum::Tentative->value,
        'source' => ReservationSourceEnum::Online->value,
        'rate_applied' => 40000,
    ]);

    // 2. Paid multi-night confirmed booking arriving yesterday, departing in 2 days -> should stay confirmed
    $paidConfirmed = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $ctx['guest']->id,
        'room_type_id' => $ctx['roomType']->id,
        'room_id' => $ctx['room2']->id,
        'reservation_number' => 'RES-PAID-2',
        'arrival_date' => $today->copy()->subDay()->toDateString(),
        'departure_date' => $today->copy()->addDays(2)->toDateString(),
        'adults' => 1,
        'children' => 0,
        'status' => ReservationStatusEnum::Confirmed->value,
        'source' => ReservationSourceEnum::Online->value,
        'rate_applied' => 40000,
    ]);

    $folio = Folio::create([
        'hotel_id' => $hotel->id,
        'reservation_id' => $paidConfirmed->id,
        'guest_id' => $ctx['guest']->id,
        'folio_number' => 'FOL-PAID-2',
        'status' => 'open',
        'opened_at' => now(),
    ]);

    Payment::create([
        'hotel_id' => $hotel->id,
        'folio_id' => $folio->id,
        'payment_number' => 'PAY-TEST-001',
        'amount' => 120000,
        'method' => 'paystack',
        'reference' => 'PSK-TEST-NOSHOW',
        'received_at' => now(),
    ]);

    Artisan::call('reservations:mark-no-shows');

    expect($unpaidTentative->fresh()->status)->toBe(ReservationStatusEnum::NoShow);
    expect($paidConfirmed->fresh()->status)->toBe(ReservationStatusEnum::Confirmed);

    // No-show booking no longer occupies inventory
    $occupyingIds = Reservation::withoutGlobalScopes()->occupyingInventory()->pluck('id')->all();
    expect($occupyingIds)->not->toContain($unpaidTentative->id);
    expect($occupyingIds)->toContain($paidConfirmed->id);
});

it('detects overdue checkouts accurately based on 12:00 PM Africa/Lagos cutoff and surfaces them on dashboard and room board', function () {
    $ctx = setupAutomationHotel();
    $hotel = $ctx['hotel'];
    $todayLagos = Carbon::today('Africa/Lagos');

    $ctx['room1']->update(['status' => RoomStatusEnum::Occupied->value]);

    // Stay that departed yesterday -> always overdue
    $pastOverdue = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $ctx['guest']->id,
        'room_type_id' => $ctx['roomType']->id,
        'room_id' => $ctx['room1']->id,
        'reservation_number' => 'RES-OVERDUE-1',
        'arrival_date' => $todayLagos->copy()->subDays(3)->toDateString(),
        'departure_date' => $todayLagos->copy()->subDay()->toDateString(),
        'adults' => 1,
        'children' => 0,
        'status' => ReservationStatusEnum::CheckedIn->value,
        'source' => ReservationSourceEnum::WalkIn->value,
        'rate_applied' => 40000,
    ]);

    // Stay departing today -> overdue at 12:30 PM, NOT overdue at 10:00 AM
    $todayDeparture = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $ctx['guest']->id,
        'room_type_id' => $ctx['roomType']->id,
        'room_id' => $ctx['room2']->id,
        'reservation_number' => 'RES-TODAY-2',
        'arrival_date' => $todayLagos->copy()->subDay()->toDateString(),
        'departure_date' => $todayLagos->toDateString(),
        'adults' => 1,
        'children' => 0,
        'status' => ReservationStatusEnum::CheckedIn->value,
        'source' => ReservationSourceEnum::WalkIn->value,
        'rate_applied' => 40000,
    ]);

    $morning = $todayLagos->copy()->setTime(10, 0);
    $afternoon = $todayLagos->copy()->setTime(12, 30);

    expect($pastOverdue->isOverdueCheckout($morning))->toBeTrue();
    expect($todayDeparture->isOverdueCheckout($morning))->toBeFalse();
    expect($todayDeparture->isOverdueCheckout($afternoon))->toBeTrue();

    // Dashboard & Room Board render cleanly with overdue & due-out checkout data
    $this->actingAs($ctx['frontDesk'])
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('metrics.overdueCheckoutsCount', fn ($count) => $count >= 1)
            ->has('overdueCheckouts')
            ->has('dueOutList', 2)
        );

    $this->actingAs($ctx['frontDesk'])
        ->get(route('frontdesk.rooms.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('stats.overdue', fn ($count) => $count >= 1)
            ->has('overdueCheckouts')
        );

    // Reservations index checkout_filter=due_or_overdue returns both due-today and overdue checked-in stays
    $this->actingAs($ctx['frontDesk'])
        ->get(route('frontdesk.reservations.index', ['checkout_filter' => 'due_or_overdue']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('stats.due_or_overdue', 2)
            ->has('reservations.data', 2)
        );
});

it('supports optional guest ID capture and optional room-readiness override at reception check-in', function () {
    $ctx = setupAutomationHotel();
    $hotel = $ctx['hotel'];
    $today = Carbon::today('Africa/Lagos');

    // Mark room1 dirty to test room readiness guard
    $ctx['room1']->update(['status' => RoomStatusEnum::Dirty->value]);

    $res = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $ctx['guest']->id,
        'room_type_id' => $ctx['roomType']->id,
        'room_id' => $ctx['room1']->id,
        'reservation_number' => 'RES-ONLINE-ARR1',
        'arrival_date' => $today->toDateString(),
        'departure_date' => $today->copy()->addDays(2)->toDateString(),
        'adults' => 1,
        'children' => 0,
        'status' => ReservationStatusEnum::Confirmed->value,
        'source' => ReservationSourceEnum::Online->value,
        'rate_applied' => 40000,
    ]);

    // 1. Dashboard surfaces the arriving online guest in todayArrivalsList
    $this->actingAs($ctx['frontDesk'])
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('todayArrivalsList', 1)
            ->where('todayArrivalsList.0.reservation_number', 'RES-ONLINE-ARR1')
            ->where('todayArrivalsList.0.room_status', 'dirty')
        );

    // 2. Attempting check-in into dirty room without override is blocked
    $this->actingAs($ctx['frontDesk'])
        ->post(route('frontdesk.reservations.checkin', $res->id), [
            'room_id' => $ctx['room1']->id,
        ])
        ->assertSessionHasErrors('room_id');

    // 3. Checking in with allow_unclean_room = true AND optional ID succeeds and saves guest ID
    $this->actingAs($ctx['frontDesk'])
        ->post(route('frontdesk.reservations.checkin', $res->id), [
            'room_id' => $ctx['room1']->id,
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'allow_unclean_room' => true,
        ])
        ->assertRedirect()
        ->assertSessionHas('message');

    expect($res->fresh()->status)->toBe(ReservationStatusEnum::CheckedIn);
    expect($ctx['guest']->fresh()->id_type->value)->toBe('nin');
    expect($ctx['guest']->fresh()->id_number)->toBe('12345678901');
});
