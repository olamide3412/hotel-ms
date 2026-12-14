<?php

use App\Enums\HotelFeatureEnum;
use App\Models\Hotel;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\PosOrder;
use App\Models\PosOutlet;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function setupStorefrontBranch(string $name = 'Lagos Luxury Suites', string $slug = 'lagos-luxury-suites'): array
{
    $hotel = Hotel::create([
        'name' => $name,
        'slug' => $slug,
        'tagline' => 'Experience Nigerian luxury',
        'address' => 'Victoria Island, Lagos',
        'phone' => '+2348030001111',
        'email' => 'stay@lagosluxury.ng',
        'vat_rate_bps' => 750,
        'service_charge_rate_bps' => 1000,
        'consumption_tax_rate_bps' => 500,
        'caution_fee_amount' => 50000,
        'is_active' => true,
    ]);

    $roomType = RoomType::create([
        'hotel_id' => $hotel->id,
        'name' => 'Executive Suite',
        'slug' => "executive-suite-{$hotel->id}",
        'base_rate' => 80000,
        'max_occupancy' => 2,
        'amenities' => ['AC', 'Wi-Fi', 'Smart TV'],
        'is_active' => true,
    ]);

    $room = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '101',
        'floor' => '1',
        'status' => 'available',
    ]);

    $outlet = PosOutlet::create([
        'hotel_id' => $hotel->id,
        'name' => 'Main Restaurant',
        'type' => 'restaurant',
        'is_active' => true,
    ]);

    $category = MenuCategory::create([
        'pos_outlet_id' => $outlet->id,
        'name' => 'Nigerian Grills',
        'is_active' => true,
    ]);

    $menuItem = MenuItem::create([
        'menu_category_id' => $category->id,
        'name' => 'Grilled Catfish',
        'price' => 12500,
        'is_available' => true,
    ]);

    \App\Models\User::factory()->create([
        'current_hotel_id' => $hotel->id,
        'role' => 'hotel manager',
        'status' => 'active',
    ]);

    return compact('hotel', 'roomType', 'room', 'outlet', 'category', 'menuItem');
}

it('serves public storefront at / and /h/{slug} with multi-branch switching and respects online_booking toggle', function () {
    $branchA = setupStorefrontBranch('Lagos Flagship', 'lagos-flagship');
    $branchB = setupStorefrontBranch('Abuja Wuse Suites', 'abuja-wuse');

    $this->get('/')->assertOk();
    $this->get('/h/abuja-wuse')->assertOk();
    $this->get('/menu')->assertOk();
    $this->get('/h/abuja-wuse/menu')->assertOk();

    // Disable online_booking on flagship -> / redirects to login
    $branchA['hotel']->setFeature(HotelFeatureEnum::OnlineBooking, false);
    $this->get('/')->assertRedirect(route('login'));
});

it('checks live availability, creates online booking with caution fee, and supports self-service reservation lookup', function () {
    $ctx = setupStorefrontBranch();
    $arrival = Carbon::today()->addDay()->toDateString();
    $departure = Carbon::today()->addDays(3)->toDateString();

    // Check availability API
    $this->getJson(route('public.api.availability', [
        'hotel' => $ctx['hotel']->slug,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        'room_type_id' => $ctx['roomType']->id,
    ]))
        ->assertOk()
        ->assertJsonPath("room_type_availability.{$ctx['roomType']->id}", 1);

    // Create online booking with Refundable Caution Fee + NUBAN
    $res = $this->postJson(route('public.api.bookings.store', $ctx['hotel']->slug), [
        'room_type_id' => $ctx['roomType']->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        'adults' => 2,
        'guest_first_name' => 'Tunde',
        'guest_last_name' => 'Bakare',
        'guest_phone' => '08091112222',
        'guest_email' => 'tunde@example.com',
        'include_caution_fee' => true,
        'refund_bank_name' => 'GTBank',
        'refund_account_number' => '0123456789',
        'refund_account_name' => 'Tunde Bakare',
        'payment_option' => 'pay_at_hotel',
    ])->assertOk();

    $ref = $res->json('reservation_number');
    expect($ref)->not->toBeEmpty();

    $reservation = Reservation::withoutGlobalScopes()->where('reservation_number', $ref)->first();
    expect((float) $reservation->caution_fee_amount)->toBe(50000.0);
    expect($reservation->refund_account_number)->toBe('0123456789');

    // Overlapping second booking for same single room is rejected
    $this->postJson(route('public.api.bookings.store', $ctx['hotel']->slug), [
        'room_type_id' => $ctx['roomType']->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        'guest_first_name' => 'Other',
        'guest_last_name' => 'Guest',
        'guest_phone' => '08093334444',
        'guest_email' => 'other@example.com',
        'payment_option' => 'pay_at_hotel',
    ])->assertStatus(422);

    // Self-service zero-login reservation lookup
    $this->postJson(route('public.api.lookup.reservation', $ctx['hotel']->slug), [
        'reservation_number' => $ref,
        'contact' => 'tunde@example.com',
    ])
        ->assertOk()
        ->assertJsonPath('reservation.reservation_number', $ref)
        ->assertJsonPath('reservation.guest_name', 'Tunde Bakare');
});

it('submits public menu cart orders directly into POS and KDS and respects online_menu_ordering toggle', function () {
    $ctx = setupStorefrontBranch();

    $this->postJson(route('public.api.orders.store', $ctx['hotel']->slug), [
        'guest_name' => 'Adaeze Nwosu',
        'phone' => '08031239999',
        'room_number' => '101',
        'notes' => 'Extra pepper sauce',
        'items' => [
            ['menu_item_id' => $ctx['menuItem']->id, 'quantity' => 2],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('total', 25000);

    expect(PosOrder::withoutGlobalScopes()->where('hotel_id', $ctx['hotel']->id)->count())->toBe(1);

    // Disable online_menu_ordering -> blocked with 403
    $ctx['hotel']->setFeature(HotelFeatureEnum::OnlineMenuOrdering, false);
    $this->postJson(route('public.api.orders.store', $ctx['hotel']->slug), [
        'guest_name' => 'Adaeze Nwosu',
        'phone' => '08031239999',
        'items' => [['menu_item_id' => $ctx['menuItem']->id, 'quantity' => 1]],
    ])->assertStatus(403);
});

it('validates and applies promo codes on online booking and logs attendant calls', function () {
    $ctx = setupStorefrontBranch();

    $promo = \App\Models\PromoCode::create([
        'hotel_id' => $ctx['hotel']->id,
        'code' => 'VIP10',
        'discount_type' => 'percent',
        'discount_value' => 10,
        'min_order_amount' => 10000,
        'is_active' => true,
    ]);

    $this->postJson(route('public.api.promo.validate', $ctx['hotel']->slug), [
        'code' => 'vip10',
        'amount' => 100000,
    ])
        ->assertOk()
        ->assertJsonPath('valid', true)
        ->assertJsonPath('discount_amount', 10000);

    // Book with promo code -> increments used_count
    $this->postJson(route('public.api.bookings.store', $ctx['hotel']->slug), [
        'room_type_id' => $ctx['roomType']->id,
        'arrival_date' => Carbon::today()->addDays(5)->toDateString(),
        'departure_date' => Carbon::today()->addDays(6)->toDateString(),
        'guest_first_name' => 'Kemi',
        'guest_last_name' => 'Ade',
        'guest_phone' => '08051112222',
        'guest_email' => 'kemi@example.com',
        'promo_code' => 'VIP10',
        'payment_option' => 'pay_at_hotel',
    ])->assertOk();

    expect($promo->fresh()->used_count)->toBe(1);

    // Call Attendant from Quick-Dock
    $this->postJson(route('public.api.call-attendant', $ctx['hotel']->slug), [
        'location_label' => 'Table T-5',
        'guest_name' => 'Kemi',
        'request_note' => 'Extra ice bucket please',
    ])->assertOk();

    $this->assertDatabaseHas('attendant_calls', [
        'hotel_id' => $ctx['hotel']->id,
        'location_label' => 'Table T-5',
        'status' => 'pending',
    ]);
});

it('enforces room-type-specific promo codes while allowing general promo codes on all room types', function () {
    $ctx = setupStorefrontBranch();

    $otherRoomType = \App\Models\RoomType::create([
        'hotel_id' => $ctx['hotel']->id,
        'name' => 'Presidential Villa',
        'slug' => 'presidential-villa',
        'base_rate' => 150000,
        'max_occupancy' => 4,
        'is_active' => true,
    ]);

    // Room-type-specific promo code for Presidential Villa only
    \App\Models\PromoCode::create([
        'hotel_id' => $ctx['hotel']->id,
        'room_type_id' => $otherRoomType->id,
        'code' => 'VILLA20',
        'discount_type' => 'percent',
        'discount_value' => 20,
        'min_order_amount' => 0,
        'is_active' => true,
    ]);

    // Rejected for the other room type
    $this->postJson(route('public.api.promo.validate', $ctx['hotel']->slug), [
        'code' => 'VILLA20',
        'amount' => 100000,
        'room_type_id' => $ctx['roomType']->id,
    ])
        ->assertStatus(422)
        ->assertJsonPath('valid', false);

    // Accepted for Presidential Villa
    $this->postJson(route('public.api.promo.validate', $ctx['hotel']->slug), [
        'code' => 'VILLA20',
        'amount' => 150000,
        'room_type_id' => $otherRoomType->id,
    ])
        ->assertOk()
        ->assertJsonPath('valid', true)
        ->assertJsonPath('discount_amount', 30000)
        ->assertJsonPath('room_type_id', $otherRoomType->id);
});

it('supports booking multiple rooms of a room type capped by live availability', function () {
    $ctx = setupStorefrontBranch();

    // Add a second room of the same room type (total = 2)
    \App\Models\Room::create([
        'hotel_id' => $ctx['hotel']->id,
        'room_type_id' => $ctx['roomType']->id,
        'room_number' => '102',
        'floor' => '1',
        'status' => 'available',
    ]);

    $arrival = Carbon::today()->addDays(10)->toDateString();
    $departure = Carbon::today()->addDays(12)->toDateString();

    // Availability reports 2 available
    $this->getJson(route('public.api.availability', [
        'hotel' => $ctx['hotel']->slug,
        'room_type_id' => $ctx['roomType']->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
    ]))
        ->assertOk()
        ->assertJsonPath('available_count', 2);

    // Requesting 3 rooms when only 2 exist is rejected
    $this->postJson(route('public.api.bookings.store', $ctx['hotel']->slug), [
        'room_type_id' => $ctx['roomType']->id,
        'room_count' => 3,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        'guest_first_name' => 'Chidi',
        'guest_last_name' => 'Okafor',
        'guest_phone' => '08071112222',
        'guest_email' => 'chidi@example.com',
        'payment_option' => 'pay_at_hotel',
    ])->assertStatus(422);

    // Booking 2 rooms succeeds and reserves both distinct rooms
    $this->postJson(route('public.api.bookings.store', $ctx['hotel']->slug), [
        'room_type_id' => $ctx['roomType']->id,
        'room_count' => 2,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        'guest_first_name' => 'Chidi',
        'guest_last_name' => 'Okafor',
        'guest_phone' => '08071112222',
        'guest_email' => 'chidi@example.com',
        'include_caution_fee' => false,
        'payment_option' => 'pay_at_hotel',
    ])->assertOk();

    // Now 0 rooms remain for those dates
    $this->getJson(route('public.api.availability', [
        'hotel' => $ctx['hotel']->slug,
        'room_type_id' => $ctx['roomType']->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
    ]))
        ->assertOk()
        ->assertJsonPath('available_count', 0);
});

it('prioritizes clean available rooms, skips maintenance, and releases expired unpaid online holds', function () {
    $ctx = setupStorefrontBranch();

    // Mark original room 101 as dirty, add a maintenance room 102, and a clean available room 103
    $ctx['room']->update(['status' => 'dirty']);

    \App\Models\Room::create([
        'hotel_id' => $ctx['hotel']->id,
        'room_type_id' => $ctx['roomType']->id,
        'room_number' => '102',
        'floor' => '1',
        'status' => 'maintenance',
    ]);

    $cleanRoom = \App\Models\Room::create([
        'hotel_id' => $ctx['hotel']->id,
        'room_type_id' => $ctx['roomType']->id,
        'room_number' => '103',
        'floor' => '1',
        'status' => 'available',
    ]);

    $arrival = Carbon::today()->addDays(15)->toDateString();
    $departure = Carbon::today()->addDays(17)->toDateString();

    // Maintenance room 102 is excluded -> only 2 bookable rooms (101 dirty + 103 available)
    $this->getJson(route('public.api.availability', [
        'hotel' => $ctx['hotel']->slug,
        'room_type_id' => $ctx['roomType']->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
    ]))
        ->assertOk()
        ->assertJsonPath('available_count', 2);

    // Mock Paystack returning a checkout URL for this online hold test
    $this->mock(\App\Services\Payments\PaystackService::class, function ($mock) {
        $mock->shouldReceive('secretKey')->andReturn('sk_test_mock_key');
        $mock->shouldReceive('initialize')->once()->andReturn([
            'authorization_url' => 'https://checkout.paystack.com/test-hold',
            'reference' => 'PSK-TEST-HOLD',
        ]);
    });

    // Booking 1 room auto-assigns the clean available room (103) first
    $resp = $this->postJson(route('public.api.bookings.store', $ctx['hotel']->slug), [
        'room_type_id' => $ctx['roomType']->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        'guest_first_name' => 'Amina',
        'guest_last_name' => 'Bello',
        'guest_phone' => '08081112222',
        'guest_email' => 'amina@example.com',
        'include_caution_fee' => false,
        'payment_option' => 'paystack',
    ])->assertOk()
        ->assertJsonPath('status', 'payment_required');

    $reservation = \App\Models\Reservation::withoutGlobalScopes()
        ->where('reservation_number', $resp->json('reservation_number'))
        ->firstOrFail();

    expect($reservation->room_id)->toBe($cleanRoom->id);
    expect($reservation->hold_expires_at)->not->toBeNull();

    // Expire the unpaid tentative hold -> availability immediately sees 2 free again
    $reservation->update(['hold_expires_at' => Carbon::now()->subMinutes(5)]);

    $this->getJson(route('public.api.availability', [
        'hotel' => $ctx['hotel']->slug,
        'room_type_id' => $ctx['roomType']->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
    ]))
        ->assertOk()
        ->assertJsonPath('available_count', 2);

    // Scheduled cleanup command cancels the expired hold
    $this->artisan('reservations:release-expired-holds')->assertSuccessful();
    expect($reservation->fresh()->status->value)->toBe('cancelled');
});

it('does not place a reservation when Paystack or Flutterwave initialization fails', function () {
    \Illuminate\Support\Facades\Mail::fake();
    $ctx = setupStorefrontBranch();

    $promo = \App\Models\PromoCode::create([
        'hotel_id' => $ctx['hotel']->id,
        'code' => 'FAILSAFE10',
        'discount_type' => 'percentage',
        'discount_value' => 10,
        'is_active' => true,
        'used_count' => 0,
    ]);

    // Ensure Paystack & Flutterwave keys are missing so initialization fails
    config([
        'services.paystack.secret_key' => null,
        'services.flutterwave.secret_key' => null,
    ]);

    $arrival = Carbon::today()->addDays(10)->toDateString();
    $departure = Carbon::today()->addDays(12)->toDateString();

    $this->postJson(route('public.api.bookings.store', $ctx['hotel']->slug), [
        'room_type_id' => $ctx['roomType']->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        'guest_first_name' => 'Tunde',
        'guest_last_name' => 'Bakare',
        'guest_phone' => '08091234567',
        'guest_email' => 'tunde@example.com',
        'promo_code' => 'FAILSAFE10',
        'include_caution_fee' => false,
        'payment_option' => 'paystack',
    ])
        ->assertStatus(422)
        ->assertJsonPath('status', 'booking_failed');

    // Zero reservations, zero folios, promo count restored, zero emails queued
    expect(\App\Models\Reservation::withoutGlobalScopes()->count())->toBe(0);
    expect(\App\Models\Folio::withoutGlobalScopes()->count())->toBe(0);
    expect($promo->fresh()->used_count)->toBe(0);
    \Illuminate\Support\Facades\Mail::assertNothingQueued();

    // Same for Flutterwave failure
    $this->postJson(route('public.api.bookings.store', $ctx['hotel']->slug), [
        'room_type_id' => $ctx['roomType']->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        'guest_first_name' => 'Tunde',
        'guest_last_name' => 'Bakare',
        'guest_phone' => '08091234567',
        'guest_email' => 'tunde@example.com',
        'include_caution_fee' => false,
        'payment_option' => 'flutterwave',
    ])
        ->assertStatus(422)
        ->assertJsonPath('status', 'booking_failed');

    expect(\App\Models\Reservation::withoutGlobalScopes()->count())->toBe(0);
    expect(\App\Models\Folio::withoutGlobalScopes()->count())->toBe(0);

    // Multi-room runtime gateway failure also rolls back BOTH primary and extra child reservations
    \App\Models\Room::create([
        'hotel_id' => $ctx['hotel']->id,
        'room_type_id' => $ctx['roomType']->id,
        'room_number' => '109',
        'floor' => '1',
        'status' => 'available',
    ]);

    $this->mock(\App\Services\Payments\PaystackService::class, function ($mock) {
        $mock->shouldReceive('secretKey')->andReturn('sk_test_live_failure');
        $mock->shouldReceive('initialize')->once()->andThrow(new \RuntimeException('Gateway timeout'));
    });

    $this->postJson(route('public.api.bookings.store', $ctx['hotel']->slug), [
        'room_type_id' => $ctx['roomType']->id,
        'room_count' => 2,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        'guest_first_name' => 'Tunde',
        'guest_last_name' => 'Bakare',
        'guest_phone' => '08091234567',
        'guest_email' => 'tunde@example.com',
        'promo_code' => 'FAILSAFE10',
        'include_caution_fee' => false,
        'payment_option' => 'paystack',
    ])
        ->assertStatus(422)
        ->assertJsonPath('status', 'booking_failed');

    expect(\App\Models\Reservation::withoutGlobalScopes()->count())->toBe(0);
    expect(\App\Models\Folio::withoutGlobalScopes()->count())->toBe(0);
    expect($promo->fresh()->used_count)->toBe(0);
    \Illuminate\Support\Facades\Mail::assertNothingQueued();

    // Verify all 3 failed online payment attempts were recorded in System Activity Logs for this branch
    $failureLogs = \App\Models\Log::withoutGlobalScopes()
        ->where('hotel_id', $ctx['hotel']->id)
        ->where('log', 'like', '%Online booking payment failed%')
        ->get();

    expect($failureLogs->count())->toBe(3);
    expect($failureLogs->last()->log)->toContain('Gateway timeout');
});

