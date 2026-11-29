<?php

namespace App\Actions\Reports;

use App\Enums\FolioItemSourceEnum;
use App\Enums\ReservationStatusEnum;
use App\Models\FolioItem;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class GenerateOccupancyReportAction
{
    public function execute(Hotel $hotel, string $startDate, string $endDate): array
    {
        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();
        $daysCount = max(1, $start->diffInDays($end) + 1);

        $totalRooms = Room::where('hotel_id', $hotel->id)->count();
        $totalAvailableNights = $totalRooms * $daysCount;

        // Fetch reservations in date range
        $reservations = Reservation::where('hotel_id', $hotel->id)
            ->whereIn('status', [
                ReservationStatusEnum::CheckedIn->value,
                ReservationStatusEnum::CheckedOut->value,
                ReservationStatusEnum::Confirmed->value,
            ])
            ->where(function ($q) use ($start, $end) {
                $q->where('arrival_date', '<=', $end->toDateString())
                  ->where('departure_date', '>=', $start->toDateString());
            })
            ->with(['room.roomType', 'guest'])
            ->get();

        // Calculate occupied room-nights
        $occupiedNights = 0;
        $occupiedNightsByType = [];

        foreach ($reservations as $res) {
            $resStart = Carbon::parse($res->arrival_date)->startOfDay();
            $resEnd = Carbon::parse($res->departure_date)->startOfDay();

            $overlapStart = $resStart->gt($start) ? $resStart : $start->copy();
            $overlapEnd = $resEnd->lt($end) ? $resEnd : $end->copy();

            $nights = max(0, $overlapStart->diffInDays($overlapEnd));
            // If checked in and out same day, count as 1 night
            if ($nights === 0 && $resStart->isSameDay($resEnd)) {
                $nights = 1;
            }

            $occupiedNights += $nights;

            $typeId = $res->room?->room_type_id ?? $res->room_type_id;
            if ($typeId) {
                $occupiedNightsByType[$typeId] = ($occupiedNightsByType[$typeId] ?? 0) + $nights;
            }
        }

        // Room Revenue in range
        $roomRevenue = number_format((float) FolioItem::whereHas('folio', fn ($q) => $q->where('hotel_id', $hotel->id))
            ->where('source_type', FolioItemSourceEnum::RoomCharge)
            ->whereBetween('created_at', [$start, $end])
            ->where('is_void', false)
            ->sum('amount'), 2, '.', '');

        // KPIs
        $occupancyRate = $totalAvailableNights > 0 
            ? min(100.0, round(($occupiedNights / $totalAvailableNights) * 100, 1)) 
            : 0;

        $adr = $occupiedNights > 0 ? bcdiv($roomRevenue, (string) $occupiedNights, 2) : '0.00';
        $revpar = $totalAvailableNights > 0 ? bcdiv($roomRevenue, (string) $totalAvailableNights, 2) : '0.00';

        // Breakdown by Room Type
        $roomTypes = RoomType::where('hotel_id', $hotel->id)->withCount('rooms')->get();
        $roomTypeBreakdown = $roomTypes->map(function ($rt) use ($daysCount, $occupiedNightsByType, $start, $end, $hotel) {
            $typeRoomsCount = $rt->rooms_count;
            $typeAvailableNights = $typeRoomsCount * $daysCount;
            $typeOccupiedNights = $occupiedNightsByType[$rt->id] ?? 0;
            $typeOccupancyRate = $typeAvailableNights > 0 
                ? min(100.0, round(($typeOccupiedNights / $typeAvailableNights) * 100, 1)) 
                : 0;

            $typeRevenue = number_format((float) FolioItem::whereHas('folio', function ($q) use ($hotel, $rt) {
                $q->where('hotel_id', $hotel->id)
                  ->whereHas('reservation', fn ($r) => $r->where('room_type_id', $rt->id));
            })
            ->where('source_type', FolioItemSourceEnum::RoomCharge)
            ->whereBetween('created_at', [$start, $end])
            ->where('is_void', false)
            ->sum('amount'), 2, '.', '');

            $typeAdr = $typeOccupiedNights > 0 ? bcdiv($typeRevenue, (string) $typeOccupiedNights, 2) : '0.00';
            $typeRevpar = $typeAvailableNights > 0 ? bcdiv($typeRevenue, (string) $typeAvailableNights, 2) : '0.00';

            return [
                'room_type' => $rt,
                'rooms_count' => $typeRoomsCount,
                'available_nights' => $typeAvailableNights,
                'occupied_nights' => $typeOccupiedNights,
                'occupancy_rate' => $typeOccupancyRate,
                'revenue' => $typeRevenue,
                'adr' => $typeAdr,
                'revpar' => $typeRevpar,
                'revenue_kobo' => (int) round(((float) $typeRevenue) * 100),
                'adr_kobo' => (int) round(((float) $typeAdr) * 100),
                'revpar_kobo' => (int) round(((float) $typeRevpar) * 100),
            ];
        });

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'days_count' => $daysCount,
            'kpis' => [
                'total_rooms' => $totalRooms,
                'available_nights' => $totalAvailableNights,
                'occupied_nights' => $occupiedNights,
                'occupancy_rate' => $occupancyRate,
                'room_revenue' => $roomRevenue,
                'adr' => $adr,
                'revpar' => $revpar,
                'room_revenue_kobo' => (int) round(((float) $roomRevenue) * 100),
                'adr_kobo' => (int) round(((float) $adr) * 100),
                'revpar_kobo' => (int) round(((float) $revpar) * 100),
            ],
            'room_types' => $roomTypeBreakdown,
            'active_reservations' => $reservations->take(15)->values(),
        ];
    }
}
