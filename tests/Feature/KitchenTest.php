<?php

use App\Actions\Kitchen\BumpTicketAction;
use App\Actions\Kitchen\RecallTicketAction;
use App\Actions\Kitchen\UpdateItemKitchenStatusAction;
use App\Actions\Pos\AddPosOrderItemAction;
use App\Actions\Pos\CreatePosOrderAction;
use App\Actions\Pos\FireToKitchenAction;
use App\Enums\PosOrderItemStatusEnum;
use App\Enums\PosOrderStatusEnum;
use App\Models\KitchenStation;
use App\Models\MenuItem;
use App\Models\PosOutlet;
use App\Models\User;
use Database\Seeders\HotelSeeder;
use Database\Seeders\KitchenSeeder;
use Database\Seeders\PosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(HotelSeeder::class);
    $this->seed(PosSeeder::class);
    $this->seed(KitchenSeeder::class);
});

test('fired pos orders appear in kds active queue and json polling', function () {
    $admin = User::first();
    $this->actingAs($admin);

    $outlet = PosOutlet::where('type', 'restaurant')->first();
    $table = $outlet->tables()->first();

    // 1. Create order and add items
    $order = (new CreatePosOrderAction())->execute($outlet, [
        'pos_table_id' => $table->id,
        'guest_name' => 'KDS Test Table',
    ]);

    $jollof = MenuItem::where('name', 'like', '%Jollof%')->first();
    (new AddPosOrderItemAction())->execute($order, $jollof, 2, 'Mild spice');

    // 2. Fire to kitchen
    (new FireToKitchenAction())->execute($order);

    // 3. Test HTML KDS view
    $response = $this->get(route('kitchen.index'));
    $response->assertStatus(200);

    // 4. Test JSON Polling endpoint
    $pollResponse = $this->getJson(route('kitchen.poll'));
    $pollResponse->assertStatus(200);
    $pollResponse->assertJsonPath('status', 'success');

    $orders = $pollResponse->json('orders');
    expect(count($orders))->toBeGreaterThanOrEqual(1);
    expect($orders[0]['order_number'])->toBe($order->order_number);
    expect($orders[0]['items'][0]['notes'])->toBe('Mild spice');
});

test('bumps ticket through lifecycle: ready to served', function () {
    $admin = User::first();
    $this->actingAs($admin);

    $outlet = PosOutlet::where('type', 'restaurant')->first();
    $order = (new CreatePosOrderAction())->execute($outlet, []);
    $suya = MenuItem::where('name', 'like', '%Suya%')->first();
    $item = (new AddPosOrderItemAction())->execute($order, $suya, 1);
    (new FireToKitchenAction())->execute($order);

    expect($order->fresh()->status)->toBe(PosOrderStatusEnum::SentToKitchen);

    // 1. First bump: moves to Ready
    $bumpAction = new BumpTicketAction();
    $bumpAction->execute($order);

    expect($order->fresh()->status)->toBe(PosOrderStatusEnum::Ready);
    expect($item->fresh()->status)->toBe(PosOrderItemStatusEnum::Ready);

    // 2. Second bump: moves to Served (leaves active queue)
    $bumpAction->execute($order);
    expect($order->fresh()->status)->toBe(PosOrderStatusEnum::Served);
    expect($item->fresh()->status)->toBe(PosOrderItemStatusEnum::Served);
});

test('item-level bumping and recall of completed ticket', function () {
    $admin = User::first();
    $this->actingAs($admin);

    $outlet = PosOutlet::where('type', 'restaurant')->first();
    $order = (new CreatePosOrderAction())->execute($outlet, []);
    $soup = MenuItem::where('name', 'like', '%Soup%')->first();
    $item = (new AddPosOrderItemAction())->execute($order, $soup, 1);
    (new FireToKitchenAction())->execute($order);

    // 1. Cook bumps single item to Preparing
    $itemAction = new UpdateItemKitchenStatusAction();
    $updatedItem = $itemAction->execute($item);
    expect($updatedItem->status)->toBe(PosOrderItemStatusEnum::Preparing);

    // 2. Bump whole ticket to Ready and then Served
    $bumpAction = new BumpTicketAction();
    $bumpAction->execute($order); // Ready
    $bumpAction->execute($order); // Served
    expect($order->fresh()->status)->toBe(PosOrderStatusEnum::Served);

    // 3. Recall ticket back to kitchen queue
    $recallAction = new RecallTicketAction();
    $recalled = $recallAction->execute($order->id);

    expect($recalled->status)->toBe(PosOrderStatusEnum::SentToKitchen);
    expect($item->fresh()->status)->toBe(PosOrderItemStatusEnum::Acknowledged);
});
