<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PasswordResetEmailSender
{
    public function send(User $user, string $otp): void
    {
        // 1. HARDCODE THE RESEND KEY HERE
        $apiKey = 're_your_actual_api_key_here'; 
        
        // 2. HARDCODE THE FROM ADDRESS (Must be onboarding@resend.dev until your domain is verified)
        $fromAddress = 'onboarding@resend.dev'; 
        $fromName = 'TCC Clinic';

        if ($apiKey === '') {
            throw new RuntimeException('Resend API key is missing.');
        }

        $html = view('emails.password-reset-otp', [
            'name' => $user->name,
            'otp' => $otp,
        ])->render();

        // 3. SEND DIRECTLY VIA RESEND API (Bypassing Laravel Mail completely)
        $response = Http::acceptJson()
            ->asJson()
            ->withToken($apiKey)
            ->connectTimeout(5)
            ->timeout(15)
            ->post('https://api.resend.com/emails', [
                'from' => sprintf('%s <%s>', $fromName, $fromAddress),
                'to' => [$user->email],
                'subject' => 'Your TCC Clinic password reset code',
                'html' => $html,
                'text' => sprintf(
                    'Hello %s, your TCC Clinic password reset code is %s. It expires in 15 minutes. Do not share this code.',
                    $user->name,
                    $otp
                ),
            ]);

        if (! $response->successful()) {
            $providerMessage = (string) ($response->json('message') ?? 'Resend rejected the email request.');
            throw new RuntimeException(sprintf(
                'Resend API returned HTTP %d: %s',
                $response->status(),
                $providerMessage
            ));
        }
    }
}