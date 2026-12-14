<?php

use App\Actions\Reports\GenerateDailyRevenueReportAction;
use App\Enums\FolioItemSourceEnum;
use App\Enums\FolioStatusEnum;
use App\Enums\PaymentMethodEnum;
use App\Enums\ReservationSourceEnum;
use App\Enums\ReservationStatusEnum;
use App\Enums\RoomStatusEnum;
use App\Models\Folio;
use App\Models\FolioItem;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function setupCancellationEnv(): array
{
    (new RolePermissionSeeder())->run();

    $hotel = Hotel::create([
        'name' => 'Cancellation Test Hotel',
        'slug' => 'cancellation-test-hotel',
        'is_active' => true,
    ]);

    $user = User::factory()->create([
        'role' => 'hotel manager',
        'current_hotel_id' => $hotel->id,
        'status' => 'active',
    ]);

    $roomType = RoomType::create([
        'hotel_id' => $hotel->id,
        'name' => 'Deluxe Suite',
        'slug' => 'deluxe-suite',
        'base_rate' => 70000,
        'max_occupancy' => 2,
        'is_active' => true,
    ]);

    $room = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '201',
        'floor' => '2',
        'status' => RoomStatusEnum::Available->value,
    ]);

    $guest = Guest::create([
        'hotel_id' => $hotel->id,
        'first_name' => 'Chinedu',
        'last_name' => 'Okafor',
        'phone' => '+2348091112222',
        'email' => 'chinedu@example.com',
    ]);

    return compact('hotel', 'user', 'roomType', 'room', 'guest');
}

it('voids folio charges and reverses payments so cancelled bookings are not counted in daily revenue', function () {
    $env = setupCancellationEnv();
    $today = Carbon::today();

    $reservation = Reservation::create([
        'hotel_id' => $env['hotel']->id,
        'reservation_number' => 'CTH-RES-0001',
        'guest_id' => $env['guest']->id,
        'room_type_id' => $env['roomType']->id,
        'room_id' => $env['room']->id,
        'arrival_date' => $today->toDateString(),
        'departure_date' => $today->copy()->addDays(2)->toDateString(),
        'adults' => 2,
        'children' => 0,
        'rate_applied' => 70000,
        'status' => ReservationStatusEnum::Confirmed->value,
        'source' => ReservationSourceEnum::Online->value,
        'created_by' => $env['user']->id,
    ]);

    $folio = Folio::create([
        'hotel_id' => $env['hotel']->id,
        'reservation_id' => $reservation->id,
        'guest_id' => $env['guest']->id,
        'folio_number' => 'FOL-202612-0001',
        'status' => FolioStatusEnum::Open->value,
        'opened_at' => Carbon::now(),
    ]);

    FolioItem::create([
        'folio_id' => $folio->id,
        'source_type' => FolioItemSourceEnum::RoomCharge->value,
        'description' => 'Room Charge - Deluxe Suite (2 nights)',
        'quantity' => 2,
        'unit_price' => 70000,
        'amount' => 140000,
        'is_void' => false,
        'posted_by' => $env['user']->id,
    ]);

    Payment::create([
        'hotel_id' => $env['hotel']->id,
        'folio_id' => $folio->id,
        'payment_number' => 'PAY-202612-0001',
        'method' => PaymentMethodEnum::Paystack->value,
        'amount' => 140000,
        'reference' => 'PSK-TEST-001',
        'received_by' => $env['user']->id,
        'received_at' => Carbon::now(),
    ]);

    // Before cancellation: revenue report counts ₦140,000 billed and ₦140,000 collected
    $before = (new GenerateDailyRevenueReportAction())->execute($env['hotel'], $today->toDateString());
    expect($before['summary']['total_billed'])->toBe('140000.00');
    expect($before['summary']['total_collected'])->toBe('140000.00');

    // Cancel the reservation
    $response = $this->actingAs($env['user'])
        ->post(route('frontdesk.reservations.cancel', $reservation->id), [
            'reason' => 'Guest upgrading to Executive Suite',
        ]);

    $response->assertRedirect();

    $reservation->refresh();
    $folio->refresh();

    expect($reservation->status)->toBe(ReservationStatusEnum::Cancelled);
    expect($folio->status)->toBe(FolioStatusEnum::Closed);
    expect($folio->activeItems()->count())->toBe(0);
    expect($folio->totalPayments())->toBe('0.00');
    expect($folio->payments()->count())->toBe(2); // original + reversal

    // After cancellation: Daily Revenue Report nets to ₦0.00 billed and ₦0.00 collected
    $after = (new GenerateDailyRevenueReportAction())->execute($env['hotel'], $today->toDateString());
    expect($after['summary']['total_billed'])->toBe('0.00');
    expect($after['summary']['total_collected'])->toBe('0.00');

    // Re-cancelling does not create duplicate reversals
    $this->actingAs($env['user'])
        ->post(route('frontdesk.reservations.cancel', $reservation->id), [
            'reason' => 'Duplicate click',
        ])
        ->assertSessionHas('error');

    expect($folio->payments()->count())->toBe(2);
});

it('does not flip an occupied room to available when cancelling a future confirmed booking on that room', function () {
    $env = setupCancellationEnv();
    $env['room']->update(['status' => RoomStatusEnum::Occupied->value]);

    $futureReservation = Reservation::create([
        'hotel_id' => $env['hotel']->id,
        'reservation_number' => 'CTH-RES-FUTURE',
        'guest_id' => $env['guest']->id,
        'room_type_id' => $env['roomType']->id,
        'room_id' => $env['room']->id,
        'arrival_date' => Carbon::today()->addDays(5)->toDateString(),
        'departure_date' => Carbon::today()->addDays(7)->toDateString(),
        'adults' => 1,
        'children' => 0,
        'rate_applied' => 70000,
        'status' => ReservationStatusEnum::Confirmed->value,
        'source' => ReservationSourceEnum::WalkIn->value,
        'created_by' => $env['user']->id,
    ]);

    $this->actingAs($env['user'])
        ->post(route('frontdesk.reservations.cancel', $futureReservation->id), [
            'reason' => 'Plans changed',
        ])
        ->assertRedirect();

    $env['room']->refresh();
    expect($env['room']->status)->toBe(RoomStatusEnum::Occupied);
});

it('allows cancelling a checked-in reservation on the same day of check-in and frees the room', function () {
    $env = setupCancellationEnv();
    $env['room']->update(['status' => RoomStatusEnum::Occupied->value]);

    $todayLagos = Carbon::now('Africa/Lagos');

    $reservation = Reservation::create([
        'hotel_id' => $env['hotel']->id,
        'reservation_number' => 'CTH-RES-SAMEDAY',
        'guest_id' => $env['guest']->id,
        'room_type_id' => $env['roomType']->id,
        'room_id' => $env['room']->id,
        'arrival_date' => $todayLagos->toDateString(),
        'departure_date' => $todayLagos->copy()->addDays(2)->toDateString(),
        'actual_check_in_at' => $todayLagos,
        'adults' => 1,
        'children' => 0,
        'rate_applied' => 70000,
        'status' => ReservationStatusEnum::CheckedIn->value,
        'source' => ReservationSourceEnum::WalkIn->value,
        'created_by' => $env['user']->id,
    ]);

    expect($reservation->canBeCancelled())->toBeTrue();

    $this->actingAs($env['user'])
        ->post(route('frontdesk.reservations.cancel', $reservation->id), [
            'reason' => 'Accidental check-in',
        ])
        ->assertRedirect();

    $reservation->refresh();
    $env['room']->refresh();

    expect($reservation->status)->toBe(ReservationStatusEnum::Cancelled);
    expect($env['room']->status)->toBe(RoomStatusEnum::Available);
});

it('blocks cancelling a checked-in reservation after check-in day has passed', function () {
    $env = setupCancellationEnv();
    $env['room']->update(['status' => RoomStatusEnum::Occupied->value]);

    $yesterdayLagos = Carbon::now('Africa/Lagos')->subDay();

    $reservation = Reservation::create([
        'hotel_id' => $env['hotel']->id,
        'reservation_number' => 'CTH-RES-NEXTDAY',
        'guest_id' => $env['guest']->id,
        'room_type_id' => $env['roomType']->id,
        'room_id' => $env['room']->id,
        'arrival_date' => $yesterdayLagos->toDateString(),
        'departure_date' => $yesterdayLagos->copy()->addDays(3)->toDateString(),
        'actual_check_in_at' => $yesterdayLagos,
        'adults' => 1,
        'children' => 0,
        'rate_applied' => 70000,
        'status' => ReservationStatusEnum::CheckedIn->value,
        'source' => ReservationSourceEnum::WalkIn->value,
        'created_by' => $env['user']->id,
    ]);

    expect($reservation->canBeCancelled())->toBeFalse();

    $this->actingAs($env['user'])
        ->post(route('frontdesk.reservations.cancel', $reservation->id), [
            'reason' => 'Trying to cancel after staying a night',
        ])
        ->assertSessionHas('error');

    $reservation->refresh();
    $env['room']->refresh();

    expect($reservation->status)->toBe(ReservationStatusEnum::CheckedIn);
    expect($env['room']->status)->toBe(RoomStatusEnum::Occupied);
});

it('blocks posting payments, charges, discounts, and zero-balance refunds on a cancelled reservation folio', function () {
    $env = setupCancellationEnv();

    $reservation = Reservation::create([
        'hotel_id' => $env['hotel']->id,
        'reservation_number' => 'CTH-RES-LOCKED',
        'guest_id' => $env['guest']->id,
        'room_type_id' => $env['roomType']->id,
        'room_id' => $env['room']->id,
        'arrival_date' => Carbon::today()->toDateString(),
        'departure_date' => Carbon::today()->addDays(2)->toDateString(),
        'adults' => 1,
        'children' => 0,
        'rate_applied' => 70000,
        'status' => ReservationStatusEnum::Cancelled->value,
        'source' => ReservationSourceEnum::WalkIn->value,
        'created_by' => $env['user']->id,
    ]);

    // Even if an older cancelled reservation still had an open folio, billing is strictly locked
    $folio = Folio::create([
        'hotel_id' => $env['hotel']->id,
        'reservation_id' => $reservation->id,
        'guest_id' => $env['guest']->id,
        'folio_number' => 'FOL-202612-LOCK',
        'status' => FolioStatusEnum::Open->value,
        'opened_at' => Carbon::now(),
    ]);

    $this->actingAs($env['user'])
        ->post(route('billing.folios.payments.store', $folio->id), [
            'method' => PaymentMethodEnum::Cash->value,
            'amount' => 50000,
        ])
        ->assertSessionHas('error');

    $this->actingAs($env['user'])
        ->post(route('billing.folios.charges.store', $folio->id), [
            'description' => 'Unauthorized charge',
            'source_type' => FolioItemSourceEnum::Misc->value,
            'quantity' => 1,
            'unit_price' => 10000,
        ])
        ->assertSessionHas('error');

    $this->actingAs($env['user'])
        ->post(route('billing.folios.refund', $folio->id), [
            'amount' => 5000,
            'method' => PaymentMethodEnum::Cash->value,
            'reason' => 'Imaginary refund attempt',
        ])
        ->assertSessionHas('error');

    expect($folio->payments()->count())->toBe(0);
    expect($folio->items()->count())->toBe(0);
});
