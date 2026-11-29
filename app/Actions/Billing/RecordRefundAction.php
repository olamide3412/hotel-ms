<?php

namespace App\Actions\Billing;

use App\Enums\PaymentMethodEnum;
use App\Models\Folio;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordRefundAction
{
    public function execute(Folio $folio, array $data): Payment
    {
        $amount = number_format((float) ($data['amount'] ?? 0), 2, '.', '');
        if ((float) $amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Refund amount must be greater than zero.']);
        }

        $reason = trim((string) ($data['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'A mandatory reason is required for refunds.']);
        }

        return DB::transaction(function () use ($folio, $data, $amount, $reason) {
            $month = Carbon::now()->format('Ym');
            $count = Payment::where('hotel_id', $folio->hotel_id)
                ->whereYear('created_at', Carbon::now()->year)
                ->whereMonth('created_at', Carbon::now()->month)
                ->count() + 1;

            $refundNumber = sprintf('RFD-%s-%04d', $month, $count);

            $payment = Payment::create([
                'hotel_id' => $folio->hotel_id,
                'folio_id' => $folio->id,
                'payment_number' => $refundNumber,
                'method' => $data['method'] ?? PaymentMethodEnum::BankTransfer->value,
                'amount' => '-' . $amount,
                'reference' => $data['reference'] ?? $refundNumber,
                'bank_name' => $data['bank_name'] ?? null,
                'notes' => "REFUND: {$reason}",
                'received_by' => $data['approved_by'] ?? auth()->id(),
                'received_at' => Carbon::now(),
            ]);

            if (function_exists('log_new')) {
                log_new("Issued refund of ₦{$amount} on Folio #{$folio->folio_number} ({$refundNumber}). Reason: {$reason}");
            }

            return $payment;
        });
    }
}

