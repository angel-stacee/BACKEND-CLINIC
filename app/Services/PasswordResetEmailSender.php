<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PasswordResetEmailSender
{
    public function send(User $user, string $otp): void
    {
        $mailer = (string) config('mail.default', '');

        $fromAddress = trim((string) config('mail.from.address', ''));
        if (! filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            $fromAddress = trim((string) config('mail.mailers.smtp.username', ''));
        }

        if (! filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('A valid MAIL_FROM_ADDRESS or SMTP MAIL_USERNAME is required.');
        }

        if (! in_array($mailer, ['resend', 'resend_api'], true)) {
            \Illuminate\Support\Facades\Mail::to($user->email, $user->name)
                ->send(new \App\Mail\PasswordResetOtp($user->name, $otp));

            return;
        }

        $apiKey = (string) config('services.resend.key', '');
        $fromName = str_replace(["\r", "\n"], '', (string) config('mail.from.name', 'TCC Clinic'));

        if ($apiKey === '') {
            throw new RuntimeException(sprintf(
                'Resend API key is not configured for active mailer "%s". Set RESEND_KEY/RESEND_API_KEY, OR switch MAIL_MAILER=smtp.',
                $mailer
            ));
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
