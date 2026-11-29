<?php

namespace App\Actions\Pos;

use App\Enums\PosOrderStatusEnum;
use App\Enums\PosTableStatusEnum;
use App\Models\PosOrder;
use App\Models\PosOutlet;
use App\Models\PosTable;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CreatePosOrderAction
{
    public function execute(PosOutlet $outlet, array $data = []): PosOrder
    {
        return DB::transaction(function () use ($outlet, $data) {
            $hotelId = $outlet->hotel_id;
            $month = Carbon::now()->format('Ym');

            $count = PosOrder::where('hotel_id', $hotelId)
                ->whereYear('created_at', Carbon::now()->year)
                ->whereMonth('created_at', Carbon::now()->month)
                ->count() + 1;

            $orderNumber = sprintf("ORD-%s-%04d", $month, $count);

            $tableId = $data['pos_table_id'] ?? null;
            if ($tableId) {
                $table = PosTable::where('pos_outlet_id', $outlet->id)->findOrFail($tableId);
                $table->update(['status' => PosTableStatusEnum::Occupied->value]);
            }

            $order = PosOrder::create([
                'hotel_id' => $hotelId,
                'pos_outlet_id' => $outlet->id,
                'pos_table_id' => $tableId,
                'reservation_id' => $data['reservation_id'] ?? null,
                'order_number' => $orderNumber,
                'status' => PosOrderStatusEnum::Open->value,
                'guest_name' => $data['guest_name'] ?? null,
                'opened_by' => $data['opened_by'] ?? auth()->id() ?? \App\Models\User::first()?->id,
                'opened_at' => Carbon::now(),
                'notes' => $data['notes'] ?? null,
            ]);

            log_new("POS Order #{$orderNumber} opened at outlet '{$outlet->name}'");

            return $order;
        });
    }
}
