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
use App\Services\Payments\FlutterwaveService;
use App\Services\Payments\PaystackService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

        // Race-condition-proof idempotent settlement: DB transaction + Folio row lock + unique (hotel_id, reference) index
        try {
            $result = DB::transaction(function () use ($folio, $hotel, $parsed, $recordPayment, $method, $gatewayLabel) {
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
                    'notes' => "Online payment settled via {$gatewayLabel} webhook",
                    'gateway_response' => $parsed['gateway_response'],
                ]);

                // Confirm tentative online reservation and clear hold expiry so it can never be auto-released
                if ($lockedFolio->reservation && $lockedFolio->reservation->status === ReservationStatusEnum::Tentative) {
                    $lockedFolio->reservation->update([
                        'status' => ReservationStatusEnum::Confirmed->value,
                        'hold_expires_at' => null,
                    ]);
                }

                return 'processed';
            });
        } catch (QueryException $e) {
            // Unique constraint fallback if two concurrent webhook retries race past exists()
            $sqlState = (string) ($e->errorInfo[0] ?? '');
            if ($sqlState === '23000' || str_contains(strtolower($e->getMessage()), 'unique')) {
                Log::info("{$gatewayLabel} webhook duplicate caught by DB unique index", [
                    'hotel_id' => $hotel->id,
                    'reference' => $parsed['reference'],
                ]);

                return response()->json(['status' => 'duplicate'], 200);
            }

            throw $e;
        }

        if ($result === 'duplicate') {
            Log::info("{$gatewayLabel} webhook duplicate ignored (idempotent)", [
                'hotel_id' => $hotel->id,
                'reference' => $parsed['reference'],
            ]);

            return response()->json(['status' => 'duplicate'], 200);
        }

        Log::info("{$gatewayLabel} webhook payment settled", [
            'hotel_id' => $hotel->id,
            'folio_id' => $folio->id,
            'reference' => $parsed['reference'],
            'amount' => $parsed['amount'],
        ]);

        return response()->json(['status' => 'processed'], 200);
    }
}
