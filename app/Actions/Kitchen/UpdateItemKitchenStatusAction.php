<?php

namespace App\Actions\Kitchen;

use App\Enums\PosOrderItemStatusEnum;
use App\Enums\PosOrderStatusEnum;
use App\Models\PosOrderItem;
use Illuminate\Support\Facades\DB;

class UpdateItemKitchenStatusAction
{
    public function execute(PosOrderItem $item, ?string $targetStatus = null): PosOrderItem
    {
        return DB::transaction(function () use ($item, $targetStatus) {
            $nextStatus = $targetStatus ?: match ($item->status) {
                PosOrderItemStatusEnum::New, PosOrderItemStatusEnum::Acknowledged => PosOrderItemStatusEnum::Preparing->value,
                PosOrderItemStatusEnum::Preparing => PosOrderItemStatusEnum::Ready->value,
                PosOrderItemStatusEnum::Ready => PosOrderItemStatusEnum::Served->value,
                default => PosOrderItemStatusEnum::Served->value,
            };

            $item->update(['status' => $nextStatus]);

            $order = $item->order;
            if ($order) {
                // If all non-voided items are ready, set order to ready
                $allReady = !PosOrderItem::where('pos_order_id', $order->id)
                    ->whereNotIn('status', [PosOrderItemStatusEnum::Ready->value, PosOrderItemStatusEnum::Served->value, PosOrderItemStatusEnum::Voided->value])
                    ->exists();

                $allServed = !PosOrderItem::where('pos_order_id', $order->id)
                    ->whereNotIn('status', [PosOrderItemStatusEnum::Served->value, PosOrderItemStatusEnum::Voided->value])
                    ->exists();

                if ($allServed) {
                    $order->update(['status' => PosOrderStatusEnum::Served->value]);
                } elseif ($allReady) {
                    $order->update(['status' => PosOrderStatusEnum::Ready->value]);
                }
            }

            return $item->fresh();
        });
    }
}
