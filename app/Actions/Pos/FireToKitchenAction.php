<?php

namespace App\Actions\Pos;

use App\Enums\PosOrderItemStatusEnum;
use App\Enums\PosOrderStatusEnum;
use App\Models\PosOrder;
use App\Models\PosOrderItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FireToKitchenAction
{
    public function execute(PosOrder $order): PosOrder
    {
        $newItems = $order->items()->where('status', PosOrderItemStatusEnum::New->value)->get();

        if ($newItems->isEmpty()) {
            throw ValidationException::withMessages([
                'order' => 'No new items to fire to kitchen.',
            ]);
        }

        return DB::transaction(function () use ($order, $newItems) {
            PosOrderItem::where('pos_order_id', $order->id)
                ->where('status', PosOrderItemStatusEnum::New->value)
                ->update(['status' => PosOrderItemStatusEnum::Acknowledged->value]);

            $order->update([
                'status' => PosOrderStatusEnum::SentToKitchen->value,
            ]);

            log_new("Fired {$newItems->count()} item(s) to kitchen for Order #{$order->order_number}");

            return $order->fresh();
        });
    }
}
