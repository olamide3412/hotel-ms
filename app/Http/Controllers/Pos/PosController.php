<?php

namespace App\Http\Controllers\Pos;

use App\Actions\Pos\AddPosOrderItemAction;
use App\Actions\Pos\CreatePosOrderAction;
use App\Actions\Pos\FireToKitchenAction;
use App\Actions\Pos\SettlePosOrderAction;
use App\Enums\PosOrderItemStatusEnum;
use App\Enums\PosSettlementMethodEnum;
use App\Enums\ReservationStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\MenuItem;
use App\Models\PosOrder;
use App\Models\PosOrderItem;
use App\Models\PosOutlet;
use App\Models\Reservation;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PosController extends Controller
{
    public function index()
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $outlets = PosOutlet::where('hotel_id', $hotel->id)
            ->withCount(['tables', 'orders' => function ($q) {
                $q->whereIn('status', ['open', 'sent_to_kitchen', 'ready', 'served']);
            }])
            ->get();

        return Inertia::render('Pos/Index', [
            'outlets' => $outlets,
        ]);
    }

    public function terminal(Request $request, PosOutlet $outlet)
    {
        $hotel = $outlet->hotel;

        $outlet->load([
            'tables.activeOrder',
            'categories.items',
        ]);

        // Active checked-in rooms for "Bill to Room"
        $occupiedRooms = Reservation::where('hotel_id', $hotel->id)
            ->where('status', ReservationStatusEnum::CheckedIn->value)
            ->with(['room', 'guest'])
            ->get()
            ->map(fn ($r) => [
                'reservation_id' => $r->id,
                'room_number' => $r->room ? $r->room->room_number : 'Unassigned',
                'guest_name' => $r->guest ? $r->guest->full_name : 'Guest',
                'phone' => $r->guest ? $r->guest->phone : '',
            ]);

        // Selected active order if table_id or order_id passed
        $activeOrder = null;
        if ($request->has('order_id')) {
            $activeOrder = PosOrder::where('hotel_id', $hotel->id)
                ->with(['items.menuItem', 'settlements', 'table', 'reservation.room', 'reservation.guest'])
                ->find($request->order_id);
        } elseif ($request->has('table_id')) {
            $activeOrder = PosOrder::where('pos_table_id', $request->table_id)
                ->whereNotIn('status', ['settled', 'voided'])
                ->with(['items.menuItem', 'settlements', 'table', 'reservation.room', 'reservation.guest'])
                ->latest('opened_at')
                ->first();
        }

        $settlementMethods = collect(PosSettlementMethodEnum::cases())
            ->filter(function (PosSettlementMethodEnum $m) use ($hotel) {
                if ($m === PosSettlementMethodEnum::Paystack && $hotel && ! $hotel->hasFeature(\App\Enums\HotelFeatureEnum::Paystack)) {
                    return false;
                }
                if ($m === PosSettlementMethodEnum::Flutterwave && $hotel && ! $hotel->hasFeature(\App\Enums\HotelFeatureEnum::Flutterwave)) {
                    return false;
                }
                return true;
            })
            ->map(fn ($m) => [
                'value' => $m->value,
                'label' => $m->label(),
            ])
            ->values();

        // Open tickets for this outlet (especially Walk-in & Room Service without a table)
        $openOrders = PosOrder::where('hotel_id', $hotel->id)
            ->where('pos_outlet_id', $outlet->id)
            ->whereNotIn('status', ['settled', 'voided'])
            ->with(['table:id,label', 'reservation.room:id,room_number', 'reservation.guest:id,first_name,last_name'])
            ->withCount(['activeItems'])
            ->latest('opened_at')
            ->get();

        return Inertia::render('Pos/Terminal', [
            'outlet' => $outlet,
            'occupiedRooms' => $occupiedRooms,
            'activeOrder' => $activeOrder,
            'openOrders' => $openOrders,
            'settlementMethods' => $settlementMethods,
        ]);
    }

    public function openOrder(Request $request, PosOutlet $outlet, CreatePosOrderAction $action)
    {
        $validated = $request->validate([
            'pos_table_id' => ['nullable', 'exists:pos_tables,id'],
            'reservation_id' => ['nullable', 'exists:reservations,id'],
            'guest_name' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $order = $action->execute($outlet, $validated);

        return redirect()->route('pos.terminal', [
            'outlet' => $outlet->id,
            'order_id' => $order->id,
        ])->with('success', "Order #{$order->order_number} opened.");
    }

    public function addItem(Request $request, PosOrder $order, AddPosOrderItemAction $action)
    {
        $validated = $request->validate([
            'menu_item_id' => ['required', 'exists:menu_items,id'],
            'quantity' => ['nullable', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $menuItem = MenuItem::whereHas('category.outlet')->findOrFail($validated['menu_item_id']);

        $action->execute(
            $order,
            $menuItem,
            $validated['quantity'] ?? 1,
            $validated['notes'] ?? null
        );

        return back()->with('success', "Added {$menuItem->name} to ticket.");
    }

    public function updateItemQuantity(Request $request, PosOrder $order, PosOrderItem $item)
    {
        abort_unless((int) $item->pos_order_id === (int) $order->id, 404);

        $validated = $request->validate([
            'quantity' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        if (array_key_exists('quantity', $validated) && $validated['quantity'] !== null) {
            if ((int) $validated['quantity'] === 0) {
                $item->delete();
                return back()->with('success', 'Item removed from ticket.');
            }

            $item->update([
                'quantity' => (int) $validated['quantity'],
                'total_price' => bcmul((string) $item->unit_price, (string) $validated['quantity'], 2),
                'notes' => array_key_exists('notes', $validated) ? $validated['notes'] : $item->notes,
            ]);

            return back();
        }

        if (array_key_exists('notes', $validated)) {
            $item->update(['notes' => $validated['notes']]);
            return back()->with('success', 'Kitchen note saved.');
        }

        return back();
    }

    public function voidOrder(Request $request, PosOrder $order)
    {
        if ($order->status->value === 'settled') {
            return back()->with('error', 'Cannot cancel an already settled order.');
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $order->update([
            'status' => \App\Enums\PosOrderStatusEnum::Voided->value,
            'notes' => trim(($order->notes ? $order->notes . ' | ' : '') . 'VOIDED: ' . ($validated['reason'] ?? 'Cancelled at terminal')),
        ]);

        if ($order->table) {
            $order->table->update(['status' => \App\Enums\PosTableStatusEnum::Free->value]);
        }

        if (function_exists('log_new')) {
            log_new("Voided POS Order #{$order->order_number}. Reason: " . ($validated['reason'] ?? 'Cancelled at terminal'));
        }

        return redirect()->route('pos.terminal', ['outlet' => $order->pos_outlet_id])
            ->with('success', "Order #{$order->order_number} cancelled and table freed.");
    }

    public function removeItem(Request $request, PosOrder $order, PosOrderItem $item)
    {
        if ($item->status === PosOrderItemStatusEnum::New) {
            $item->delete();
            return back()->with('success', 'Item removed.');
        }

        // Void item already fired to kitchen
        $validated = $request->validate([
            'void_reason' => ['required', 'string', 'max:255'],
        ]);

        $item->update([
            'status' => PosOrderItemStatusEnum::Voided->value,
            'void_reason' => $validated['void_reason'],
        ]);

        log_new("Voided kitchen item '{$item->menuItem->name}' on Order #{$order->order_number}: {$validated['void_reason']}");

        return back()->with('success', 'Item marked as voided.');
    }

    public function fireToKitchen(PosOrder $order, FireToKitchenAction $action)
    {
        $action->execute($order);

        return back()->with('success', 'Ticket fired to kitchen stations!');
    }

    public function settle(Request $request, PosOrder $order, SettlePosOrderAction $action)
    {
        $validated = $request->validate([
            'method' => ['required', 'string'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'reservation_id' => ['nullable', 'exists:reservations,id'],
            'reference' => ['nullable', 'string', 'max:100'],
            'bank_name' => ['nullable', 'string', 'max:100'],
        ]);

        $amount = number_format((float) $validated['amount'], 2, '.', '');

        $action->execute($order, [
            [
                'method' => $validated['method'],
                'amount' => $amount,
                'amount_kobo' => (int) round(((float) $amount) * 100),
                'reservation_id' => $validated['reservation_id'] ?? null,
                'reference' => $validated['reference'] ?? null,
                'bank_name' => $validated['bank_name'] ?? null,
            ]
        ]);

        return redirect()->route('pos.terminal', ['outlet' => $order->pos_outlet_id])
            ->with('success', "Order #{$order->order_number} settled successfully.");
    }

    public function splitSettle(Request $request, PosOrder $order, SettlePosOrderAction $action)
    {
        $validated = $request->validate([
            'mode' => ['required', 'string', 'in:custom,guests,items'],
            'splits' => ['required_if:mode,custom', 'array'],
            'splits.*.method' => ['required_with:splits', 'string'],
            'splits.*.amount' => ['required_with:splits', 'numeric', 'min:0.01'],
            'splits.*.reservation_id' => ['nullable', 'exists:reservations,id'],
            'splits.*.reference' => ['nullable', 'string', 'max:100'],
            'splits.*.bank_name' => ['nullable', 'string', 'max:100'],
            'guest_count' => ['required_if:mode,guests', 'integer', 'min:2', 'max:20'],
            'method' => ['required_if:mode,guests,items', 'string'],
            'reservation_id' => ['nullable', 'exists:reservations,id'],
            'reference' => ['nullable', 'string', 'max:100'],
            'item_ids' => ['required_if:mode,items', 'array', 'min:1'],
            'item_ids.*' => ['integer', 'exists:pos_order_items,id'],
        ]);

        $settlements = [];

        if ($validated['mode'] === 'custom') {
            foreach ($validated['splits'] as $sp) {
                $amt = number_format((float) $sp['amount'], 2, '.', '');
                $settlements[] = [
                    'method' => $sp['method'],
                    'amount' => $amt,
                    'amount_kobo' => (int) round(((float) $amt) * 100),
                    'reservation_id' => $sp['reservation_id'] ?? null,
                    'reference' => $sp['reference'] ?? null,
                    'bank_name' => $sp['bank_name'] ?? null,
                ];
            }
        } elseif ($validated['mode'] === 'guests') {
            $balance = (float) $order->balance();
            $perGuest = round($balance / (int) $validated['guest_count'], 2);
            $amt = number_format($perGuest, 2, '.', '');
            $settlements[] = [
                'method' => $validated['method'],
                'amount' => $amt,
                'amount_kobo' => (int) round($perGuest * 100),
                'reservation_id' => $validated['reservation_id'] ?? null,
                'reference' => $validated['reference'] ?? "SPLIT-1/{$validated['guest_count']}",
            ];
        } elseif ($validated['mode'] === 'items') {
            $selectedTotal = (float) $order->activeItems()
                ->whereIn('id', $validated['item_ids'])
                ->sum('total_price');
            $amt = number_format($selectedTotal, 2, '.', '');
            $settlements[] = [
                'method' => $validated['method'],
                'amount' => $amt,
                'amount_kobo' => (int) round($selectedTotal * 100),
                'reservation_id' => $validated['reservation_id'] ?? null,
                'reference' => $validated['reference'] ?? 'SPLIT-ITEMS',
            ];
        }

        $updated = $action->execute($order, $settlements);

        return redirect()->route('pos.terminal', [
            'outlet' => $order->pos_outlet_id,
            'order_id' => $updated->status->value === 'settled' ? null : $updated->id,
        ])->with('success', $updated->status->value === 'settled'
            ? "Order #{$order->order_number} fully settled via split billing."
            : "Split payment recorded. Remaining balance: ₦" . number_format((float) $updated->balance(), 2));
    }

    public function toggleAvailability(MenuItem $item)
    {
        $item->update([
            'is_available' => !$item->is_available,
        ]);

        $status = $item->is_available ? 'Available' : "86'd (Unavailable)";
        log_new("Toggled {$item->name} availability to {$status}");

        return back()->with('success', "Item {$item->name} is now {$status}.");
    }
}
