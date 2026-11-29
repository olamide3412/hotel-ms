<?php

namespace App\Services\Notifications;

use App\Enums\HotelFeatureEnum;
use App\Models\Hotel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log as LaravelLog;

class SmsService
{
    public function send(Hotel $hotel, string $phone, string $message): array
    {
        if (! $hotel->hasFeature(HotelFeatureEnum::SmsNotifications)) {
            return ['sent' => false, 'reason' => 'SMS notifications disabled for this property'];
        }

        $normalizedPhone = $this->normalizeNigerianPhone($phone);
        $config = $hotel->sms_config ?? [];
        $provider = $config['provider'] ?? 'log';
        $apiKey = $config['api_key'] ?? '';
        $senderId = $config['sender_id'] ?? 'HotelMS';

        if ($provider === 'termii' && $apiKey !== '') {
            $response = Http::acceptJson()->post('https://api.ng.termii.com/api/sms/send', [
                'to' => ltrim($normalizedPhone, '+'),
                'from' => $senderId,
                'sms' => $message,
                'type' => 'plain',
                'channel' => 'generic',
                'api_key' => $apiKey,
            ]);

            $ok = $response->successful();
            $this->recordAudit($hotel, $normalizedPhone, $provider, $ok);

            return ['sent' => $ok, 'provider' => 'termii', 'response' => $response->json()];
        }

        if ($provider === 'africastalking' && $apiKey !== '') {
            $username = $config['username'] ?? 'sandbox';
            $response = Http::withHeaders(['apiKey' => $apiKey])
                ->asForm()
                ->acceptJson()
                ->post('https://api.africastalking.com/version1/messaging', [
                    'username' => $username,
                    'to' => $normalizedPhone,
                    'message' => $message,
                    'from' => $senderId,
                ]);

            $ok = $response->successful();
            $this->recordAudit($hotel, $normalizedPhone, $provider, $ok);

            return ['sent' => $ok, 'provider' => 'africastalking', 'response' => $response->json()];
        }

        // Default resilient local log driver
        LaravelLog::info("[HotelMS SMS:{$hotel->slug}] To: {$normalizedPhone} | Msg: {$message}");
        $this->recordAudit($hotel, $normalizedPhone, 'log', true);

        return ['sent' => true, 'provider' => 'log', 'to' => $normalizedPhone];
    }

    public function normalizeNigerianPhone(string $phone): string
    {
        $clean = preg_replace('/[^0-9+]/', '', trim($phone));
        if (str_starts_with($clean, '0') && strlen($clean) === 11) {
            return '+234' . substr($clean, 1);
        }
        if (str_starts_with($clean, '234') && ! str_starts_with($clean, '+')) {
            return '+' . $clean;
        }
        return $clean;
    }

    private function recordAudit(Hotel $hotel, string $phone, string $provider, bool $ok): void
    {
        if (function_exists('log_new')) {
            $status = $ok ? 'dispatched' : 'failed';
            log_new("SMS ({$provider}) {$status} to {$phone} for {$hotel->name}");
        }
    }
}

