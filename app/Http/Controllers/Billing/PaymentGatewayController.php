<?php

namespace App\Http\Controllers\Billing;

use App\Actions\Billing\RecordPaymentAction;
use App\Enums\HotelFeatureEnum;
use App\Enums\PaymentMethodEnum;
use App\Http\Controllers\Controller;
use App\Models\Folio;
use App\Models\Hotel;
use App\Models\Payment;
use App\Services\Payments\FlutterwaveService;
use App\Services\Payments\PaystackService;
use Illuminate\Http\Request;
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

    public function paystackWebhook(Request $request, PaystackService $service, RecordPaymentAction $recordPayment)
    {
        $parsed = $service->parseWebhookPayload($request->all());
        if (! $parsed) {
            return response()->json(['status' => 'ignored'], 200);
        }

        $folio = Folio::withoutGlobalScopes()->find($parsed['folio_id']);
        if (! $folio) {
            return response()->json(['error' => 'Folio not found'], 404);
        }

        $hotel = Hotel::find($folio->hotel_id);
        if (! $hotel || ! $hotel->hasFeature(HotelFeatureEnum::Paystack)) {
            return response()->json(['error' => 'Paystack disabled for property'], 403);
        }

        if (! $service->verifyWebhook($hotel, $request)) {
            return response()->json(['error' => 'Invalid signature'], 401);
        }

        // Strict reference idempotency
        $existing = Payment::withoutGlobalScopes()
            ->where('hotel_id', $hotel->id)
            ->where('reference', $parsed['reference'])
            ->first();

        if (! $existing) {
            $recordPayment->execute($folio, [
                'method' => PaymentMethodEnum::Paystack->value,
                'amount' => $parsed['amount'],
                'reference' => $parsed['reference'],
                'notes' => 'Online payment settled via Paystack webhook',
                'gateway_response' => $parsed['gateway_response'],
            ]);
        }

        return response()->json(['status' => 'processed'], 200);
    }

    public function flutterwaveWebhook(Request $request, FlutterwaveService $service, RecordPaymentAction $recordPayment)
    {
        $parsed = $service->parseWebhookPayload($request->all());
        if (! $parsed) {
            return response()->json(['status' => 'ignored'], 200);
        }

        $folio = Folio::withoutGlobalScopes()->find($parsed['folio_id']);
        if (! $folio) {
            return response()->json(['error' => 'Folio not found'], 404);
        }

        $hotel = Hotel::find($folio->hotel_id);
        if (! $hotel || ! $hotel->hasFeature(HotelFeatureEnum::Flutterwave)) {
            return response()->json(['error' => 'Flutterwave disabled for property'], 403);
        }

        if (! $service->verifyWebhook($hotel, $request)) {
            return response()->json(['error' => 'Invalid webhook hash'], 401);
        }

        $existing = Payment::withoutGlobalScopes()
            ->where('hotel_id', $hotel->id)
            ->where('reference', $parsed['reference'])
            ->first();

        if (! $existing) {
            $recordPayment->execute($folio, [
                'method' => PaymentMethodEnum::Flutterwave->value,
                'amount' => $parsed['amount'],
                'reference' => $parsed['reference'],
                'notes' => 'Online payment settled via Flutterwave webhook',
                'gateway_response' => $parsed['gateway_response'],
            ]);
        }

        return response()->json(['status' => 'processed'], 200);
    }
}

