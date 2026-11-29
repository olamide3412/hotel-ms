<?php

namespace App\Http\Controllers\Kitchen;

use App\Actions\Kitchen\BumpTicketAction;
use App\Actions\Kitchen\RecallTicketAction;
use App\Actions\Kitchen\UpdateItemKitchenStatusAction;
use App\Enums\PosOrderItemStatusEnum;
use App\Enums\PosOrderStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Hotel;
use App\Models\KitchenStation;
use App\Models\PosOrder;
use App\Models\PosOrderItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class KitchenController extends Controller
{
    public function index(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();

        $stations = KitchenStation::where('hotel_id', $hotel->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        $selectedStationId = $request->query('station_id');

        $activeOrders = $this->getActiveOrdersQuery($hotel->id, $selectedStationId)->get();

        // Recently served/ready tickets for the recall drawer
        $recentlyBumped = PosOrder::where('hotel_id', $hotel->id)
            ->whereIn('status', [PosOrderStatusEnum::Ready->value, PosOrderStatusEnum::Served->value])
            ->with(['items.menuItem', 'table', 'reservation.room'])
            ->latest('updated_at')
            ->limit(5)
            ->get();

        return Inertia::render('Kitchen/Index', [
            'stations' => $stations,
            'selectedStationId' => $selectedStationId ? (int) $selectedStationId : null,
            'activeOrders' => $activeOrders,
            'recentlyBumped' => $recentlyBumped,
        ]);
    }

    public function poll(Request $request)
    {
        $hotel = auth()->user()?->currentHotel ?: Hotel::first();
        $selectedStationId = $request->query('station_id');

        $activeOrders = $this->getActiveOrdersQuery($hotel->id, $selectedStationId)->get();

        return response()->json([
            'status' => 'success',
            'server_time' => Carbon::now()->toIso8601String(),
            'orders' => $activeOrders,
        ]);
    }

    public function bumpTicket(Request $request, PosOrder $order, BumpTicketAction $action)
    {
        $stationId = $request->input('station_id');
        $action->execute($order, $stationId ? (int) $stationId : null);

        if ($request->wantsJson()) {
            return response()->json(['status' => 'success', 'order' => $order->fresh()]);
        }

        return back()->with('success', "Order #{$order->order_number} bumped.");
    }

    public function bumpItem(Request $request, PosOrderItem $item, UpdateItemKitchenStatusAction $action)
    {
        $targetStatus = $request->input('status');
        $updated = $action->execute($item, $targetStatus);

        if ($request->wantsJson()) {
            return response()->json(['status' => 'success', 'item' => $updated]);
        }

        return back()->with('success', "Item {$item->menuItem?->name} updated.");
    }

    public function recall(Request $request, RecallTicketAction $action)
    {
        $orderId = $request->input('order_id');
        $order = $action->execute($orderId ? (int) $orderId : null);

        if ($request->wantsJson()) {
            return response()->json(['status' => 'success', 'order' => $order]);
        }

        return back()->with('success', "Order #{$order->order_number} recalled to kitchen queue.");
    }

    protected function getActiveOrdersQuery(int $hotelId, ?string $stationId = null)
    {
        $activeItemStatuses = [
            PosOrderItemStatusEnum::Acknowledged->value,
            PosOrderItemStatusEnum::Preparing->value,
            PosOrderItemStatusEnum::Ready->value,
        ];

        $query = PosOrder::where('hotel_id', $hotelId)
            ->whereIn('status', [
                PosOrderStatusEnum::SentToKitchen->value,
                PosOrderStatusEnum::Ready->value,
                PosOrderStatusEnum::Open->value,
            ])
            ->whereHas('items', function ($q) use ($activeItemStatuses) {
                $q->whereIn('status', $activeItemStatuses);
            })
            ->with([
                'table',
                'reservation.room',
                'openedBy',
                'outlet',
                'items' => function ($q) use ($stationId, $activeItemStatuses) {
                    $q->whereIn('status', $activeItemStatuses)
                      ->with(['menuItem.stations']);
                    if ($stationId) {
                        $q->whereHas('menuItem.stations', function ($sq) use ($stationId) {
                            $sq->where('kitchen_stations.id', $stationId);
                        });
                    }
                }
            ])
            ->orderBy('opened_at', 'asc'); // FIFO: Oldest ticket first

        return $query;
    }
}
