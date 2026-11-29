<?php

namespace App\Services\Payments;

use App\Models\Hotel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PaystackService implements PaymentGatewayInterface
{
    public function secretKey(Hotel $hotel): string
    {
        return (string) ($hotel->payment_gateway_config['paystack_secret_key']
            ?? config('services.paystack.secret_key')
            ?? env('PAYSTACK_SECRET_KEY', ''));
    }

    public function initialize(Hotel $hotel, array $payload): array
    {
        $secret = $this->secretKey($hotel);
        if ($secret === '') {
            throw new RuntimeException('Paystack Secret Key is not configured for this property.');
        }

        $amountKobo = (int) round(((float) $payload['amount']) * 100);

        $response = Http::withToken($secret)
            ->acceptJson()
            ->post('https://api.paystack.co/transaction/initialize', [
                'email' => $payload['email'],
                'amount' => $amountKobo,
                'reference' => $payload['reference'],
                'currency' => $hotel->currency_code ?: 'NGN',
                'callback_url' => $payload['callback_url'] ?? url('/dashboard'),
                'metadata' => [
                    'hotel_id' => $hotel->id,
                    'folio_id' => $payload['folio_id'],
                    'folio_number' => $payload['folio_number'] ?? null,
                ],
            ]);

        if (! $response->successful() || ! ($response->json('status') === true)) {
            throw new RuntimeException('Paystack initialization failed: ' . ($response->json('message') ?? $response->body()));
        }

        return [
            'authorization_url' => $response->json('data.authorization_url'),
            'reference' => $response->json('data.reference', $payload['reference']),
            'access_code' => $response->json('data.access_code'),
        ];
    }

    public function verifyWebhook(Hotel $hotel, Request $request): bool
    {
        $secret = $this->secretKey($hotel);
        if ($secret === '') {
            return false;
        }

        $signature = (string) $request->header('x-paystack-signature', '');
        if ($signature === '') {
            return false;
        }

        $computed = hash_hmac('sha512', $request->getContent(), $secret);

        return hash_equals($computed, $signature);
    }

    public function parseWebhookPayload(array $payload): ?array
    {
        if (($payload['event'] ?? null) !== 'charge.success') {
            return null;
        }

        $data = $payload['data'] ?? [];
        $meta = $data['metadata'] ?? [];

        if (empty($meta['folio_id']) || empty($data['reference'])) {
            return null;
        }

        $amountKobo = (int) ($data['amount'] ?? 0);

        return [
            'reference' => (string) $data['reference'],
            'amount' => bcdiv((string) $amountKobo, '100', 2),
            'folio_id' => (int) $meta['folio_id'],
            'hotel_id' => isset($meta['hotel_id']) ? (int) $meta['hotel_id'] : null,
            'gateway_response' => $payload,
        ];
    }
}

