<?php

namespace App\Http\Controllers\Pos;

use App\Enums\PosOutletTypeEnum;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\KitchenStation;
use App\Models\MenuCategory;
use App\Models\MenuItem;
use App\Models\PosOutlet;
use App\Models\PosTable;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MenuManagementController extends Controller
{
    public function index(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $outlets = PosOutlet::where('hotel_id', $hotel->id)
            ->with([
                'tables',
                'categories.items.stations',
            ])
            ->get();

        $kitchenStations = KitchenStation::where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'slug']);

        $outletTypes = collect(PosOutletTypeEnum::cases())->map(fn ($type) => [
            'value' => $type->value,
            'label' => $type->label(),
        ]);

        return Inertia::render('Pos/Menu/Index', [
            'outlets' => $outlets,
            'outletTypes' => $outletTypes,
            'kitchenStations' => $kitchenStations,
        ]);
    }

    public function storeOutlet(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string'],
        ]);

        $outlet = PosOutlet::create([
            'hotel_id' => $hotel->id,
            'name' => $validated['name'],
            'type' => $validated['type'],
            'is_active' => true,
        ]);

        return back()->with('success', "Outlet '{$outlet->name}' created.");
    }

    public function updateOutlet(Request $request, PosOutlet $outlet)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string'],
            'is_active' => ['boolean'],
        ]);

        $outlet->update([
            'name' => $validated['name'],
            'type' => $validated['type'],
            'is_active' => $request->boolean('is_active', $outlet->is_active),
        ]);

        return back()->with('success', "Outlet '{$outlet->name}' updated.");
    }

    public function destroyOutlet(PosOutlet $outlet)
    {
        $hasActiveOrders = $outlet->orders()
            ->whereNotIn('status', ['settled', 'voided'])
            ->exists();

        if ($hasActiveOrders) {
            return back()->with('error', "Cannot delete '{$outlet->name}' while it has active open tickets.");
        }

        $name = $outlet->name;
        $outlet->delete();

        return back()->with('success', "Outlet '{$name}' deleted.");
    }

    public function storeTable(Request $request, PosOutlet $outlet)
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:50'],
            'capacity' => ['required', 'integer', 'min:1'],
        ]);

        $table = PosTable::create([
            'pos_outlet_id' => $outlet->id,
            'label' => $validated['label'],
            'capacity' => $validated['capacity'],
            'status' => 'free',
        ]);

        return back()->with('success', "Table '{$table->label}' added to {$outlet->name}.");
    }

    public function destroyTable(PosTable $table)
    {
        if ($table->status === 'occupied') {
            return back()->with('error', "Cannot delete Table '{$table->label}' while it is occupied.");
        }

        $label = $table->label;
        $table->delete();

        return back()->with('success', "Table '{$label}' removed.");
    }

    public function storeCategory(Request $request, PosOutlet $outlet)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $category = MenuCategory::create([
            'pos_outlet_id' => $outlet->id,
            'name' => $validated['name'],
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => true,
        ]);

        return back()->with('success', "Category '{$category->name}' created.");
    }

    public function updateCategory(Request $request, MenuCategory $category)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer'],
        ]);

        $category->update([
            'name' => $validated['name'],
            'sort_order' => $validated['sort_order'] ?? $category->sort_order,
        ]);

        return back()->with('success', "Category '{$category->name}' updated.");
    }

    public function destroyCategory(MenuCategory $category)
    {
        $name = $category->name;
        $category->delete();

        return back()->with('success', "Category '{$name}' deleted.");
    }

    public function storeMenuItem(Request $request, MenuCategory $category)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'is_taxable' => ['boolean'],
            'is_service_chargeable' => ['boolean'],
            'station_ids' => ['nullable', 'array'],
            'station_ids.*' => ['integer', 'exists:kitchen_stations,id'],
        ]);

        $price = number_format((float) $validated['price'], 2, '.', '');

        $item = MenuItem::create([
            'menu_category_id' => $category->id,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'price' => $price,
            'is_taxable' => $request->boolean('is_taxable', true),
            'is_service_chargeable' => $request->boolean('is_service_chargeable', true),
            'is_available' => true,
        ]);

        if (! empty($validated['station_ids'])) {
            $item->stations()->sync($validated['station_ids']);
        }

        return back()->with('success', "Menu item '{$item->name}' created.");
    }

    public function updateMenuItem(Request $request, MenuItem $item)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0'],
            'is_available' => ['boolean'],
            'is_taxable' => ['boolean'],
            'is_service_chargeable' => ['boolean'],
            'station_ids' => ['nullable', 'array'],
            'station_ids.*' => ['integer', 'exists:kitchen_stations,id'],
        ]);

        $price = number_format((float) $validated['price'], 2, '.', '');

        $item->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'price' => $price,
            'is_available' => $request->boolean('is_available', $item->is_available),
            'is_taxable' => $request->boolean('is_taxable', $item->is_taxable),
            'is_service_chargeable' => $request->boolean('is_service_chargeable', $item->is_service_chargeable),
        ]);

        if ($request->has('station_ids')) {
            $item->stations()->sync($validated['station_ids'] ?? []);
        }

        return back()->with('success', "Menu item '{$item->name}' updated.");
    }

    public function destroyMenuItem(MenuItem $item)
    {
        $name = $item->name;
        $item->stations()->detach();
        $item->delete();

        return back()->with('success', "Menu item '{$name}' deleted.");
    }
}
