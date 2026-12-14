<?php

use App\Enums\ReservationSourceEnum;
use App\Enums\ReservationStatusEnum;
use App\Models\Folio;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function setupWebhookFixtures(): array
{
    $hotel = Hotel::create([
        'name' => 'Secure Pay Hotel',
        'slug' => 'secure-pay-hotel',
        'currency_code' => 'NGN',
        'is_active' => true,
        // Intentionally NO DB payment_gateway_config — must use .env / config('services.*')
    ]);

    $roomType = RoomType::create([
        'hotel_id' => $hotel->id,
        'name' => 'Deluxe Suite',
        'slug' => 'deluxe-suite',
        'base_rate' => 50000,
        'max_occupancy' => 2,
        'is_active' => true,
    ]);

    $room = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '301',
        'floor' => '3',
        'status' => 'available',
    ]);

    $guest = Guest::create([
        'hotel_id' => $hotel->id,
        'first_name' => 'Ada',
        'last_name' => 'Obi',
        'email' => 'ada@example.com',
        'phone' => '+2348012340000',
    ]);

    $reservation = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'room_type_id' => $roomType->id,
        'room_id' => $room->id,
        'reservation_number' => 'RES-PAY-001',
        'arrival_date' => Carbon::today()->addDay()->toDateString(),
        'departure_date' => Carbon::today()->addDays(2)->toDateString(),
        'hold_expires_at' => Carbon::now()->addMinutes(20),
        'adults' => 1,
        'children' => 0,
        'status' => ReservationStatusEnum::Tentative->value,
        'source' => ReservationSourceEnum::Online->value,
        'rate_applied' => 50000,
    ]);

    $folio = Folio::create([
        'hotel_id' => $hotel->id,
        'reservation_id' => $reservation->id,
        'guest_id' => $guest->id,
        'folio_number' => 'FOL-PAY-001',
        'status' => 'open',
        'opened_at' => now(),
    ]);

    return compact('hotel', 'reservation', 'folio');
}

it('settles paystack webhook using .env config keys, clears hold expiry, and blocks duplicate retries', function () {
    $ctx = setupWebhookFixtures();
    $secret = 'sk_live_env_paystack_secret_123';
    config(['services.paystack.secret_key' => $secret]);

    $payload = [
        'event' => 'charge.success',
        'data' => [
            'reference' => 'PSK-ENV-UNIQUE-01',
            'amount' => 5000000, // 50,000 NGN in kobo
            'currency' => 'NGN',
            'metadata' => [
                'hotel_id' => $ctx['hotel']->id,
                'folio_id' => $ctx['folio']->id,
            ],
        ],
    ];

    $raw = json_encode($payload);
    $validSig = hash_hmac('sha512', $raw, $secret);

    // 1. Invalid signature is rejected with 401
    $this->postJson(route('webhooks.paystack'), $payload, ['x-paystack-signature' => 'invalid-sig'])
        ->assertStatus(401);

    // 2. Valid signature settles payment, confirms reservation, and clears hold_expires_at
    $this->call('POST', route('webhooks.paystack'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => $validSig,
    ], $raw)->assertOk()->assertJson(['status' => 'processed']);

    expect(Payment::where('reference', 'PSK-ENV-UNIQUE-01')->count())->toBe(1);
    expect($ctx['reservation']->fresh()->status)->toBe(ReservationStatusEnum::Confirmed);
    expect($ctx['reservation']->fresh()->hold_expires_at)->toBeNull();

    // 3. Duplicate webhook retry is safely ignored (idempotent)
    $this->call('POST', route('webhooks.paystack'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => $validSig,
    ], $raw)->assertOk()->assertJson(['status' => 'duplicate']);

    expect(Payment::where('reference', 'PSK-ENV-UNIQUE-01')->count())->toBe(1);

    // 4. DB unique index also blocks raw duplicate insert at the database layer
    expect(fn () => Payment::create([
        'hotel_id' => $ctx['hotel']->id,
        'folio_id' => $ctx['folio']->id,
        'payment_number' => 'PAY-DUP-999',
        'method' => 'paystack',
        'amount' => 50000,
        'reference' => 'PSK-ENV-UNIQUE-01',
        'received_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('settles flutterwave webhook using .env secret_hash, rejects currency or tenant spoofing, and blocks duplicates', function () {
    $ctx = setupWebhookFixtures();
    $hash = 'flw_env_secret_hash_456';
    config(['services.flutterwave.secret_hash' => $hash]);

    // 1. Cross-tenant tampering (wrong hotel_id in metadata) is rejected with 403
    $tamperedPayload = [
        'event' => 'charge.completed',
        'data' => [
            'status' => 'successful',
            'tx_ref' => 'FLW-TAMPER-01',
            'amount' => 50000,
            'currency' => 'NGN',
            'meta' => [
                'hotel_id' => 99999,
                'folio_id' => $ctx['folio']->id,
            ],
        ],
    ];
    $this->postJson(route('webhooks.flutterwave'), $tamperedPayload, ['verif-hash' => $hash])
        ->assertStatus(403);

    // 2. Currency spoofing (USD instead of NGN) is rejected with 422
    $wrongCurrencyPayload = [
        'event' => 'charge.completed',
        'data' => [
            'status' => 'successful',
            'tx_ref' => 'FLW-USD-01',
            'amount' => 50000,
            'currency' => 'USD',
            'meta' => [
                'hotel_id' => $ctx['hotel']->id,
                'folio_id' => $ctx['folio']->id,
            ],
        ],
    ];
    $this->postJson(route('webhooks.flutterwave'), $wrongCurrencyPayload, ['verif-hash' => $hash])
        ->assertStatus(422);

    // 3. Valid Flutterwave webhook settles once and ignores duplicate retry
    $validPayload = [
        'event' => 'charge.completed',
        'data' => [
            'status' => 'successful',
            'tx_ref' => 'FLW-ENV-UNIQUE-01',
            'amount' => 50000,
            'currency' => 'NGN',
            'meta' => [
                'hotel_id' => $ctx['hotel']->id,
                'folio_id' => $ctx['folio']->id,
            ],
        ],
    ];

    $this->postJson(route('webhooks.flutterwave'), $validPayload, ['verif-hash' => 'wrong-hash'])
        ->assertStatus(401);

    $this->postJson(route('webhooks.flutterwave'), $validPayload, ['verif-hash' => $hash])
        ->assertOk()
        ->assertJson(['status' => 'processed']);

    $this->postJson(route('webhooks.flutterwave'), $validPayload, ['verif-hash' => $hash])
        ->assertOk()
        ->assertJson(['status' => 'duplicate']);

    expect(Payment::where('reference', 'FLW-ENV-UNIQUE-01')->count())->toBe(1);
});

it('verifies Paystack callback server-to-server, records payment immediately, confirms reservation, and stays idempotent with webhooks', function () {
    \Illuminate\Support\Facades\Mail::fake();
    $ctx = setupWebhookFixtures();
    $secret = 'sk_test_callback_verify_999';
    config(['services.paystack.secret_key' => $secret]);

    $ref = "PSK-{$ctx['hotel']->id}-FOL{$ctx['folio']->id}-CB01";

    \Illuminate\Support\Facades\Http::fake([
        'https://api.paystack.co/transaction/verify/*' => \Illuminate\Support\Facades\Http::response([
            'status' => true,
            'message' => 'Verification successful',
            'data' => [
                'status' => 'success',
                'reference' => $ref,
                'amount' => 5000000, // ₦50,000 in kobo
                'currency' => 'NGN',
                'metadata' => [
                    'hotel_id' => $ctx['hotel']->id,
                    'folio_id' => $ctx['folio']->id,
                ],
            ],
        ], 200),
    ]);

    // 1. Guest returns from Paystack -> callback verifies & records payment immediately
    $this->postJson(route('public.api.bookings.verify-payment', $ctx['hotel']->slug), [
        'reference' => $ref,
    ])
        ->assertOk()
        ->assertJsonPath('status', 'paid')
        ->assertJsonPath('already_settled', false)
        ->assertJsonPath('amount_paid', 50000);

    expect(Payment::withoutGlobalScopes()->where('reference', $ref)->count())->toBe(1);
    expect($ctx['reservation']->fresh()->status)->toBe(ReservationStatusEnum::Confirmed);
    expect($ctx['reservation']->fresh()->hold_expires_at)->toBeNull();
    \Illuminate\Support\Facades\Mail::assertQueued(\App\Mail\BookingConfirmationMail::class, 1);

    // 2. Subsequent Paystack webhook for the exact same reference is safely ignored (no duplicate payment!)
    $webhookPayload = [
        'event' => 'charge.success',
        'data' => [
            'reference' => $ref,
            'amount' => 5000000,
            'currency' => 'NGN',
            'metadata' => [
                'hotel_id' => $ctx['hotel']->id,
                'folio_id' => $ctx['folio']->id,
            ],
        ],
    ];
    $raw = json_encode($webhookPayload);
    $sig = hash_hmac('sha512', $raw, $secret);

    $this->call('POST', route('webhooks.paystack'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => $sig,
    ], $raw)
        ->assertOk()
        ->assertJson(['status' => 'duplicate']);

    expect(Payment::withoutGlobalScopes()->where('reference', $ref)->count())->toBe(1);
});
