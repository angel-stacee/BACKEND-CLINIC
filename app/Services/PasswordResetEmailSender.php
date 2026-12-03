<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class PasswordResetEmailSender
{
    public function send(User $user, string $otp): void
    {
        $mailer = (string) config('mail.default', '');
        $apiKey = (string) config('services.resend.key', '');
        $fromAddress = (string) config('mail.from.address', '');
        $fromName = str_replace(["\r", "\n"], '', (string) config('mail.from.name', 'TCC Clinic'));

        $html = view('emails.password-reset-otp', [
            'name' => $user->name,
            'otp' => $otp,
            'user' => $user,
        ])->render();

        $useResend = in_array($mailer, ['resend', 'resend_api'], true)
            || (app()->environment('production') && $apiKey !== '');

        if (! $useResend) {
            Mail::html($html, function ($message) use ($user, $fromAddress, $fromName): void {
                $message
                    ->to($user->email, $user->name)
                    ->from($fromAddress, $fromName)
                    ->subject('Your TCC Clinic password reset code');
            });

            return;
        }

        if ($apiKey === '') {
            throw new RuntimeException(sprintf(
                'Resend API key is not configured for active mailer "%s". Set RESEND_API_KEY/RESEND_KEY, OR switch MAIL_MAILER=smtp.',
                $mailer
            ));
        }

        if ($fromAddress === '' || ! filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('A valid MAIL_FROM_ADDRESS is not configured.');
        }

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
                    "Hello %s,\n\nYour TCC Clinic password reset code is: %s\n\nThis code expires in 15 minutes.",
                    $user->name,
                    $otp
                ),
            ]);

        if ($response->failed()) {
            throw new RuntimeException(sprintf(
                'Resend API returned HTTP %d: %s',
                $response->status(),
                $response->body()
            ));
        }
    }
}
