<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsOtpSender
{
    public function send(string $phone, string $otp): bool
    {
        $apiKey = (string) config('services.textbee.api_key', '');
        $deviceId = (string) config('services.textbee.device_id', '');

        if ($apiKey === '') {
            return false;
        }

        if ($deviceId === '') {
            $deviceId = $this->resolveDefaultDeviceId($apiKey);
            if ($deviceId === '') {
                Log::warning('SMS OTP skipped: no TextBee device registered for this API key.');
                return false;
            }
        }

        $normalized = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($normalized, '09') && strlen($normalized) === 11) {
            $normalized = '+63' . substr($normalized, 1);
        } elseif (str_starts_with($normalized, '63') && strlen($normalized) === 12) {
            $normalized = '+' . $normalized;
        } elseif (! str_starts_with($phone, '+')) {
            return false;
        } else {
            $normalized = '+' . $normalized;
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withHeaders(['x-api-key' => $apiKey])
                ->connectTimeout(5)
                ->timeout(10)
                ->post("https://api.textbee.dev/api/v1/gateway/devices/{$deviceId}/send-sms", [
                    'recipients' => [$normalized],
                    'message' => "TCC Clinic Verification Code: {$otp}. Valid for 15 minutes. Do not share this code.",
                ]);

            if ($response->failed()) {
                Log::error('SMS OTP delivery failed.', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::error('SMS OTP delivery exception.', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function resolveDefaultDeviceId(string $apiKey): string
    {
        $cacheKey = 'textbee_default_device_' . substr(hash('sha256', $apiKey), 0, 12);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        try {
            $response = Http::acceptJson()
                ->withHeaders(['x-api-key' => $apiKey])
                ->connectTimeout(5)
                ->timeout(10)
                ->get('https://api.textbee.dev/api/v1/gateway/devices');

            if ($response->failed()) {
                return '';
            }

            $devices = $response->json('data', []);
            if (! is_array($devices) || $devices === []) {
                return '';
            }

            foreach ($devices as $device) {
                $id = (string) ($device['_id'] ?? $device['id'] ?? '');
                if ($id !== '' && ($device['enabled'] ?? true)) {
                    Cache::put($cacheKey, $id, now()->addMinutes(10));
                    return $id;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Failed to resolve TextBee device ID.', ['error' => $e->getMessage()]);
        }

        return '';
    }
}
