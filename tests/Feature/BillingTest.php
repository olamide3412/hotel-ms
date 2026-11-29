<?php

use App\Actions\Billing\GenerateInvoiceAction;
use App\Actions\Billing\PostFolioChargeAction;
use App\Actions\Billing\RecordPaymentAction;
use App\Actions\Billing\VoidFolioItemAction;
use App\Actions\Booking\CreateReservationAction;
use App\Enums\FolioItemSourceEnum;
use App\Enums\FolioStatusEnum;
use App\Enums\PaymentMethodEnum;
use App\Models\Folio;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\HotelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(HotelSeeder::class);
});

test('auto-creates folio with initial room charge and nigerian taxes on reservation', function () {
    $hotel = Hotel::first();
    $admin = User::first();
    $roomType = RoomType::first();
    $room = Room::where('room_type_id', $roomType->id)->first();

    $this->actingAs($admin);

    $createAction = new CreateReservationAction();
    $nights = 2;
    $reservation = $createAction->execute([
        'room_type_id' => $roomType->id,
        'room_id' => $room->id,
        'guest_first_name' => 'Folio',
        'guest_last_name' => 'Tester',
        'guest_phone' => '+2348033334444',
        'arrival_date' => Carbon::today()->toDateString(),
        'departure_date' => Carbon::today()->addDays($nights)->toDateString(),
        'rate_applied_kobo' => 5000000, // ₦50,000 / night
    ], $hotel);

    // Verify Folio was automatically created
    $folio = $reservation->folio;
    expect($folio)->toBeInstanceOf(Folio::class);
    expect($folio->status)->toBe(FolioStatusEnum::Open);
    expect($folio->guest_id)->toBe($reservation->guest_id);

    // Verify initial room charges posted:
    // Base amount: 2 nights * ₦50,000 = ₦100,000 (10,000,000 kobo)
    // SC (10%): ₦10,000 (1,000,000 kobo)
    // VAT (7.5%): ₦7,500 (750,000 kobo)
    // Consumption Tax (5%): ₦5,000 (500,000 kobo)
    // Total charges: ₦122,500 (12,250,000 kobo)
    expect($folio->totalChargesKobo())->toBe(12250000);
    expect($folio->totalPaymentsKobo())->toBe(0);
    expect($folio->balanceKobo())->toBe(12250000);
    expect($folio->isSettled())->toBeFalse();
});

test('posts manual charge, records multiple payment methods, and settles folio', function () {
    $hotel = Hotel::first();
    $admin = User::first();
    $roomType = RoomType::first();
    $room = Room::where('room_type_id', $roomType->id)->first();

    $this->actingAs($admin);

    $createAction = new CreateReservationAction();
    $reservation = $createAction->execute([
        'room_type_id' => $roomType->id,
        'room_id' => $room->id,
        'guest_first_name' => 'Billing',
        'guest_last_name' => 'Settler',
        'guest_phone' => '+2348055556666',
        'arrival_date' => Carbon::today()->toDateString(),
        'departure_date' => Carbon::today()->addDays(1)->toDateString(),
        'rate_applied_kobo' => 2000000, // ₦20,000
    ], $hotel);

    $folio = $reservation->folio;

    // 1. Post a laundry charge without taxes: ₦5,000 (500,000 kobo)
    $postCharge = new PostFolioChargeAction();
    $laundryItem = $postCharge->execute($folio, [
        'description' => 'Guest Dry Cleaning',
        'source_type' => FolioItemSourceEnum::Laundry,
        'quantity' => 1,
        'unit_price_kobo' => 500000,
    ], applyTaxes: false);

    expect($laundryItem->amount_kobo)->toBe(500000);

    // 2. Total charges check
    // ₦20,000 room + 10% SC (2,000) + 7.5% VAT (1,500) + 5% CT (1,000) = ₦24,500
    // + ₦5,000 laundry = ₦29,500 (2,950,000 kobo)
    expect($folio->totalChargesKobo())->toBe(2950000);

    // 3. Record Part Payment 1: Cash ₦10,000 (1,000,000 kobo)
    $recordPayment = new RecordPaymentAction();
    $recordPayment->execute($folio, [
        'method' => PaymentMethodEnum::Cash,
        'amount_kobo' => 1000000,
        'notes' => 'Cash received at reception',
    ]);

    expect($folio->totalPaymentsKobo())->toBe(1000000);
    expect($folio->balanceKobo())->toBe(1950000);

    // 4. Record Part Payment 2: Bank Transfer ₦10,000 (1,000,000 kobo)
    $recordPayment->execute($folio, [
        'method' => PaymentMethodEnum::BankTransfer,
        'amount_kobo' => 1000000,
        'bank_name' => 'Zenith Bank',
        'reference' => 'NIP-0099887722',
    ]);

    expect($folio->totalPaymentsKobo())->toBe(2000000);
    expect($folio->balanceKobo())->toBe(950000);

    // 5. Record Final Payment: POS Card Terminal ₦9,500 (950,000 kobo)
    $recordPayment->execute($folio, [
        'method' => PaymentMethodEnum::CardTerminal,
        'amount_kobo' => 950000,
        'reference' => 'STAN-129482',
    ]);

    expect($folio->totalPaymentsKobo())->toBe(2950000);
    expect($folio->balanceKobo())->toBe(0);
    expect($folio->isSettled())->toBeTrue();

    // 6. Generate Invoice
    $generateInvoice = new GenerateInvoiceAction();
    $invoice = $generateInvoice->execute($folio);

    expect($invoice->total_kobo)->toBe(2950000);
    expect($invoice->total_paid_kobo)->toBe(2950000);
    expect($invoice->balance_kobo)->toBe(0);
    expect($invoice->status)->toBe('paid');
});

test('voiding a charge item reverses it and its attached taxes', function () {
    $hotel = Hotel::first();
    $admin = User::first();
    $this->actingAs($admin);

    $month = Carbon::now()->format('Ym');
    $folio = Folio::create([
        'hotel_id' => $hotel->id,
        'guest_id' => \App\Models\Guest::first()->id,
        'folio_number' => "FOL-TEST-{$month}-0099",
        'status' => FolioStatusEnum::Open->value,
        'opened_at' => Carbon::now(),
    ]);

    // Post a charge with taxes: ₦10,000 (1,000,000 kobo)
    $postCharge = new PostFolioChargeAction();
    $item = $postCharge->execute($folio, [
        'description' => 'VIP Airport Shuttle',
        'source_type' => FolioItemSourceEnum::Misc,
        'quantity' => 1,
        'unit_price_kobo' => 1000000,
    ], applyTaxes: true);

    // ₦10,000 + 10% SC (1,000) + 7.5% VAT (750) + 5% CT (500) = ₦12,250 (1,225,000 kobo)
    expect($folio->totalChargesKobo())->toBe(1225000);

    // Void the charge
    $voidAction = new VoidFolioItemAction();
    $voidAction->execute($folio, $item, 'Customer cancelled shuttle service');

    // Charges should now be zero because parent item and attached tax items were voided
    expect($folio->totalChargesKobo())->toBe(0);
    expect($item->fresh()->is_void)->toBeTrue();
    expect($item->fresh()->void_reason)->toBe('Customer cancelled shuttle service');
});
