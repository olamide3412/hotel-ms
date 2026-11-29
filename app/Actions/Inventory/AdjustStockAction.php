<?php

namespace App\Actions\Inventory;

use App\Enums\StockAdjustmentTypeEnum;
use App\Models\StockAdjustment;
use App\Models\StockItem;
use Illuminate\Support\Facades\DB;

class AdjustStockAction
{
    public function execute(
        StockItem $item,
        StockAdjustmentTypeEnum|string $type,
        float $quantity,
        string $reason,
        ?int $userId = null
    ): StockItem {
        return DB::transaction(function () use ($item, $type, $quantity, $reason, $userId) {
            $typeEnum = is_string($type) ? StockAdjustmentTypeEnum::from($type) : $type;
            $adminId = $userId ?? auth()->id();

            $oldQuantity = (float) $item->current_quantity;

            switch ($typeEnum) {
                case StockAdjustmentTypeEnum::In:
                    $newQuantity = $oldQuantity + $quantity;
                    break;
                case StockAdjustmentTypeEnum::Out:
                case StockAdjustmentTypeEnum::Wastage:
                    $newQuantity = max(0.0, $oldQuantity - $quantity);
                    break;
                case StockAdjustmentTypeEnum::CountCorrection:
                    $newQuantity = max(0.0, $quantity);
                    break;
            }

            StockAdjustment::create([
                'hotel_id' => $item->hotel_id,
                'stock_item_id' => $item->id,
                'type' => $typeEnum->value,
                'quantity' => $quantity,
                'reason' => $reason,
                'adjusted_by' => $adminId,
            ]);

            $item->update([
                'current_quantity' => $newQuantity,
            ]);

            if (function_exists('log_new')) {
                log_new("Stock adjusted for {$item->name}: {$typeEnum->label()} (Qty: {$quantity}). New quantity: {$newQuantity}");
            }

            return $item->fresh(['category', 'adjustments.adjustedBy']);
        });
    }
}
