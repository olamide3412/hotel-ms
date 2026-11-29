<?php

namespace App\Services\Payments;

use App\Models\Hotel;
use Illuminate\Http\Request;

interface PaymentGatewayInterface
{
    /**
     * Initialize an online payment session and return ['authorization_url' => string, 'reference' => string].
     */
    public function initialize(Hotel $hotel, array $payload): array;

    /**
     * Verify webhook signature authenticity for the given hotel.
     */
    public function verifyWebhook(Hotel $hotel, Request $request): bool;

    /**
     * Extract normalized payment data from a verified webhook payload, or null if event is not a successful charge.
     * Returns ['reference', 'amount', 'folio_id', 'hotel_id', 'gateway_response'].
     */
    public function parseWebhookPayload(array $payload): ?array;
}

