<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PasswordResetEmailSender
{
    public function send(User $user, string $otp): void
    {
        if (! in_array(config('mail.default'), ['resend', 'resend_api'], true)) {
            \Illuminate\Support\Facades\Mail::to($user->email, $user->name)
                ->send(new \App\Mail\PasswordResetOtp($user->name, $otp));

            return;
        }

        $apiKey = (string) config('services.resend.key', '');
        $fromAddress = (string) config('mail.from.address', '');
        $fromName = str_replace(["\r", "\n"], '', (string) config('mail.from.name', 'TCC Clinic'));

        if ($apiKey === '') {
            throw new RuntimeException('Resend API key is not configured.');
        }

        if (! filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('A valid Resend sender address is not configured.');
        }

        $html = view('emails.password-reset-otp', [
            'name' => $user->name,
            'otp' => $otp,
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
