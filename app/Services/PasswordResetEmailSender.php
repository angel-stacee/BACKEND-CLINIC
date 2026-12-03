<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class PasswordResetEmailSender
{
    public function send(User $user, string $otp): void
    {
        try {
            // Gumamit ng Laravel Mailer (ito ang gagamit ng Hostinger SMTP mo)
            Mail::send([], [], function ($message) use ($user, $otp) {
                $message->to($user->email)
                    ->subject('Your TCC Clinic password reset code')
                    ->from(config('mail.from.address'), config('mail.from.name'))
                    ->html(view('emails.password-reset-otp', [
                        'name' => $user->name,
                        'otp' => $otp,
                    ])->render());
            });
        } catch (\Exception $e) {
            // I-log ang error para makita natin sa Railway logs kung may problema
            \Log::error('Failed to send password reset email: ' . $e->getMessage());
            throw new RuntimeException('Unable to send email at this time.');
        }
    }
}