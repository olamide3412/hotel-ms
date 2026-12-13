<?php

namespace App\Services\Payments;

use App\Models\Hotel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class PaystackService implements PaymentGatewayInterface
{
    public function secretKey(Hotel $hotel): string
    {
        $hotelKey = trim((string) ($hotel->payment_gateway_config['paystack_secret_key'] ?? ''));

        return $hotelKey !== ''
            ? $hotelKey
            : trim((string) config('services.paystack.secret_key', ''));
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('services.paystack.base_url', 'https://api.paystack.co'), '/');
    }

    public function initialize(Hotel $hotel, array $payload): array
    {
        $secret = $this->secretKey($hotel);
        if ($secret === '') {
            throw new RuntimeException('Paystack Secret Key is not configured.');
        }

        $amountKobo = (int) round(((float) $payload['amount']) * 100);
        if ($amountKobo <= 0) {
            throw new RuntimeException('Payment amount must be greater than zero.');
        }

        $response = Http::withToken($secret)
            ->acceptJson()
            ->timeout(15)
            ->post("{$this->baseUrl()}/transaction/initialize", [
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
            Log::error('Paystack initialize failed', [
                'hotel_id' => $hotel->id,
                'reference' => $payload['reference'] ?? null,
                'http_status' => $response->status(),
                'message' => $response->json('message'),
            ]);
            throw new RuntimeException('Paystack initialization failed: ' . ($response->json('message') ?? $response->body()));
        }

        return [
            'authorization_url' => $response->json('data.authorization_url'),
            'reference' => $response->json('data.reference', $payload['reference']),
            'access_code' => $response->json('data.access_code'),
        ];
    }

    public function verifyTransaction(Hotel $hotel, string $reference): array
    {
        $secret = $this->secretKey($hotel);
        if ($secret === '') {
            return ['status' => false, 'message' => 'Paystack Secret Key is not configured.'];
        }

        try {
            $response = Http::withToken($secret)
                ->acceptJson()
                ->timeout(15)
                ->get("{$this->baseUrl()}/transaction/verify/" . rawurlencode($reference));

            return is_array($response->json()) ? $response->json() : ['status' => false];
        } catch (\Throwable $e) {
            Log::error('Paystack verifyTransaction exception', [
                'hotel_id' => $hotel->id,
                'reference' => $reference,
                'exception' => $e->getMessage(),
            ]);

            return ['status' => false, 'message' => $e->getMessage()];
        }
    }

    public function verifyWebhook(Hotel $hotel, Request $request): bool
    {
        $secret = $this->secretKey($hotel);
        if ($secret === '') {
            return false;
        }

        // cPanel / Apache CGI header fallback
        $signature = (string) (
            $request->header('x-paystack-signature')
            ?: ($_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? $_SERVER['REDIRECT_HTTP_X_PAYSTACK_SIGNATURE'] ?? '')
        );

        if ($signature === '') {
            return false;
        }

        $rawPayload = $request->getContent();
        if ($rawPayload === '') {
            $rawPayload = (string) file_get_contents('php://input');
        }

        $computed = hash_hmac('sha512', $rawPayload, $secret);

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
        if ($amountKobo <= 0) {
            return null;
        }

        return [
            'reference' => trim((string) $data['reference']),
            'amount' => bcdiv((string) $amountKobo, '100', 2),
            'currency' => strtoupper((string) ($data['currency'] ?? 'NGN')),
            'folio_id' => (int) $meta['folio_id'],
            'hotel_id' => isset($meta['hotel_id']) ? (int) $meta['hotel_id'] : null,
            'gateway_response' => $payload,
        ];
    }
}
