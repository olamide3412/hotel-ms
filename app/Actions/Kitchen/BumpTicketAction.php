<?php

namespace App\Actions\Kitchen;

use App\Enums\PosOrderItemStatusEnum;
use App\Enums\PosOrderStatusEnum;
use App\Models\PosOrder;
use App\Models\PosOrderItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class BumpTicketAction
{
    public function execute(PosOrder $order, ?int $stationId = null): PosOrder
    {
        return DB::transaction(function () use ($order, $stationId) {
            $currentStatus = $order->status;

            // Determine next status
            $nextStatus = match ($currentStatus) {
                PosOrderStatusEnum::Open, PosOrderStatusEnum::SentToKitchen => PosOrderStatusEnum::Ready,
                PosOrderStatusEnum::Ready => PosOrderStatusEnum::Served,
                default => PosOrderStatusEnum::Served,
            };

            $itemQuery = PosOrderItem::where('pos_order_id', $order->id)
                ->where('status', '!=', PosOrderItemStatusEnum::Voided->value);

            if ($stationId) {
                $itemQuery->whereHas('menuItem.stations', function ($q) use ($stationId) {
                    $q->where('kitchen_stations.id', $stationId);
                });
            }

            $nextItemStatus = match ($nextStatus) {
                PosOrderStatusEnum::Ready => PosOrderItemStatusEnum::Ready->value,
                PosOrderStatusEnum::Served => PosOrderItemStatusEnum::Served->value,
                default => PosOrderItemStatusEnum::Preparing->value,
            };

            $itemQuery->update(['status' => $nextItemStatus]);

            // If all items are ready or served, update overall order status
            $hasPendingItems = PosOrderItem::where('pos_order_id', $order->id)
                ->whereNotIn('status', [PosOrderItemStatusEnum::Ready->value, PosOrderItemStatusEnum::Served->value, PosOrderItemStatusEnum::Voided->value])
                ->exists();

            if (!$hasPendingItems) {
                $order->update(['status' => $nextStatus->value]);
            }

            log_new("KDS Bumped Order #{$order->order_number} to status: {$nextStatus->value}");

            return $order->fresh(['items.menuItem', 'table', 'reservation']);
        });
    }
}
