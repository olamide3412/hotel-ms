<?php

namespace App\Console\Commands;

use App\Actions\Billing\PostFolioChargeAction;
use App\Enums\FolioItemSourceEnum;
use App\Enums\FolioStatusEnum;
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
    protected $description = 'Post nightly room charges to open folios for checked-in guests on properties with nightly_auto_posting enabled (skipping nights already billed upfront).';

    public function handle(PostFolioChargeAction $postCharge): int
    {
        $date = $this->option('date') ?: Carbon::today('Africa/Lagos')->toDateString();
        $businessDay = Carbon::parse($date)->startOfDay();
        $dateTag = "[Nightly {$date}]";
        $posted = 0;
        $skippedAlreadyBilled = 0;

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
                if (! $reservation->folio || $reservation->folio->status === FolioStatusEnum::Closed) {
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

                // Prevent double-charging when the stay (or tonight's night) was already billed upfront
                // at booking/extension (including guests who paid ahead of time).
                $arrivalDay = Carbon::parse($reservation->arrival_date)->startOfDay();
                $currentNightNumber = max(1, (int) $arrivalDay->diffInDays($businessDay) + 1);

                $billedRoomNights = (int) FolioItem::where('folio_id', $reservation->folio->id)
                    ->where('source_type', FolioItemSourceEnum::RoomCharge->value)
                    ->where('is_void', false)
                    ->where('amount', '>', 0)
                    ->sum('quantity');

                if ($billedRoomNights >= $currentNightNumber) {
                    $skippedAlreadyBilled++;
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

        $this->info("Nightly room charge posting complete for {$date}: {$posted} charge(s) posted, {$skippedAlreadyBilled} already-billed stay(s) skipped.");

        return self::SUCCESS;
    }
}

