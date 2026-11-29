<?php

namespace App\Console\Commands;

use App\Actions\Billing\PostFolioChargeAction;
use App\Enums\FolioItemSourceEnum;
use App\Enums\HotelFeatureEnum;
use App\Enums\ReservationStatusEnum;
use App\Models\FolioItem;
use App\Models\Hotel;
use App\Models\Reservation;
use Carbon\Carbon;
use Illuminate\Console\Command;

class PostNightlyRoomChargesCommand extends Command
{
    protected $signature = 'hotel:post-nightly-charges {--date= : Business date (YYYY-MM-DD)}';
    protected $description = 'Post nightly room charges to open folios for checked-in guests on properties with nightly_auto_posting enabled.';

    public function handle(PostFolioChargeAction $postCharge): int
    {
        $date = $this->option('date') ?: Carbon::today('Africa/Lagos')->toDateString();
        $dateTag = "[Nightly {$date}]";
        $posted = 0;

        $hotels = Hotel::where('is_active', true)->get();

        foreach ($hotels as $hotel) {
            if (! $hotel->hasFeature(HotelFeatureEnum::NightlyAutoPosting)) {
                continue;
            }

            $reservations = Reservation::withoutGlobalScopes()
                ->where('hotel_id', $hotel->id)
                ->where('status', ReservationStatusEnum::CheckedIn->value)
                ->whereDate('arrival_date', '<=', $date)
                ->whereDate('departure_date', '>', $date)
                ->with(['folio', 'roomType'])
                ->get();

            foreach ($reservations as $reservation) {
                if (! $reservation->folio) {
                    continue;
                }

                // Skip if already posted for this business date (idempotent)
                $alreadyPosted = FolioItem::where('folio_id', $reservation->folio->id)
                    ->where('source_type', FolioItemSourceEnum::RoomCharge->value)
                    ->where('description', 'like', "%{$dateTag}%")
                    ->where('is_void', false)
                    ->exists();

                if ($alreadyPosted) {
                    continue;
                }

                $postCharge->execute($reservation->folio, [
                    'description' => "Nightly Room Charge - {$reservation->roomType?->name} {$dateTag}",
                    'source_type' => FolioItemSourceEnum::RoomCharge,
                    'source_reference_type' => Reservation::class,
                    'source_reference_id' => $reservation->id,
                    'quantity' => 1,
                    'unit_price' => $reservation->rate_applied,
                ], applyTaxes: true);

                $posted++;
            }
        }

        $this->info("Nightly room charge posting complete for {$date}: {$posted} charge(s) posted.");

        return self::SUCCESS;
    }
}

