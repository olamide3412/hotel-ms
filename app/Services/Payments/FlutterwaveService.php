<?php

namespace App\Services\Payments;

use App\Models\Hotel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FlutterwaveService implements PaymentGatewayInterface
{
    public function secretKey(Hotel $hotel): string
    {
        $hotelKey = trim((string) ($hotel->payment_gateway_config['flutterwave_secret_key'] ?? ''));

        return $hotelKey !== ''
            ? $hotelKey
            : trim((string) config('services.flutterwave.secret_key', ''));
    }

    public function webhookHash(Hotel $hotel): string
    {
        $hotelHash = trim((string) ($hotel->payment_gateway_config['flutterwave_webhook_hash'] ?? ''));

        return $hotelHash !== ''
            ? $hotelHash
            : trim((string) config('services.flutterwave.secret_hash', ''));
    }

    public function baseUrl(): string
    {
        return rtrim((string) config('services.flutterwave.base_url', 'https://api.flutterwave.com/v3'), '/');
    }

    public function initialize(Hotel $hotel, array $payload): array
    {
        $secret = $this->secretKey($hotel);
        if ($secret === '') {
            throw new RuntimeException('Flutterwave Secret Key is not configured.');
        }

        $amount = round((float) $payload['amount'], 2);
        if ($amount <= 0) {
            throw new RuntimeException('Payment amount must be greater than zero.');
        }

        $response = Http::withToken($secret)
            ->acceptJson()
            ->timeout(15)
            ->post("{$this->baseUrl()}/payments", [
                'tx_ref' => $payload['reference'],
                'amount' => $amount,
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
            Log::error('Flutterwave initialize failed', [
                'hotel_id' => $hotel->id,
                'reference' => $payload['reference'] ?? null,
                'http_status' => $response->status(),
                'message' => $response->json('message'),
            ]);
            throw new RuntimeException('Flutterwave initialization failed: ' . ($response->json('message') ?? $response->body()));
        }

        return [
            'authorization_url' => $response->json('data.link'),
            'reference' => $payload['reference'],
        ];
    }

    public function verifyTransaction(Hotel $hotel, string|int $transactionIdOrRef): array
    {
        $secret = $this->secretKey($hotel);
        if ($secret === '') {
            return ['status' => 'error', 'message' => 'Flutterwave Secret Key is not configured.'];
        }

        try {
            $response = is_numeric($transactionIdOrRef)
                ? Http::withToken($secret)->acceptJson()->timeout(15)->get("{$this->baseUrl()}/transactions/{$transactionIdOrRef}/verify")
                : Http::withToken($secret)->acceptJson()->timeout(15)->get("{$this->baseUrl()}/transactions/verify_by_reference", [
                    'tx_ref' => $transactionIdOrRef,
                ]);

            return is_array($response->json()) ? $response->json() : ['status' => 'error'];
        } catch (\Throwable $e) {
            Log::error('Flutterwave verifyTransaction exception', [
                'hotel_id' => $hotel->id,
                'reference' => $transactionIdOrRef,
                'exception' => $e->getMessage(),
            ]);

            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    public function verifyWebhook(Hotel $hotel, Request $request): bool
    {
        $expectedHash = $this->webhookHash($hotel);
        if ($expectedHash === '') {
            return false;
        }

        // cPanel / Apache CGI header fallback
        $incoming = (string) (
            $request->header('verif-hash')
            ?: ($_SERVER['HTTP_VERIF_HASH'] ?? $_SERVER['REDIRECT_HTTP_VERIF_HASH'] ?? '')
        );

        return $incoming !== '' && hash_equals($expectedHash, $incoming);
    }

    public function parseWebhookPayload(array $payload): ?array
    {
        $event = $payload['event'] ?? null;
        $data = $payload['data'] ?? [];
        $status = strtolower((string) ($data['status'] ?? ''));

        if ($event !== 'charge.completed' || ! in_array($status, ['successful', 'completed'], true)) {
            return null;
        }

        $meta = $payload['meta_data'] ?? $data['meta'] ?? [];
        $reference = $data['tx_ref'] ?? null;
        $amount = (float) ($data['amount'] ?? 0);

        if (empty($meta['folio_id']) || empty($reference) || $amount <= 0) {
            return null;
        }

        return [
            'reference' => trim((string) $reference),
            'amount' => number_format($amount, 2, '.', ''),
            'currency' => strtoupper((string) ($data['currency'] ?? 'NGN')),
            'folio_id' => (int) $meta['folio_id'],
            'hotel_id' => isset($meta['hotel_id']) ? (int) $meta['hotel_id'] : null,
            'gateway_response' => $payload,
        ];
    }
}
