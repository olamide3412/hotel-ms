<?php

namespace App\Http\Controllers\Public;

use App\Actions\Pos\AddPosOrderItemAction;
use App\Actions\Pos\CreatePosOrderAction;
use App\Actions\Pos\FireToKitchenAction;
use App\Enums\HotelFeatureEnum;
use App\Enums\ReservationStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\MenuItem;
use App\Models\PosOutlet;
use App\Models\Reservation;
use Illuminate\Http\Request;

class PublicOrderController extends Controller
{
    public function store(
        Request $request,
        Hotel $hotel,
        CreatePosOrderAction $createOrder,
        AddPosOrderItemAction $addItem,
        FireToKitchenAction $fireToKitchen
    ) {
        if (! $hotel->is_active || ! $hotel->hasFeature(HotelFeatureEnum::OnlineMenuOrdering)) {
            return response()->json(['error' => 'Online menu ordering is currently disabled for this property.'], 403);
        }

        $validated = $request->validate([
            'guest_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'string', 'max:30'],
            'room_number' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.menu_item_id' => ['required', 'integer', 'exists:menu_items,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $firstMenuItem = MenuItem::with('category.outlet')->findOrFail($validated['items'][0]['menu_item_id']);
        $outlet = $firstMenuItem->category?->outlet
            ?: PosOutlet::withoutGlobalScopes()->where('hotel_id', $hotel->id)->where('is_active', true)->firstOrFail();

        // Optional link to active checked-in room
        $reservationId = null;
        if (! empty($validated['room_number'])) {
            $res = Reservation::withoutGlobalScopes()
                ->where('hotel_id', $hotel->id)
                ->where('status', ReservationStatusEnum::CheckedIn->value)
                ->whereHas('room', fn ($q) => $q->withoutGlobalScopes()->where('room_number', trim($validated['room_number'])))
                ->first();
            $reservationId = $res?->id;
        }

        $noteParts = array_filter([
            'Online Order',
            'Phone: ' . $validated['phone'],
            ! empty($validated['room_number']) ? 'Room: ' . $validated['room_number'] : null,
            $validated['notes'] ?? null,
        ]);

        $order = $createOrder->execute($outlet, [
            'reservation_id' => $reservationId,
            'guest_name' => $validated['guest_name'],
            'notes' => implode(' | ', $noteParts),
        ]);

        foreach ($validated['items'] as $line) {
            $mi = MenuItem::findOrFail($line['menu_item_id']);
            $addItem->execute($order, $mi, (int) $line['quantity'], $line['notes'] ?? null);
        }

        // Automatically fire online order to KDS / Kitchen stations
        $fireToKitchen->execute($order);

        return response()->json([
            'status' => 'ok',
            'order_number' => $order->order_number,
            'total' => (float) $order->subtotal(),
            'message' => "Order #{$order->order_number} received and sent to our kitchen/bar!",
        ]);
    }

    public function callAttendant(Request $request, Hotel $hotel)
    {
        $validated = $request->validate([
            'location_label' => ['required', 'string', 'max:100'],
            'guest_name' => ['nullable', 'string', 'max:100'],
            'request_note' => ['nullable', 'string', 'max:255'],
        ]);

        $call = \App\Models\AttendantCall::create([
            'hotel_id' => $hotel->id,
            'location_label' => $validated['location_label'],
            'guest_name' => $validated['guest_name'] ?? null,
            'request_note' => $validated['request_note'] ?? 'Assistance requested',
            'status' => 'pending',
        ]);

        if (function_exists('log_new')) {
            log_new("Attendant called at {$call->location_label} ({$hotel->name}): {$call->request_note}");
        }

        return response()->json([
            'status' => 'ok',
            'call_id' => $call->id,
            'message' => "An attendant has been notified and is on the way to {$call->location_label}!",
        ]);
    }
}

