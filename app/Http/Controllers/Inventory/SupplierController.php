<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SupplierController extends Controller
{
    public function index()
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $suppliers = Supplier::where('hotel_id', $hotel->id)
            ->withCount('purchaseOrders')
            ->orderBy('name')
            ->get();

        return Inertia::render('Inventory/Suppliers/Index', [
            'suppliers' => $suppliers,
        ]);
    }

    public function store(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'required|string|max:50',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:500',
            'payment_terms' => 'nullable|string|max:255',
        ]);

        $supplier = Supplier::create([
            'hotel_id' => $hotel->id,
            'name' => $validated['name'],
            'contact_person' => $validated['contact_person'] ?? null,
            'phone' => $validated['phone'],
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'payment_terms' => $validated['payment_terms'] ?? null,
            'is_active' => true,
        ]);

        return back()->with('success', "Supplier '{$supplier->name}' registered successfully.");
    }

    public function update(Supplier $supplier, Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'required|string|max:50',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:500',
            'payment_terms' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);

        $supplier->update($validated);

        return back()->with('success', "Supplier '{$supplier->name}' updated.");
    }
}
