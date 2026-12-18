<?php

use App\Enums\HotelFeatureEnum;
use App\Enums\RoleEnums;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Folio;
use App\Models\Guest;
use App\Models\Hotel;
use App\Models\Invoice;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\Payment;
use App\Models\PosOrder;
use App\Models\PosOrderItem;
use App\Models\PosOutlet;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function setupCompletionFixtures(): array
{
    $hotel = Hotel::create([
        'name' => 'Lagos Victoria Suites',
        'slug' => 'lagos-victoria-suites',
        'email' => 'info@victoriasuites.ng',
        'phone' => '+2348011112222',
        'tax_id' => 'FIRS-123456',
        'vat_rate_bps' => 750,
        'service_charge_rate_bps' => 1000,
        'consumption_tax_rate_bps' => 500,
        'is_active' => true,
        'payment_gateway_config' => [
            'paystack_secret_key' => 'sk_test_paystack_secret',
            'flutterwave_secret_key' => 'FLWSECK_TEST-secret',
            'flutterwave_webhook_hash' => 'flw_secret_hash_123',
        ],
        'sms_config' => [
            'provider' => 'log',
            'sender_id' => 'VictoriaHtl',
        ],
    ]);

    $admin = User::factory()->create([
        'role' => RoleEnums::SuperAdministrator->value,
        'current_hotel_id' => $hotel->id,
        'status' => 'active',
    ]);

    $roomType = RoomType::create([
        'hotel_id' => $hotel->id,
        'name' => 'Deluxe King',
        'slug' => 'deluxe-king',
        'base_rate' => 50000,
        'max_occupancy' => 2,
        'is_active' => true,
    ]);

    $room = Room::create([
        'hotel_id' => $hotel->id,
        'room_type_id' => $roomType->id,
        'room_number' => '201',
        'floor' => '2',
        'status' => 'occupied',
    ]);

    $guest = Guest::create([
        'hotel_id' => $hotel->id,
        'first_name' => 'Chidi',
        'last_name' => 'Okafor',
        'phone' => '08031234567',
        'email' => 'chidi@example.com',
        'id_type' => 'nin',
        'id_number' => '12345678901',
    ]);

    $reservation = Reservation::create([
        'hotel_id' => $hotel->id,
        'guest_id' => $guest->id,
        'room_type_id' => $roomType->id,
        'room_id' => $room->id,
        'reservation_number' => 'RES-261126-TEST',
        'status' => 'checked_in',
        'source' => 'walk_in',
        'arrival_date' => Carbon::today()->toDateString(),
        'departure_date' => Carbon::today()->addDays(2)->toDateString(),
        'adults' => 1,
        'children' => 0,
        'rate_applied' => 50000,
    ]);

    $folio = Folio::create([
        'hotel_id' => $hotel->id,
        'reservation_id' => $reservation->id,
        'guest_id' => $guest->id,
        'folio_number' => 'FOL-202611-0001',
        'status' => 'open',
        'opened_at' => now(),
    ]);

    return compact('hotel', 'admin', 'roomType', 'room', 'guest', 'reservation', 'folio');
}

it('persists per-hotel feature toggles and blocks disabled routes', function () {
    $ctx = setupCompletionFixtures();
    $this->actingAs($ctx['admin']);

    // Disable refunds_discounts & cashier_reconciliation
    $this->post(route('admin.settings.features'), [
        'features' => [
            'refunds_discounts' => false,
            'cashier_reconciliation' => false,
            'paystack' => true,
        ],
    ])->assertRedirect();

    $ctx['hotel']->refresh();
    expect($ctx['hotel']->hasFeature(HotelFeatureEnum::RefundsDiscounts))->toBeFalse();
    expect($ctx['hotel']->hasFeature(HotelFeatureEnum::CashierReconciliation))->toBeFalse();
    expect($ctx['hotel']->hasFeature(HotelFeatureEnum::Paystack))->toBeTrue();

    // JSON request to disabled feature returns 403
    $this->getJson(route('billing.reconciliation.index'))->assertStatus(403);
    $this->postJson(route('billing.folios.discount', $ctx['folio']->id), [
        'amount' => 5000,
        'reason' => 'VIP discount',
    ])->assertStatus(403);

    // Re-enable and verify access is restored
    $ctx['hotel']->setFeature(HotelFeatureEnum::CashierReconciliation, true);
    $this->get(route('billing.reconciliation.index'))->assertOk();
});

it('processes signed paystack and flutterwave webhooks idempotently and respects feature toggles', function () {
    $ctx = setupCompletionFixtures();

    // Paystack valid webhook
    $psPayload = [
        'event' => 'charge.success',
        'data' => [
            'reference' => 'PSK-TEST-REF-001',
            'amount' => 2500000, // 25,000 NGN in kobo
            'metadata' => [
                'hotel_id' => $ctx['hotel']->id,
                'folio_id' => $ctx['folio']->id,
            ],
        ],
    ];
    $rawPs = json_encode($psPayload);
    $psSig = hash_hmac('sha512', $rawPs, 'sk_test_paystack_secret');

    $this->call('POST', '/paystack/webhook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => $psSig,
    ], $rawPs)->assertOk();

    // Replay same webhook -> idempotent (still 1 payment)
    $this->call('POST', '/paystack/webhook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => $psSig,
    ], $rawPs)->assertOk();

    expect(Payment::where('reference', 'PSK-TEST-REF-001')->count())->toBe(1);
    expect((float) Payment::where('reference', 'PSK-TEST-REF-001')->first()->amount)->toBe(25000.0);

    // Invalid signature rejected
    $this->call('POST', '/paystack/webhook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_PAYSTACK_SIGNATURE' => 'bad-sig',
    ], $rawPs)->assertStatus(401);

    // Flutterwave valid webhook
    $flwPayload = [
        'event' => 'charge.completed',
        'data' => [
            'status' => 'successful',
            'tx_ref' => 'FLW-TEST-REF-001',
            'amount' => 15000,
        ],
        'meta_data' => [
            'hotel_id' => $ctx['hotel']->id,
            'folio_id' => $ctx['folio']->id,
        ],
    ];

    $this->postJson('/flw-webhook', $flwPayload, [
        'verif-hash' => 'flw_secret_hash_123',
    ])->assertOk();

    expect(Payment::where('reference', 'FLW-TEST-REF-001')->count())->toBe(1);

    // Disable Flutterwave -> webhook rejected with 403
    $ctx['hotel']->setFeature(HotelFeatureEnum::Flutterwave, false);
    $this->postJson('/flw-webhook', $flwPayload, [
        'verif-hash' => 'flw_secret_hash_123',
    ])->assertStatus(403);
});

it('exports invoice PDF and PDF/Excel reports and blocks them when disabled', function () {
    $ctx = setupCompletionFixtures();
    $this->actingAs($ctx['admin']);

    $invoice = (new \App\Actions\Billing\GenerateInvoiceAction())->execute($ctx['folio']);

    $this->get(route('billing.invoices.pdf', $invoice->id))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->get(route('reports.export', ['report' => 'daily-revenue', 'format' => 'pdf']))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->get(route('reports.export', ['report' => 'occupancy', 'format' => 'excel']))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.ms-excel; charset=UTF-8');

    // Disable pdf_excel_exports
    $ctx['hotel']->setFeature(HotelFeatureEnum::PdfExcelExports, false);
    $this->getJson(route('billing.invoices.pdf', $invoice->id))->assertStatus(403);
    $this->getJson(route('reports.export', ['report' => 'daily-revenue', 'format' => 'pdf']))->assertStatus(403);
});

it('supports POS split billing by guest count and by items', function () {
    $ctx = setupCompletionFixtures();
    $this->actingAs($ctx['admin']);

    $outlet = PosOutlet::create([
        'hotel_id' => $ctx['hotel']->id,
        'name' => 'Main Restaurant',
        'type' => 'restaurant',
        'is_active' => true,
    ]);

    $category = MenuCategory::create([
        'pos_outlet_id' => $outlet->id,
        'name' => 'Mains',
    ]);

    $item = MenuItem::create([
        'menu_category_id' => $category->id,
        'name' => 'Jollof Rice',
        'price' => 10000,
        'is_available' => true,
    ]);

    $order = PosOrder::create([
        'hotel_id' => $ctx['hotel']->id,
        'pos_outlet_id' => $outlet->id,
        'order_number' => 'POS-0001',
        'status' => 'open',
        'opened_by' => $ctx['admin']->id,
        'opened_at' => now(),
    ]);

    $orderItem = PosOrderItem::create([
        'pos_order_id' => $order->id,
        'menu_item_id' => $item->id,
        'quantity' => 2,
        'unit_price' => 10000,
        'total_price' => 20000,
        'status' => 'new',
    ]);

    // Split by 2 guests -> settles 10,000 leaving 10,000 open
    $this->post(route('pos.orders.split-settle', $order->id), [
        'mode' => 'guests',
        'guest_count' => 2,
        'method' => 'cash',
    ])->assertRedirect();

    $order->refresh();
    expect((float) $order->balance())->toBe(10000.0);

    // Disable pos_split_bill -> blocked
    $ctx['hotel']->setFeature(HotelFeatureEnum::PosSplitBill, false);
    $this->postJson(route('pos.orders.split-settle', $order->id), [
        'mode' => 'items',
        'item_ids' => [$orderItem->id],
        'method' => 'cash',
    ])->assertStatus(403);
});

it('handles stay extension, early checkout, registration card, nightly posting, discounts, refunds, reconciliation, SMS, and HR docs', function () {
    Storage::fake('public');
    $ctx = setupCompletionFixtures();
    $this->actingAs($ctx['admin']);

    // Extend stay by 2 nights
    $newDep = Carbon::today()->addDays(4)->toDateString();
    $this->post(route('frontdesk.reservations.extend', $ctx['reservation']->id), [
        'new_departure_date' => $newDep,
        'reason' => 'Business extension',
    ])->assertRedirect();

    expect($ctx['reservation']->fresh()->departure_date->toDateString())->toBe($newDep);

    // Registration card PDF
    $this->get(route('frontdesk.reservations.registration-card', $ctx['reservation']->id))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    // Nightly room charge command (idempotent)
    Artisan::call('hotel:post-nightly-charges', ['--date' => Carbon::today()->toDateString()]);
    $countAfterFirst = $ctx['folio']->items()->count();
    Artisan::call('hotel:post-nightly-charges', ['--date' => Carbon::today()->toDateString()]);
    expect($ctx['folio']->items()->count())->toBe($countAfterFirst);

    // Discount, Payment & Refund
    $this->post(route('billing.folios.discount', $ctx['folio']->id), [
        'amount' => 5000,
        'reason' => 'Loyalty discount',
    ])->assertRedirect();

    $this->post(route('billing.folios.payments.store', $ctx['folio']->id), [
        'amount' => 10000,
        'method' => 'bank_transfer',
    ])->assertRedirect();

    $this->post(route('billing.folios.refund', $ctx['folio']->id), [
        'amount' => 2000,
        'method' => 'bank_transfer',
        'reason' => 'Overpayment refund',
    ])->assertRedirect();

    expect($ctx['folio']->payments()->where('amount', '<', 0)->count())->toBe(1);

    // Cashier reconciliation
    $this->post(route('billing.reconciliation.store'), [
        'shift_date' => Carbon::today()->toDateString(),
        'actual_cash' => 10000,
        'actual_pos_card' => 20000,
        'actual_transfer' => 5000,
        'notes' => 'Evening handover',
    ])->assertRedirect();

    $this->assertDatabaseHas('cashier_reconciliations', [
        'hotel_id' => $ctx['hotel']->id,
        'notes' => 'Evening handover',
    ]);

    // SMS Confirmation
    $this->post(route('frontdesk.reservations.sms', $ctx['reservation']->id))->assertRedirect();

    // HR Employee Document Upload & Delete
    $dept = Department::create(['hotel_id' => $ctx['hotel']->id, 'name' => 'Front Desk']);
    $emp = Employee::create([
        'hotel_id' => $ctx['hotel']->id,
        'department_id' => $dept->id,
        'first_name' => 'Amina',
        'last_name' => 'Bello',
        'phone' => '08099998888',
        'bank_name' => 'GTBank',
        'bank_account_number' => '0123456789',
        'employment_date' => now()->toDateString(),
        'employment_status' => 'active',
        'job_title' => 'Receptionist',
        'base_salary' => 120000,
    ]);

    $this->post(route('hr.employees.documents.store', $emp->id), [
        'title' => 'Signed Offer Letter',
        'document_type' => 'contract',
        'file' => UploadedFile::fake()->create('offer.pdf', 100, 'application/pdf'),
    ])->assertRedirect();

    $doc = $emp->documents()->first();
    expect($doc)->not->toBeNull();
    Storage::disk('public')->assertExists($doc->file_path);

    $this->delete(route('hr.employees.documents.destroy', [$emp->id, $doc->id]))->assertRedirect();
    expect($emp->documents()->count())->toBe(0);
});

it('updates room type base rate directly in naira without kobo conversion', function () {
    $ctx = setupCompletionFixtures();
    $this->actingAs($ctx['admin']);

    $this->put(route('frontdesk.room-types.update', $ctx['roomType']->id), [
        'name' => 'Deluxe King Updated',
        'description' => 'Updated rate in Naira',
        'base_rate' => 75000,
        'max_occupancy' => 2,
        'amenities' => ['AC', 'Wi-Fi'],
        'is_active' => true,
    ])->assertRedirect();

    $ctx['roomType']->refresh();
    expect($ctx['roomType']->name)->toBe('Deluxe King Updated');
    expect((float) $ctx['roomType']->base_rate)->toBe(75000.0);
});

it('skips nightly room charge posting when stay nights are already billed or paid upfront', function () {
    $ctx = setupCompletionFixtures();
    $hotel = $ctx['hotel'];
    $hotel->setFeature(HotelFeatureEnum::NightlyAutoPosting, true);

    // Case 1: 3-night stay already billed upfront on the folio (e.g. paid ahead of time)
    $arrival = Carbon::today('Africa/Lagos');
    $ctx['reservation']->update([
        'status' => \App\Enums\ReservationStatusEnum::CheckedIn->value,
        'arrival_date' => $arrival->toDateString(),
        'departure_date' => $arrival->copy()->addDays(3)->toDateString(),
    ]);

    app(\App\Actions\Billing\PostFolioChargeAction::class)->execute($ctx['folio'], [
        'description' => 'Room Charge - Deluxe King (3 nights)',
        'source_type' => \App\Enums\FolioItemSourceEnum::RoomCharge,
        'source_reference_type' => Reservation::class,
        'source_reference_id' => $ctx['reservation']->id,
        'quantity' => 3,
        'unit_price' => 50000,
    ], applyTaxes: true);

    $initialItemCount = $ctx['folio']->items()->count();

    // Running nightly audit for Night 1, Night 2, and Night 3 must NOT double-charge
    Artisan::call('hotel:post-nightly-charges', ['--date' => $arrival->toDateString()]);
    Artisan::call('hotel:post-nightly-charges', ['--date' => $arrival->copy()->addDay()->toDateString()]);
    Artisan::call('hotel:post-nightly-charges', ['--date' => $arrival->copy()->addDays(2)->toDateString()]);

    expect($ctx['folio']->items()->count())->toBe($initialItemCount);

    // Case 2: Folio with 0 upfront room charges (night-by-night billing) DOES get Night 1 posted once
    $ctx['folio']->items()->delete();
    Artisan::call('hotel:post-nightly-charges', ['--date' => $arrival->toDateString()]);
    $afterNightOne = $ctx['folio']->items()->where('source_type', \App\Enums\FolioItemSourceEnum::RoomCharge->value)->count();
    expect($afterNightOne)->toBe(1);

    // Repeating for Night 1 remains idempotent
    Artisan::call('hotel:post-nightly-charges', ['--date' => $arrival->toDateString()]);
    expect($ctx['folio']->items()->where('source_type', \App\Enums\FolioItemSourceEnum::RoomCharge->value)->count())->toBe(1);
});

it('calculates cashier reconciliation expected totals accurately by enum method and scopes to each receptionist', function () {
    $ctx = setupCompletionFixtures();
    $hotel = $ctx['hotel'];
    $hotel->setFeature(HotelFeatureEnum::CashierReconciliation, true);

    $recepA = User::factory()->create(['role' => 'front desk', 'current_hotel_id' => $hotel->id, 'name' => 'Receptionist A']);
    $recepB = User::factory()->create(['role' => 'front desk', 'current_hotel_id' => $hotel->id, 'name' => 'Receptionist B']);

    $today = Carbon::today('Africa/Lagos')->toDateString();

    // Receptionist A collects ₦20,000 Cash
    \App\Models\Payment::create([
        'hotel_id' => $hotel->id,
        'folio_id' => $ctx['folio']->id,
        'payment_number' => 'PMT-REC-A1',
        'method' => \App\Enums\PaymentMethodEnum::Cash->value,
        'amount' => 20000,
        'received_by' => $recepA->id,
        'received_at' => Carbon::today('Africa/Lagos')->setHour(10),
    ]);

    // Receptionist B collects ₦15,000 Bank Transfer + ₦10,000 POS Card on the same folio
    \App\Models\Payment::create([
        'hotel_id' => $hotel->id,
        'folio_id' => $ctx['folio']->id,
        'payment_number' => 'PMT-REC-B1',
        'method' => \App\Enums\PaymentMethodEnum::BankTransfer->value,
        'amount' => 15000,
        'bank_name' => 'GTBank',
        'reference' => 'TRF-12345',
        'received_by' => $recepB->id,
        'received_at' => Carbon::today('Africa/Lagos')->setHour(16),
    ]);
    \App\Models\Payment::create([
        'hotel_id' => $hotel->id,
        'folio_id' => $ctx['folio']->id,
        'payment_number' => 'PMT-REC-B2',
        'method' => \App\Enums\PaymentMethodEnum::CardTerminal->value,
        'amount' => 10000,
        'reference' => 'POS-99999',
        'received_by' => $recepB->id,
        'received_at' => Carbon::today('Africa/Lagos')->setHour(17),
    ]);

    // Receptionist B submits their shift reconciliation (must ONLY match Receptionist B's ₦25,000)
    $this->actingAs($recepB)
        ->post(route('billing.reconciliation.store'), [
            'shift_date' => $today,
            'cashier_id' => $recepA->id, // Non-manager cannot spoof another cashier
            'actual_cash' => 0,
            'actual_pos_card' => 10000,
            'actual_transfer' => 15000,
            'notes' => 'Evening shift closed cleanly',
        ])
        ->assertRedirect();

    $recB = \App\Models\CashierReconciliation::where('cashier_id', $recepB->id)->latest('id')->first();
    expect($recB)->not->toBeNull();
    expect((float) $recB->expected_cash)->toBe(0.0);
    expect((float) $recB->expected_pos_card)->toBe(10000.0);
    expect((float) $recB->expected_transfer)->toBe(15000.0);
    expect((float) $recB->variance)->toBe(0.0);

    // Admin can reconcile for Receptionist A specifically and sees ₦20,000 expected cash
    $this->actingAs($ctx['admin'])
        ->post(route('billing.reconciliation.store'), [
            'shift_date' => $today,
            'cashier_id' => $recepA->id,
            'actual_cash' => 20000,
            'actual_pos_card' => 0,
            'actual_transfer' => 0,
            'notes' => 'Verified morning shift',
        ])
        ->assertRedirect();

    $recA = \App\Models\CashierReconciliation::where('cashier_id', $recepA->id)->latest('id')->first();
    expect($recA)->not->toBeNull();
    expect((float) $recA->expected_cash)->toBe(20000.0);
    expect((float) $recA->expected_pos_card)->toBe(0.0);
    expect((float) $recA->expected_transfer)->toBe(0.0);
    expect((float) $recA->variance)->toBe(0.0);
});
