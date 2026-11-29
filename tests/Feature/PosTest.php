<?php

use App\Actions\Booking\CheckInGuestAction;
use App\Actions\Booking\CreateReservationAction;
use App\Actions\Pos\AddPosOrderItemAction;
use App\Actions\Pos\CreatePosOrderAction;
use App\Actions\Pos\FireToKitchenAction;
use App\Actions\Pos\SettlePosOrderAction;
use App\Enums\PosOrderItemStatusEnum;
use App\Enums\PosOrderStatusEnum;
use App\Enums\PosSettlementMethodEnum;
use App\Enums\PosTableStatusEnum;
use App\Models\Hotel;
use App\Models\MenuItem;
use App\Models\PosOrder;
use App\Models\PosOutlet;
use App\Models\PosTable;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\HotelSeeder;
use Database\Seeders\PosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(HotelSeeder::class);
    $this->seed(PosSeeder::class);
});

test('opens pos order and marks table as occupied', function () {
    $outlet = PosOutlet::where('type', 'restaurant')->first();
    $table = $outlet->tables()->first();
    $admin = User::first();
    $this->actingAs($admin);

    expect($table->status)->toBe(PosTableStatusEnum::Free);

    $createAction = new CreatePosOrderAction();
    $order = $createAction->execute($outlet, [
        'pos_table_id' => $table->id,
        'guest_name' => 'Table 1 Guests',
    ]);

    expect($order)->toBeInstanceOf(PosOrder::class);
    expect($order->status)->toBe(PosOrderStatusEnum::Open);
    expect($table->fresh()->status)->toBe(PosTableStatusEnum::Occupied);
});

test('adds items, fires to kitchen, and blocks 86ed items', function () {
    $outlet = PosOutlet::where('type', 'restaurant')->first();
    $order = (new CreatePosOrderAction())->execute($outlet, []);
    $menuItem = MenuItem::first();
    $admin = User::first();
    $this->actingAs($admin);

    $addAction = new AddPosOrderItemAction();

    // Add item (Qty 2)
    $itemLine = $addAction->execute($order, $menuItem, 2);
    expect($itemLine->quantity)->toBe(2);
    expect($itemLine->total_price_kobo)->toBe(2 * $menuItem->price_kobo);
    expect($order->subtotalKobo())->toBe(2 * $menuItem->price_kobo);

    // Add same item again (should merge quantity to 3)
    $merged = $addAction->execute($order, $menuItem, 1);
    expect($merged->quantity)->toBe(3);
    expect($order->subtotalKobo())->toBe(3 * $menuItem->price_kobo);

    // Fire to kitchen
    $fireAction = new FireToKitchenAction();
    $firedOrder = $fireAction->execute($order);
    expect($firedOrder->status)->toBe(PosOrderStatusEnum::SentToKitchen);
    expect($merged->fresh()->status)->toBe(PosOrderItemStatusEnum::Acknowledged);

    // 86 item (make unavailable)
    $menuItem->update(['is_available' => false]);
    expect(function () use ($addAction, $order, $menuItem) {
        $addAction->execute($order, $menuItem, 1);
    })->toThrow(ValidationException::class);
});

test('settles pos order by billing to in-house guest room folio', function () {
    $hotel = Hotel::first();
    $admin = User::first();
    $this->actingAs($admin);

    // 1. Create a checked-in guest stay with folio
    $roomType = RoomType::first();
    $room = Room::where('room_type_id', $roomType->id)->first();
    $createResAction = new CreateReservationAction();
    $reservation = $createResAction->execute([
        'room_type_id' => $roomType->id,
        'room_id' => $room->id,
        'guest_first_name' => 'F&B',
        'guest_last_name' => 'Diner',
        'guest_phone' => '+2348077778888',
        'arrival_date' => Carbon::today()->toDateString(),
        'departure_date' => Carbon::tomorrow()->toDateString(),
        'rate_applied' => '30000.00',
    ], $hotel);

    // Check in the guest
    (new CheckInGuestAction())->execute($reservation, $room->id);
    $folio = $reservation->folio;
    $initialCharges = $folio->totalChargesKobo();

    // 2. Open Restaurant Order on Table 1
    $outlet = PosOutlet::where('type', 'restaurant')->first();
    $table = $outlet->tables()->first();
    $order = (new CreatePosOrderAction())->execute($outlet, [
        'pos_table_id' => $table->id,
        'reservation_id' => $reservation->id,
    ]);

    $jollof = MenuItem::where('name', 'like', '%Jollof%')->first();
    (new AddPosOrderItemAction())->execute($order, $jollof, 2);
    $orderTotal = $order->subtotalKobo();

    expect($orderTotal)->toBeGreaterThan(0);
    expect($table->fresh()->status)->toBe(PosTableStatusEnum::Occupied);

    // 3. Settle with method RoomCharge
    $settleAction = new SettlePosOrderAction();
    $settledOrder = $settleAction->execute($order, [
        [
            'method' => PosSettlementMethodEnum::RoomCharge,
            'amount_kobo' => $orderTotal,
            'reservation_id' => $reservation->id,
        ]
    ]);

    expect($settledOrder->status)->toBe(PosOrderStatusEnum::Settled);
    expect($table->fresh()->status)->toBe(PosTableStatusEnum::Free);

    // 4. Verify cross-posting to guest Folio:
    // Folio should have new POS item with itemized taxes
    $folio->refresh();
    expect($folio->totalChargesKobo())->toBeGreaterThan($initialCharges);

    $posFolioItem = $folio->activeItems()
        ->where('source_type', \App\Enums\FolioItemSourceEnum::Pos->value)
        ->first();

    expect($posFolioItem)->not->toBeNull();
    expect($posFolioItem->amount_kobo)->toBe($orderTotal);
});

test('supports full outlet, table, category, menu item CRUD, item notes, and voiding orders', function () {
    $hotel = Hotel::first();
    $admin = User::first();
    $this->actingAs($admin);

    $station = \App\Models\KitchenStation::create([
        'hotel_id' => $hotel->id,
        'name' => 'Grill Station',
        'slug' => 'grill-station',
        'sort_order' => 1,
        'is_active' => true,
    ]);

    // Update outlet
    $outlet = PosOutlet::where('type', 'restaurant')->first();
    $this->put(route('pos.outlets.update', $outlet->id), [
        'name' => 'Grand Lagos Restaurant',
        'type' => 'restaurant',
        'is_active' => true,
    ])->assertRedirect();
    expect($outlet->fresh()->name)->toBe('Grand Lagos Restaurant');

    // Update category & menu item with kitchen station routing
    $category = $outlet->categories()->first();
    $this->put(route('pos.categories.update', $category->id), [
        'name' => 'Signature Nigerian Mains',
    ])->assertRedirect();
    expect($category->fresh()->name)->toBe('Signature Nigerian Mains');

    $menuItem = $category->items()->first();
    $this->put(route('pos.menu-items.update', $menuItem->id), [
        'name' => 'Smoky Party Jollof',
        'price' => 9500,
        'is_available' => true,
        'station_ids' => [$station->id],
    ])->assertRedirect();
    expect((float) $menuItem->fresh()->price)->toBe(9500.0);
    expect($menuItem->fresh()->stations()->pluck('kitchen_stations.id')->all())->toBe([$station->id]);

    // Open order on table, add item, attach kitchen note, then void order -> frees table
    $table = $outlet->tables()->first();
    $order = (new CreatePosOrderAction())->execute($outlet, ['pos_table_id' => $table->id]);
    $itemLine = (new AddPosOrderItemAction())->execute($order, $menuItem->fresh(), 1);

    $this->patch(route('pos.orders.items.update', [$order->id, $itemLine->id]), [
        'notes' => 'No pepper, extra plantain',
    ])->assertRedirect();
    expect($itemLine->fresh()->notes)->toBe('No pepper, extra plantain');

    $this->post(route('pos.orders.void', $order->id), [
        'reason' => 'Guest changed mind',
    ])->assertRedirect();

    expect($order->fresh()->status)->toBe(PosOrderStatusEnum::Voided);
    expect($table->fresh()->status)->toBe(PosTableStatusEnum::Free);
});
