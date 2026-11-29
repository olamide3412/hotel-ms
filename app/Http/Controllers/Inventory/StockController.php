<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\Inventory\AdjustStockAction;
use App\Enums\StockAdjustmentTypeEnum;
use App\Enums\StockUnitEnum;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\StockAdjustment;
use App\Models\StockCategory;
use App\Models\StockItem;
use Illuminate\Http\Request;
use Inertia\Inertia;

class StockController extends Controller
{
    public function index(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $query = StockItem::where('hotel_id', $hotel->id)->with('category');

        if ($request->filled('category_id')) {
            $query->where('stock_category_id', $request->query('category_id'));
        }

        if ($request->boolean('low_stock')) {
            $query->whereColumn('current_quantity', '<=', 'reorder_level');
        }

        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        $stockItems = $query->orderBy('name')->get();

        $categories = StockCategory::where('hotel_id', $hotel->id)
            ->withCount('stockItems')
            ->orderBy('name')
            ->get();

        $recentAdjustments = StockAdjustment::where('hotel_id', $hotel->id)
            ->with(['stockItem', 'adjustedBy'])
            ->latest()
            ->limit(10)
            ->get();

        $allItems = StockItem::where('hotel_id', $hotel->id)->get();
        $lowStockCount = $allItems->filter(fn ($item) => $item->isLowStock())->count();
        $totalStockValue = number_format((float) $allItems->sum(fn ($item) => (float) $item->current_quantity * (float) $item->cost_per_unit), 2, '.', '');

        $stats = [
            'total_items' => $allItems->count(),
            'low_stock_count' => $lowStockCount,
            'total_stock_value' => $totalStockValue,
            'total_stock_value_kobo' => (int) round(((float) $totalStockValue) * 100),
            'categories_count' => $categories->count(),
        ];

        return Inertia::render('Inventory/Stock/Index', [
            'stockItems' => $stockItems,
            'categories' => $categories,
            'recentAdjustments' => $recentAdjustments,
            'stats' => $stats,
            'units' => collect(StockUnitEnum::cases())->map(fn ($u) => ['value' => $u->value, 'label' => $u->label()]),
            'filters' => $request->only(['category_id', 'low_stock', 'search']),
        ]);
    }

    public function store(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $costPerUnit = $request->input('cost_per_unit');
        if ($costPerUnit === null && $request->has('cost_per_unit_kobo')) {
            $costPerUnit = bcdiv((string) $request->input('cost_per_unit_kobo'), '100', 2);
        }
        $request->merge(['cost_per_unit' => $costPerUnit]);

        $validated = $request->validate([
            'stock_category_id' => 'required|exists:stock_categories,id',
            'name' => 'required|string|max:255',
            'sku' => 'nullable|string|max:100',
            'unit' => 'required|string|in:pcs,kg,litre,carton,pack,other',
            'reorder_level' => 'required|numeric|min:0',
            'current_quantity' => 'nullable|numeric|min:0',
            'cost_per_unit' => 'nullable|numeric|min:0',
        ]);

        $initialQuantity = (float) ($validated['current_quantity'] ?? 0);

        $item = StockItem::create([
            'hotel_id' => $hotel->id,
            'stock_category_id' => $validated['stock_category_id'],
            'name' => $validated['name'],
            'sku' => $validated['sku'] ?? null,
            'unit' => StockUnitEnum::from($validated['unit']),
            'reorder_level' => $validated['reorder_level'],
            'current_quantity' => $initialQuantity,
            'cost_per_unit' => number_format((float) ($validated['cost_per_unit'] ?? 0), 2, '.', ''),
            'is_active' => true,
        ]);

        if ($initialQuantity > 0) {
            StockAdjustment::create([
                'hotel_id' => $hotel->id,
                'stock_item_id' => $item->id,
                'type' => StockAdjustmentTypeEnum::In->value,
                'quantity' => $initialQuantity,
                'reason' => 'Initial stock intake on creation',
                'adjusted_by' => auth()->id(),
            ]);
        }

        if (function_exists('log_new')) {
            log_new("Created new stock item '{$item->name}' (SKU: {$item->sku})");
        }

        return back()->with('success', "Stock item '{$item->name}' created.");
    }

    public function storeCategory(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'description' => 'nullable|string|max:500',
        ]);

        $category = StockCategory::create([
            'hotel_id' => $hotel->id,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
        ]);

        return back()->with('success', "Stock category '{$category->name}' created.");
    }

    public function update(StockItem $stockItem, Request $request)
    {
        $costPerUnit = $request->input('cost_per_unit');
        if ($costPerUnit === null && $request->has('cost_per_unit_kobo')) {
            $costPerUnit = bcdiv((string) $request->input('cost_per_unit_kobo'), '100', 2);
        }
        if ($costPerUnit !== null) {
            $request->merge(['cost_per_unit' => $costPerUnit]);
        }

        $validated = $request->validate([
            'stock_category_id' => 'required|exists:stock_categories,id',
            'name' => 'required|string|max:255',
            'sku' => 'nullable|string|max:100',
            'unit' => 'required|string|in:pcs,kg,litre,carton,pack,other',
            'reorder_level' => 'required|numeric|min:0',
            'cost_per_unit' => 'nullable|numeric|min:0',
        ]);

        $stockItem->update([
            'stock_category_id' => $validated['stock_category_id'],
            'name' => $validated['name'],
            'sku' => $validated['sku'] ?? null,
            'unit' => StockUnitEnum::from($validated['unit']),
            'reorder_level' => $validated['reorder_level'],
            'cost_per_unit' => number_format((float) ($validated['cost_per_unit'] ?? 0), 2, '.', ''),
        ]);

        return back()->with('success', "Stock item '{$stockItem->name}' updated.");
    }

    public function adjust(StockItem $stockItem, Request $request, AdjustStockAction $action)
    {
        $validated = $request->validate([
            'type' => 'required|string|in:in,out,wastage,count_correction',
            'quantity' => 'required|numeric|min:0.01',
            'reason' => 'required|string|max:255',
        ]);

        $action->execute(
            item: $stockItem,
            type: StockAdjustmentTypeEnum::from($validated['type']),
            quantity: (float) $validated['quantity'],
            reason: $validated['reason']
        );

        return back()->with('success', "Stock adjusted for '{$stockItem->name}'.");
    }
}
