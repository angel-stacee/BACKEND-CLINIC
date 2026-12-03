<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsOtpSender
{
    public function send(string $phone, string $otp): bool
    {
        $apiKey = (string) config('services.textbee.api_key', '');
        $deviceId = (string) config('services.textbee.device_id', '');

        if ($apiKey === '' || $deviceId === '') {
            return false;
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
}
