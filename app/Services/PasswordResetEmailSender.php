<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PasswordResetEmailSender
{
    public function send(User $user, string $otp): void
    {
        $apiKey = config('services.resend.key');
        $fromAddress = env('MAIL_FROM_ADDRESS', 'onboarding@resend.dev');
        $fromName = env('MAIL_FROM_NAME', 'TCC Clinic');

        if (empty($apiKey) || !str_starts_with($apiKey, 're_')) {
            throw new RuntimeException('Resend API key is missing or invalid.');
        }

        // ✅ Dito natin idinagdag ang 'user' => $user para gumana ang button sa template
        $html = view('emails.password-reset-otp', [
            'name' => $user->name,
            'otp' => $otp,
            'user' => $user, 
        ])->render();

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