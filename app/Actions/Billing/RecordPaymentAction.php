<?php

namespace App\Actions\Billing;

use App\Enums\PaymentMethodEnum;
use App\Models\Folio;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordPaymentAction
{
    public function execute(Folio $folio, array $data): Payment
    {
        $amount = $data['amount'] ?? null;
        if ($amount === null && isset($data['amount_kobo'])) {
            $amount = bcdiv((string) $data['amount_kobo'], '100', 2);
        }
        $amount = number_format((float) ($amount ?? 0), 2, '.', '');

        if ((float) $amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Payment amount must be greater than zero.',
            ]);
        }

        return DB::transaction(function () use ($folio, $data, $amount) {
            $hotelId = $folio->hotel_id;
            $month = Carbon::now()->format('Ym');

            $method = $data['method'] instanceof PaymentMethodEnum
                ? $data['method']->value
                : ($data['method'] ?? PaymentMethodEnum::Cash->value);

            // Idempotency check: prevent duplicate submission within 30 seconds on network blips
            // (scoped by method; bypassed only for explicit multi-row split payments on the same request)
            if (empty($data['skip_duplicate_check'])) {
                $duplicate = Payment::where('hotel_id', $hotelId)
                    ->where('folio_id', $folio->id)
                    ->where('method', $method)
                    ->where('amount', $amount)
                    ->where('created_at', '>=', Carbon::now()->subSeconds(30))
                    ->when(! empty($data['reference']), fn ($q) => $q->where('reference', $data['reference']))
                    ->first();

                if ($duplicate) {
                    return $duplicate;
                }
            }

            // Sequential payment number
            $count = Payment::where('hotel_id', $hotelId)
                ->whereYear('created_at', Carbon::now()->year)
                ->whereMonth('created_at', Carbon::now()->month)
                ->count() + 1;

            $paymentNumber = sprintf("PMT-%s-%04d", $month, $count);

            $payment = Payment::create([
                'hotel_id' => $hotelId,
                'folio_id' => $folio->id,
                'payment_number' => $paymentNumber,
                'method' => $method,
                'amount' => $amount,
                'reference' => $data['reference'] ?? null,
                'bank_name' => $data['bank_name'] ?? null,
                'notes' => $data['notes'] ?? null,
                'gateway_response' => $data['gateway_response'] ?? null,
                'received_by' => $data['received_by'] ?? auth()->id(),
                'received_at' => $data['received_at'] ?? Carbon::now(),
            ]);

            log_new("Payment of ₦{$amount} recorded on Folio #{$folio->folio_number} via {$method} (Payment #{$paymentNumber})");

            return $payment;
        });
    }
}
