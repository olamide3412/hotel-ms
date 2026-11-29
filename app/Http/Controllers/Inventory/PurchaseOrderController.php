<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\Inventory\CreatePurchaseOrderAction;
use App\Actions\Inventory\ReceivePurchaseOrderAction;
use App\Enums\PurchaseOrderStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\PurchaseOrder;
use App\Models\StockItem;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PurchaseOrderController extends Controller
{
    public function index(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $query = PurchaseOrder::where('hotel_id', $hotel->id)
            ->with(['supplier', 'orderedBy', 'receivedBy', 'items.stockItem'])
            ->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->query('supplier_id'));
        }

        $purchaseOrders = $query->paginate(15)->withQueryString();

        $suppliers = Supplier::where('hotel_id', $hotel->id)->orderBy('name')->get();

        $allOrders = PurchaseOrder::where('hotel_id', $hotel->id)->get();
        $stats = [
            'total' => $allOrders->count(),
            'ordered' => $allOrders->where('status', PurchaseOrderStatusEnum::Ordered)->count(),
            'received' => $allOrders->where('status', PurchaseOrderStatusEnum::Received)->count(),
            'draft' => $allOrders->where('status', PurchaseOrderStatusEnum::Draft)->count(),
        ];

        return Inertia::render('Inventory/PurchaseOrders/Index', [
            'purchaseOrders' => $purchaseOrders,
            'suppliers' => $suppliers,
            'stats' => $stats,
            'filters' => $request->only(['status', 'supplier_id']),
        ]);
    }

    public function create()
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $suppliers = Supplier::where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $stockItems = StockItem::where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->with('category')
            ->orderBy('name')
            ->get();

        return Inertia::render('Inventory/PurchaseOrders/Create', [
            'suppliers' => $suppliers,
            'stockItems' => $stockItems,
        ]);
    }

    public function store(Request $request, CreatePurchaseOrderAction $action)
    {
        $items = $request->input('items', []);
        foreach ($items as &$item) {
            if (!isset($item['unit_cost']) && isset($item['unit_cost_kobo'])) {
                $item['unit_cost'] = bcdiv((string) $item['unit_cost_kobo'], '100', 2);
            }
        }
        unset($item);
        $request->merge(['items' => $items]);

        $validated = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'items' => 'required|array|min:1',
            'items.*.stock_item_id' => 'required|exists:stock_items,id',
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_cost' => 'nullable|numeric|min:0',
            'items.*.unit_cost_kobo' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
            'mark_ordered' => 'nullable|boolean',
        ]);

        $supplier = Supplier::findOrFail($validated['supplier_id']);

        $po = $action->execute(
            supplier: $supplier,
            items: $validated['items'],
            notes: $validated['notes'] ?? null,
            orderedBy: auth()->id(),
            markOrdered: $validated['mark_ordered'] ?? true
        );

        return redirect()->route('inventory.po.index')->with('success', "Purchase Order #{$po->po_number} created successfully.");
    }

    public function receive(PurchaseOrder $purchaseOrder, ReceivePurchaseOrderAction $action)
    {
        $action->execute(
            po: $purchaseOrder,
            receivedBy: auth()->id()
        );

        return back()->with('success', "Purchase Order #{$purchaseOrder->po_number} received & stock inventory automatically updated!");
    }

    public function show(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load([
            'supplier',
            'orderedBy',
            'receivedBy',
            'items.stockItem.category',
            'hotel'
        ]);

        return Inertia::render('Inventory/PurchaseOrders/Show', [
            'purchaseOrder' => $purchaseOrder,
        ]);
    }
}
