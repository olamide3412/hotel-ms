<?php

use App\Actions\Inventory\AdjustStockAction;
use App\Actions\Inventory\CreatePurchaseOrderAction;
use App\Actions\Inventory\ReceivePurchaseOrderAction;
use App\Enums\PurchaseOrderStatusEnum;
use App\Enums\StockAdjustmentTypeEnum;
use App\Enums\StockUnitEnum;
use App\Models\PurchaseOrder;
use App\Models\StockAdjustment;
use App\Models\StockCategory;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\HotelSeeder;
use Database\Seeders\InventorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(HotelSeeder::class);
    $this->seed(InventorySeeder::class);
});

test('creates and adjusts stock items with audit history', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $this->actingAs($admin);

    $cat = StockCategory::first();
    expect($cat)->not->toBeNull();

    // 1. Create stock item
    $item = StockItem::create([
        'hotel_id' => $cat->hotel_id,
        'stock_category_id' => $cat->id,
        'name' => 'Yam Tubers (Medium)',
        'sku' => 'FOOD-YAM-01',
        'unit' => StockUnitEnum::Pcs,
        'reorder_level' => 20,
        'current_quantity' => 50,
        'cost_per_unit' => 1200.00, // ₦1,200
        'is_active' => true,
    ]);

    expect($item->current_quantity)->toEqual(50.0);
    expect($item->isLowStock())->toBeFalse();

    // 2. Adjust stock for wastage (e.g. 5 rotten yams)
    $action = app(AdjustStockAction::class);
    $action->execute(
        item: $item,
        type: StockAdjustmentTypeEnum::Wastage,
        quantity: 5,
        reason: 'Rotten tubers discarded during morning pantry audit',
        userId: $admin->id
    );

    expect($item->fresh()->current_quantity)->toEqual(45.0);

    // Verify audit record exists
    $adj = StockAdjustment::where('stock_item_id', $item->id)
        ->where('type', StockAdjustmentTypeEnum::Wastage)
        ->first();

    expect($adj)->not->toBeNull();
    expect($adj->quantity)->toEqual(5.0);
    expect($adj->reason)->toContain('Rotten tubers');
});

test('low stock items trigger low stock alert and are detected by scope', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $this->actingAs($admin);

    $lowItems = StockItem::lowStock()->get();
    expect($lowItems->count())->toBeGreaterThanOrEqual(1);

    // Verify Fresh Catfish from seeder is in low stock list (qty 4.5 <= reorder 15)
    $catfish = $lowItems->firstWhere('sku', 'FOOD-FISH-CAT');
    expect($catfish)->not->toBeNull();
    expect($catfish->isLowStock())->toBeTrue();

    // Verify dashboard metrics reflect low stock count
    $response = $this->get(route('dashboard'));
    $response->assertStatus(200);
    $response->assertInertia(fn ($page) => $page
        ->has('metrics.lowStockCount')
        ->where('metrics.lowStockCount', fn ($val) => $val >= 1)
    );
});

test('purchase order creation and receiving automatically restocks inventory levels', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $this->actingAs($admin);

    $supplier = Supplier::where('name', 'like', '%Wholesale%')->first();
    $rice = StockItem::where('sku', 'FOOD-RICE-50KG')->first();

    $initialQty = (float) $rice->current_quantity;

    // 1. Create Purchase Order for 10 bags at ₦85,000 each (8,500,000 kobo each)
    $poAction = app(CreatePurchaseOrderAction::class);
    $po = $poAction->execute(
        supplier: $supplier,
        items: [
            [
                'stock_item_id' => $rice->id,
                'quantity' => 10,
                'unit_cost_kobo' => 8500000,
            ],
        ],
        notes: 'Monthly bulk dry goods replenishment',
        orderedBy: $admin->id,
        markOrdered: true
    );

    expect($po->status)->toBe(PurchaseOrderStatusEnum::Ordered);
    expect($po->total_kobo)->toBe(85000000); // ₦850,000

    // Stock has not changed yet while status is Ordered
    expect($rice->fresh()->current_quantity)->toEqual($initialQty);

    // 2. Receive and restock PO
    $receiveAction = app(ReceivePurchaseOrderAction::class);
    $receivedPo = $receiveAction->execute($po, $admin->id);

    expect($receivedPo->status)->toBe(PurchaseOrderStatusEnum::Received);
    expect($receivedPo->received_at)->not->toBeNull();
    expect($receivedPo->received_by)->toBe($admin->id);

    // Stock must have increased by 10 bags!
    expect($rice->fresh()->current_quantity)->toEqual($initialQty + 10.0);

    // Verify automatic StockAdjustment audit trail
    $adjustment = StockAdjustment::where('stock_item_id', $rice->id)
        ->where('reason', 'like', "%{$po->po_number}%")
        ->first();

    expect($adjustment)->not->toBeNull();
    expect($adjustment->quantity)->toEqual(10.0);
    expect($adjustment->reason)->toContain($po->po_number);
});

test('inventory web endpoints render correctly with data', function () {
    $admin = User::where('email', 'admin@hotelms.com')->first();
    $this->actingAs($admin);

    // 1. Stock catalog
    $stockResp = $this->get(route('inventory.stock.index'));
    $stockResp->assertStatus(200);

    // 2. Suppliers directory
    $supResp = $this->get(route('inventory.suppliers.index'));
    $supResp->assertStatus(200);

    // 3. Purchase orders list
    $poResp = $this->get(route('inventory.po.index'));
    $poResp->assertStatus(200);

    // 4. Create PO view
    $createPoResp = $this->get(route('inventory.po.create'));
    $createPoResp->assertStatus(200);
});
