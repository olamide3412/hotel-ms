<?php

namespace App\Services\Payments;

use App\Models\Hotel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FlutterwaveService implements PaymentGatewayInterface
{
    public function secretKey(Hotel $hotel): string
    {
        return (string) ($hotel->payment_gateway_config['flutterwave_secret_key']
            ?? config('services.flutterwave.secret_key')
            ?? env('FLW_SECRET_KEY', ''));
    }

    public function webhookHash(Hotel $hotel): string
    {
        return (string) ($hotel->payment_gateway_config['flutterwave_webhook_hash']
            ?? config('services.flutterwave.webhook_hash')
            ?? env('FLW_WEBHOOK_HASH', ''));
    }

    public function initialize(Hotel $hotel, array $payload): array
    {
        $secret = $this->secretKey($hotel);
        if ($secret === '') {
            throw new RuntimeException('Flutterwave Secret Key is not configured for this property.');
        }

        $response = Http::withToken($secret)
            ->acceptJson()
            ->post('https://api.flutterwave.com/v3/payments', [
                'tx_ref' => $payload['reference'],
                'amount' => (float) $payload['amount'],
                'currency' => $hotel->currency_code ?: 'NGN',
                'redirect_url' => $payload['callback_url'] ?? url('/dashboard'),
                'customer' => [
                    'email' => $payload['email'],
                    'name' => $payload['customer_name'] ?? 'Hotel Guest',
                ],
                'meta' => [
                    'hotel_id' => $hotel->id,
                    'folio_id' => $payload['folio_id'],
                    'folio_number' => $payload['folio_number'] ?? null,
                ],
                'customizations' => [
                    'title' => $hotel->name,
                    'description' => 'Folio #' . ($payload['folio_number'] ?? $payload['folio_id']),
                ],
            ]);

        if (! $response->successful() || ($response->json('status') !== 'success')) {
            throw new RuntimeException('Flutterwave initialization failed: ' . ($response->json('message') ?? $response->body()));
        }

        return [
            'authorization_url' => $response->json('data.link'),
            'reference' => $payload['reference'],
        ];
    }

    public function verifyWebhook(Hotel $hotel, Request $request): bool
    {
        $expectedHash = $this->webhookHash($hotel);
        if ($expectedHash === '') {
            return false;
        }

        $incoming = (string) $request->header('verif-hash', '');

        return $incoming !== '' && hash_equals($expectedHash, $incoming);
    }

    public function parseWebhookPayload(array $payload): ?array
    {
        $event = $payload['event'] ?? null;
        $data = $payload['data'] ?? [];

        if ($event !== 'charge.completed' || ($data['status'] ?? null) !== 'successful') {
            return null;
        }

        $meta = $payload['meta_data'] ?? $data['meta'] ?? [];
        $reference = $data['tx_ref'] ?? null;

        if (empty($meta['folio_id']) || empty($reference)) {
            return null;
        }

        return [
            'reference' => (string) $reference,
            'amount' => number_format((float) ($data['amount'] ?? 0), 2, '.', ''),
            'folio_id' => (int) $meta['folio_id'],
            'hotel_id' => isset($meta['hotel_id']) ? (int) $meta['hotel_id'] : null,
            'gateway_response' => $payload,
        ];
    }
}

