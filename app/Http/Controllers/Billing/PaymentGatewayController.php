<?php

namespace App\Http\Controllers\Billing;

use App\Actions\Billing\RecordPaymentAction;
use App\Enums\HotelFeatureEnum;
use App\Enums\PaymentMethodEnum;
use App\Enums\ReservationStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Folio;
use App\Models\Hotel;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Payments\FlutterwaveService;
use App\Services\Payments\PaystackService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

class PaymentGatewayController extends Controller
{
    public function initializePaystack(Request $request, Folio $folio, PaystackService $service)
    {
        return $this->initializeGateway($request, $folio, $service, 'PSK');
    }

    public function initializeFlutterwave(Request $request, Folio $folio, FlutterwaveService $service)
    {
        return $this->initializeGateway($request, $folio, $service, 'FLW');
    }

    private function initializeGateway(Request $request, Folio $folio, PaystackService|FlutterwaveService $service, string $prefix)
    {
        if ($folio->isLockedForBilling()) {
            return response()->json([
                'status' => 'error',
                'message' => $folio->billingLockReason(),
            ], 422);
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'email' => ['nullable', 'email'],
        ]);

        $hotel = $folio->hotel ?: Hotel::findOrFail($folio->hotel_id);
        $email = $validated['email'] ?? $folio->guest?->email ?? $hotel->email ?? 'guest@hotelms.ng';
        $reference = sprintf('%s-%d-FOL%d-%s', $prefix, $hotel->id, $folio->id, strtoupper(Str::random(8)));

        try {
            $result = $service->initialize($hotel, [
                'email' => $email,
                'amount' => number_format((float) $validated['amount'], 2, '.', ''),
                'reference' => $reference,
                'folio_id' => $folio->id,
                'folio_number' => $folio->folio_number,
                'customer_name' => $folio->guest?->full_name ?? 'Hotel Guest',
                'callback_url' => route('billing.folios.show', $folio->id),
            ]);

            return response()->json([
                'status' => 'ok',
                'authorization_url' => $result['authorization_url'],
                'reference' => $result['reference'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function paystackWebhook(Request $request, PaystackService $service, RecordPaymentAction $recordPayment): JsonResponse
    {
        return $this->handleWebhook(
            $request,
            $service,
            $recordPayment,
            HotelFeatureEnum::Paystack,
            PaymentMethodEnum::Paystack,
            'Paystack'
        );
    }

    public function flutterwaveWebhook(Request $request, FlutterwaveService $service, RecordPaymentAction $recordPayment): JsonResponse
    {
        return $this->handleWebhook(
            $request,
            $service,
            $recordPayment,
            HotelFeatureEnum::Flutterwave,
            PaymentMethodEnum::Flutterwave,
            'Flutterwave'
        );
    }

    private function handleWebhook(
        Request $request,
        PaystackService|FlutterwaveService $service,
        RecordPaymentAction $recordPayment,
        HotelFeatureEnum $feature,
        PaymentMethodEnum $method,
        string $gatewayLabel
    ): JsonResponse {
        $parsed = $service->parseWebhookPayload($request->all());
        if (! $parsed) {
            return response()->json(['status' => 'ignored'], 200);
        }

        $folio = Folio::withoutGlobalScopes()->find($parsed['folio_id']);
        if (! $folio) {
            Log::warning("{$gatewayLabel} webhook ignored: Folio not found", [
                'folio_id' => $parsed['folio_id'],
                'reference' => $parsed['reference'],
            ]);

            return response()->json(['error' => 'Folio not found'], 404);
        }

        // Cross-tenant / branch tampering guard
        if (! empty($parsed['hotel_id']) && (int) $parsed['hotel_id'] !== (int) $folio->hotel_id) {
            Log::warning("{$gatewayLabel} webhook rejected: Hotel/Folio tenant mismatch", [
                'meta_hotel_id' => $parsed['hotel_id'],
                'folio_hotel_id' => $folio->hotel_id,
                'reference' => $parsed['reference'],
            ]);

            return response()->json(['error' => 'Tenant mismatch'], 403);
        }

        $hotel = Hotel::find($folio->hotel_id);
        if (! $hotel || ! $hotel->hasFeature($feature)) {
            return response()->json(['error' => "{$gatewayLabel} disabled for property"], 403);
        }

        // Strict HMAC / secret hash verification
        if (! $service->verifyWebhook($hotel, $request)) {
            Log::warning("{$gatewayLabel} webhook rejected: Invalid signature", [
                'hotel_id' => $hotel->id,
                'reference' => $parsed['reference'],
                'ip' => $request->ip(),
            ]);

            return response()->json(['error' => 'Invalid signature'], 401);
        }

        // Currency integrity guard (prevents cross-currency spoofing)
        $expectedCurrency = strtoupper((string) ($hotel->currency_code ?: 'NGN'));
        if (! empty($parsed['currency']) && strtoupper($parsed['currency']) !== $expectedCurrency) {
            Log::warning("{$gatewayLabel} webhook rejected: Currency mismatch", [
                'hotel_id' => $hotel->id,
                'reference' => $parsed['reference'],
                'expected' => $expectedCurrency,
                'received' => $parsed['currency'],
            ]);

            return response()->json(['error' => 'Currency mismatch'], 422);
        }

        $result = $this->settleVerifiedPayment($hotel, $folio, $parsed, $recordPayment, $method, $gatewayLabel, 'webhook');

        if ($result === 'duplicate') {
            return response()->json(['status' => 'duplicate'], 200);
        }

        if ($result === 'missing') {
            return response()->json(['status' => 'ignored'], 200);
        }

        return response()->json(['status' => 'processed'], 200);
    }

    /**
     * Server-to-server callback verification when the guest returns from Paystack / Flutterwave.
     * Guarantees payments are recorded immediately even on localhost or when webhooks are delayed,
     * while remaining 100% idempotent with webhooks via DB lock + unique (hotel_id, reference).
     */
    public function verifyPublicCallback(
        Request $request,
        Hotel $hotel,
        PaystackService $paystack,
        FlutterwaveService $flutterwave,
        RecordPaymentAction $recordPayment
    ): JsonResponse {
        $validated = $request->validate([
            'reference' => ['nullable', 'string', 'max:120'],
            'trxref' => ['nullable', 'string', 'max:120'],
            'tx_ref' => ['nullable', 'string', 'max:120'],
            'transaction_id' => ['nullable', 'string', 'max:120'],
        ]);

        $rawRef = trim((string) ($validated['reference'] ?? $validated['trxref'] ?? $validated['tx_ref'] ?? ''));
        $transactionId = trim((string) ($validated['transaction_id'] ?? ''));

        if ($rawRef === '' && $transactionId === '') {
            return response()->json([
                'status' => 'failed',
                'message' => 'Missing payment reference to verify.',
            ], 422);
        }

        $isFlutterwave = str_starts_with(strtoupper($rawRef), 'FLW-') || $transactionId !== '';

        if ($isFlutterwave) {
            if (! $hotel->hasFeature(HotelFeatureEnum::Flutterwave)) {
                return response()->json(['status' => 'failed', 'message' => 'Flutterwave is disabled for this hotel.'], 422);
            }

            $verifyResp = $flutterwave->verifyTransaction($hotel, $transactionId !== '' ? $transactionId : $rawRef);
            $data = $verifyResp['data'] ?? [];
            $txStatus = strtolower((string) ($data['status'] ?? ''));

            if (($verifyResp['status'] ?? null) !== 'success' || ! in_array($txStatus, ['successful', 'completed'], true)) {
                $reason = (string) ($verifyResp['message'] ?? $txStatus ?: 'unverified');
                \App\Models\Log::withoutGlobalScopes()->create([
                    'hotel_id' => $hotel->id,
                    'user_id' => auth()->id(),
                    'log' => "Online payment verification failed (Flutterwave) for ref {$rawRef}: {$reason}",
                ]);

                return response()->json([
                    'status' => 'failed',
                    'message' => "Flutterwave payment was not completed ({$reason}).",
                ], 422);
            }

            $meta = $data['meta'] ?? $verifyResp['meta_data'] ?? [];
            $verifiedRef = trim((string) ($data['tx_ref'] ?? $rawRef));
            $folioId = isset($meta['folio_id']) ? (int) $meta['folio_id'] : $this->extractFolioIdFromRef($verifiedRef);
            $amount = number_format((float) ($data['amount'] ?? 0), 2, '.', '');
            $currency = strtoupper((string) ($data['currency'] ?? 'NGN'));
            $method = PaymentMethodEnum::Flutterwave;
            $gatewayLabel = 'Flutterwave';
        } else {
            if (! $hotel->hasFeature(HotelFeatureEnum::Paystack)) {
                return response()->json(['status' => 'failed', 'message' => 'Paystack is disabled for this hotel.'], 422);
            }

            $verifyResp = $paystack->verifyTransaction($hotel, $rawRef);
            $data = $verifyResp['data'] ?? [];
            $txStatus = strtolower((string) ($data['status'] ?? ''));

            if (($verifyResp['status'] ?? false) !== true || $txStatus !== 'success') {
                $reason = (string) ($verifyResp['message'] ?? $txStatus ?: 'unverified');
                \App\Models\Log::withoutGlobalScopes()->create([
                    'hotel_id' => $hotel->id,
                    'user_id' => auth()->id(),
                    'log' => "Online payment verification failed (Paystack) for ref {$rawRef}: {$reason}",
                ]);

                return response()->json([
                    'status' => 'failed',
                    'message' => "Paystack payment was not completed ({$reason}).",
                ], 422);
            }

            $meta = $data['metadata'] ?? [];
            $verifiedRef = trim((string) ($data['reference'] ?? $rawRef));
            $folioId = isset($meta['folio_id']) ? (int) $meta['folio_id'] : $this->extractFolioIdFromRef($verifiedRef);
            $amountKobo = (int) ($data['amount'] ?? 0);
            $amount = bcdiv((string) $amountKobo, '100', 2);
            $currency = strtoupper((string) ($data['currency'] ?? 'NGN'));
            $method = PaymentMethodEnum::Paystack;
            $gatewayLabel = 'Paystack';
        }

        if (! $folioId || (float) $amount <= 0) {
            return response()->json([
                'status' => 'failed',
                'message' => 'Verified payment could not be matched to a valid booking folio.',
            ], 422);
        }

        $expectedCurrency = strtoupper((string) ($hotel->currency_code ?: 'NGN'));
        if ($currency !== '' && $currency !== $expectedCurrency) {
            return response()->json([
                'status' => 'failed',
                'message' => 'Payment currency mismatch.',
            ], 422);
        }

        $folio = Folio::withoutGlobalScopes()
            ->with('reservation')
            ->where('hotel_id', $hotel->id)
            ->find($folioId);

        if (! $folio) {
            return response()->json([
                'status' => 'failed',
                'message' => 'Booking folio not found for this property.',
            ], 404);
        }

        $parsed = [
            'reference' => $verifiedRef,
            'amount' => $amount,
            'currency' => $currency,
            'folio_id' => $folio->id,
            'hotel_id' => $hotel->id,
            'gateway_response' => $verifyResp,
        ];

        $result = $this->settleVerifiedPayment($hotel, $folio, $parsed, $recordPayment, $method, $gatewayLabel, 'callback');

        return response()->json([
            'status' => 'paid',
            'already_settled' => $result === 'duplicate',
            'reservation_number' => $folio->reservation?->reservation_number,
            'folio_number' => $folio->folio_number,
            'amount_paid' => (float) $amount,
            'message' => 'Payment verified and recorded on your booking!',
        ]);
    }

    private function extractFolioIdFromRef(string $reference): ?int
    {
        if (preg_match('/FOL(\d+)/i', $reference, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    private function settleVerifiedPayment(
        Hotel $hotel,
        Folio $folio,
        array $parsed,
        RecordPaymentAction $recordPayment,
        PaymentMethodEnum $method,
        string $gatewayLabel,
        string $channel = 'webhook'
    ): string {
        // Race-condition-proof idempotent settlement: DB transaction + Folio row lock + unique (hotel_id, reference) index
        try {
            $result = DB::transaction(function () use ($folio, $hotel, $parsed, $recordPayment, $method, $gatewayLabel, $channel) {
                $lockedFolio = Folio::withoutGlobalScopes()
                    ->with('reservation')
                    ->lockForUpdate()
                    ->find($folio->id);

                if (! $lockedFolio) {
                    return 'missing';
                }

                $alreadyRecorded = Payment::withoutGlobalScopes()
                    ->where('hotel_id', $hotel->id)
                    ->where('reference', $parsed['reference'])
                    ->exists();

                if ($alreadyRecorded) {
                    return 'duplicate';
                }

                $recordPayment->execute($lockedFolio, [
                    'method' => $method->value,
                    'amount' => $parsed['amount'],
                    'reference' => $parsed['reference'],
                    'notes' => "Online payment settled via {$gatewayLabel} ({$channel})",
                    'gateway_response' => $parsed['gateway_response'],
                ]);

                // Confirm tentative online reservation (+ any multi-room child reservations) and clear hold expiry
                if ($lockedFolio->reservation && $lockedFolio->reservation->status === ReservationStatusEnum::Tentative) {
                    $primaryRes = $lockedFolio->reservation;
                    $primaryRes->update([
                        'status' => ReservationStatusEnum::Confirmed->value,
                        'hold_expires_at' => null,
                    ]);

                    Reservation::withoutGlobalScopes()
                        ->where('hotel_id', $hotel->id)
                        ->where('reservation_number', 'like', $primaryRes->reservation_number . '-R%')
                        ->where('status', ReservationStatusEnum::Tentative->value)
                        ->update([
                            'status' => ReservationStatusEnum::Confirmed->value,
                            'hold_expires_at' => null,
                        ]);
                }

                return 'processed';
            });
        } catch (QueryException $e) {
            // Unique constraint fallback if webhook & callback race past exists()
            $sqlState = (string) ($e->errorInfo[0] ?? '');
            if ($sqlState === '23000' || str_contains(strtolower($e->getMessage()), 'unique')) {
                Log::info("{$gatewayLabel} {$channel} duplicate caught by DB unique index", [
                    'hotel_id' => $hotel->id,
                    'reference' => $parsed['reference'],
                ]);

                return 'duplicate';
            }

            throw $e;
        }

        if ($result === 'duplicate') {
            Log::info("{$gatewayLabel} {$channel} duplicate ignored (idempotent)", [
                'hotel_id' => $hotel->id,
                'reference' => $parsed['reference'],
            ]);

            return 'duplicate';
        }

        if ($result !== 'processed') {
            return $result;
        }

        // Queue booking confirmation email now that online payment is verified & settled
        $settledFolio = Folio::withoutGlobalScopes()
            ->with(['reservation.guest', 'reservation.roomType', 'reservation.folio'])
            ->find($folio->id);

        $confirmedRes = $settledFolio?->reservation;
        $guestEmail = $confirmedRes?->guest?->email;
        if ($confirmedRes && ! empty($guestEmail)) {
            try {
                $roomCount = 1 + Reservation::withoutGlobalScopes()
                    ->where('hotel_id', $hotel->id)
                    ->where('reservation_number', 'like', $confirmedRes->reservation_number . '-R%')
                    ->count();

                $slipUrl = URL::temporarySignedRoute(
                    'public.bookings.slip',
                    now()->addDays(30),
                    ['reservation' => $confirmedRes->id]
                );

                $mailerName = \App\Support\HotelMailer::resolveMailer('reservations');
                $pendingMail = Mail::mailer($mailerName)->to($guestEmail);

                $branchBcc = \App\Support\HotelMailer::branchBcc('reservations', $hotel, $guestEmail);
                if ($branchBcc) {
                    $pendingMail->bcc($branchBcc);
                }

                $pendingMail->queue(
                    new \App\Mail\BookingConfirmationMail(
                        $hotel,
                        $confirmedRes,
                        max(0, (float) $settledFolio->balance()),
                        $roomCount,
                        $slipUrl
                    )
                );
            } catch (Throwable $e) {
                Log::warning("{$gatewayLabel} confirmation email failed: " . $e->getMessage());
            }
        }

        Log::info("{$gatewayLabel} {$channel} payment settled", [
            'hotel_id' => $hotel->id,
            'folio_id' => $folio->id,
            'reference' => $parsed['reference'],
            'amount' => $parsed['amount'],
        ]);

        return 'processed';
    }
}
