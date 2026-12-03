<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogService;
use App\Services\PasswordResetEmailSender;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'nullable|string|max:255',
            'login' => 'nullable|string|max:255',
            'password' => 'required|string',
        ]);

        $validator->after(function ($validator) use ($request): void {
            if (! $request->filled('email') && ! $request->filled('login')) {
                $validator->errors()->add('email', 'Email or user identifier is required.');
            }
        });

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Invalid login request.',
                'errors' => $validator->errors(),
            ], 400);
        }

        $rawLogin = (string) ($request->input('email') ?: $request->input('login', ''));
        $loginInput = Str::lower(trim(str_replace(',', '.', $rawLogin)));
        $inputPassword = (string) $request->input('password', '');

        try {
            $throttleKey = 'login_attempt:'.Str::transliterate($loginInput.'|'.$request->ip());

            // Check if user has exceeded 5 failed attempts
            if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
                $seconds = RateLimiter::availableIn($throttleKey);

                return response()->json([
                    'message' => "Too many failed login attempts (5/5). Account temporarily locked. Please try again in {$seconds} seconds or reset your password.",
                    'locked' => true,
                    'retry_after' => $seconds,
                    'remaining_attempts' => 0,
                ], 429);
            }

            $user = User::query()
                ->select(['id', 'name', 'email', 'role', 'profile_picture', 'password'])
                ->where('email', $loginInput)
                ->when(ctype_digit($loginInput), fn ($q) => $q->orWhere('id', (int) $loginInput))
                ->first();

            $isValidPassword = $user && Hash::check($inputPassword, $user->password);

            if (! $user || ! $isValidPassword) {
                // Register failed attempt (locked for 60 seconds upon reaching 5 attempts)
                RateLimiter::hit($throttleKey, 60);
                $remaining = RateLimiter::remaining($throttleKey, 5);

                if ($remaining <= 0) {
                    $seconds = RateLimiter::availableIn($throttleKey);

                    return response()->json([
                        'message' => "Too many failed login attempts (5/5). Account temporarily locked for {$seconds} seconds. Please use Forgot Password to reset your password.",
                        'locked' => true,
                        'retry_after' => $seconds,
                        'remaining_attempts' => 0,
                    ], 429);
                }

                return response()->json([
                    'message' => "Invalid email or password. You have {$remaining} attempt(s) remaining.",
                    'remaining_attempts' => $remaining,
                ], 401);
            }

            // On successful credentials, clear the rate limiter
            RateLimiter::clear($throttleKey);

            AuditLogService::record(
                'auth.login',
                "User {$user->email} logged in",
                'user',
                $user->id,
                [],
                $user,
                $request
            );

            $token = $user->createToken(
                'clinic-system-token'
            )->plainTextToken;

            return response()->json([
                'message' => 'Login successful.',
                'token' => $token,
                'user' => $this->userPayload($user),
            ]);
        } catch (QueryException $exception) {
            Log::error('Login endpoint database operation failed.', [
                'sql_state' => $exception->errorInfo[0] ?? null,
                'driver_code' => $exception->errorInfo[1] ?? null,
                'database_error' => $exception->errorInfo[2] ?? $exception->getMessage(),
                'request_id' => $request->headers->get('X-Request-ID'),
            ]);

            return response()->json([
                'message' => 'Authentication is temporarily unavailable. Please try again later.',
            ], 503);
        }
    }

    public function logout(Request $request)
    {
        try {
            $user = $request->user();
            if ($user) {
                AuditLogService::record(
                    'auth.logout',
                    "User {$user->email} logged out",
                    'user',
                    $user->id,
                    [],
                    $user,
                    $request
                );
            }
            $user?->currentAccessToken()?->delete();
        } catch (\Throwable $e) {
            // Ignore token deletion error on logout
        }

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    public function me(Request $request)
    {
        return response()->json([
            'user' => $this->userPayload($request->user()),
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        if ($request->has('email')) {
            $request->merge([
                'email' => Str::lower(trim((string) $request->input('email'))),
            ]);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'avatar' => 'nullable|file|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        if (isset($validated['name'])) {
            $user->name = $validated['name'];
        }

        // Account email is permanent and cannot be changed via profile update

        if ($request->hasFile('avatar')) {
            $file = $request->file('avatar');
            $extension = strtolower($file->getClientOriginalExtension());
            $fileName = 'avatar_'.$user->id.'_'.time().'.'.$extension;
            $destination = public_path('storage/avatars');

            if ($user->profile_picture && ! str_starts_with($user->profile_picture, 'data:')) {
                $oldFile = public_path($user->profile_picture);
                if (file_exists($oldFile)) {
                    @unlink($oldFile);
                }
            }

            try {
                if (! is_dir($destination)) {
                    @mkdir($destination, 0755, true);
                }
                $file->move($destination, $fileName);
            } catch (\Throwable $e) {
                // Ignore filesystem failure if disk is restricted
            }

            $localPath = '/storage/avatars/'.$fileName;
            $savedFilePath = $destination.'/'.$fileName;
            $dataUrl = null;

            if (file_exists($savedFilePath) && filesize($savedFilePath) <= 3 * 1024 * 1024) {
                $mime = mime_content_type($savedFilePath) ?: ('image/'.$extension);
                $dataUrl = 'data:'.$mime.';base64,'.base64_encode(file_get_contents($savedFilePath));
            }

            if ($dataUrl) {
                try {
                    $user->profile_picture = $dataUrl;
                    $user->save();
                } catch (\Throwable $e) {
                    $user->profile_picture = $localPath;
                    $user->save();
                }
            } else {
                $user->profile_picture = $localPath;
                $user->save();
            }
        } else {
            $user->save();
        }

        return response()->json([
            'message' => 'Profile updated successfully.',
            'user' => $this->userPayload($user),
        ]);
    }

    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return response()->json([
            'message' => 'Password changed successfully.',
        ]);
    }

    public function sendResetOtp(Request $request, PasswordResetEmailSender $emailSender)
    {
        $rawEmail = (string) $request->input('email', '');
        $cleanEmail = Str::lower(trim(str_replace(',', '.', $rawEmail)));
        $rawPhone = (string) $request->input('phone', '');
        $cleanPhone = preg_replace('/[\s\-()]+/', '', trim($rawPhone)) ?? '';

        $request->merge([
            'email' => $cleanEmail,
            'phone' => $cleanPhone === '' ? null : $cleanPhone,
        ]);

        $request->validate([
            'email' => 'required|email',
            'phone' => ['nullable', 'string', 'regex:/^(09\d{9}|\+?639\d{9})$/'],
        ], [
            'phone.regex' => 'Please enter a valid Philippine mobile number (e.g. 09171234567).',
        ]);

        $email = $cleanEmail;

        $user = User::where('email', $email)->first();

        if (! $user) {
            return response()->json([
                'message' => 'If an account exists for this address, a verification code will be sent shortly.',
            ]);
        }

        // Throttle check: allow resend after 10s cooldown
        $cooldown = 10;
        $existing = DB::table('password_reset_tokens')->where('email', $email)->first();
        if ($existing && $existing->created_at) {
            $elapsed = (int) Carbon::parse($existing->created_at, 'UTC')->diffInSeconds(now('UTC'));
            if ($elapsed < $cooldown) {
                $secondsRemaining = $cooldown - $elapsed;

                return response()->json([
                    'message' => "An OTP code was already sent recently. Please wait {$secondsRemaining} seconds before requesting a new code.",
                ], 429);
            }
        }

        // Generate 6-digit numeric OTP token
        $otp = $this->generateOtp();

        // Store hashed token and timestamp in password_reset_tokens
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            [
                'token' => Hash::make($otp),
                'created_at' => now(),
            ]
        );

        $emailSent = false;
        $smsSent = false;
        $emailException = null;

        try {
            $emailSender->send($user, $otp);
            $emailSent = true;
        } catch (\Throwable $e) {
            $emailException = $e;
            Log::error('Password reset email delivery failed.', [
                'user_id' => $user->id,
                'mailer'  => config('mail.default'),
                'class'   => get_class($e),
                'message' => $e->getMessage(),
            ]);
        }

        $smsPhone = trim((string) ($request->input('phone') ?? $user->phone ?? ''));
        if ($smsPhone !== '') {
            $smsSent = app(\App\Services\SmsOtpSender::class)->send($smsPhone, $otp);
        }

        if (! $emailSent && ! $smsSent) {
            DB::table('password_reset_tokens')->where('email', $email)->delete();

            return response()->json([
                'message' => 'Unable to send verification email right now. Please contact the clinic administrator or try again later.',
            ], 503);
        }

        $message = $emailSent && $smsSent
            ? 'A 6-digit verification code has been sent to your email and mobile number.'
            : ($smsSent
                ? 'A 6-digit verification code has been sent via SMS to your mobile number.'
                : 'If an account exists for this address, a verification code will be sent shortly.');

        return response()->json([
            'message' => $message,
        ]);
    }

    private function generateOtp(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    public function verifyResetOtp(Request $request)
    {
        $rawEmail = (string) $request->input('email', '');
        $cleanEmail = Str::lower(trim(str_replace(',', '.', $rawEmail)));

        $request->merge([
            'email' => $cleanEmail,
            'otp' => trim((string) $request->input('otp')),
        ]);

        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|string|size:6',
        ]);

        $email = $cleanEmail;
        $otp = $request->input('otp');

        $otpThrottleKey = 'otp_verify:'.Str::transliterate($email.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($otpThrottleKey, 5)) {
            $seconds = RateLimiter::availableIn($otpThrottleKey);

            return response()->json([
                'message' => "Too many invalid OTP attempts. Please try again in {$seconds} seconds or request a new code.",
            ], 429);
        }

        $record = DB::table('password_reset_tokens')->where('email', $email)->first();

        $isValidOtp = false;
        if ($record && ! Carbon::parse($record->created_at)->addMinutes(15)->isPast()) {
            if (Hash::check($otp, $record->token)) {
                $isValidOtp = true;
            }
        }

        if (! $isValidOtp) {
            RateLimiter::hit($otpThrottleKey, 900);

            return response()->json([
                'message' => 'Invalid or expired OTP code. Please enter the 6-digit verification code sent to your email.',
            ], 400);
        }

        return response()->json([
            'message' => 'OTP verified successfully.',
            'valid' => true,
        ]);
    }

    public function resetPasswordWithOtp(Request $request)
    {
        $rawEmail = (string) $request->input('email', '');
        $cleanEmail = Str::lower(trim(str_replace(',', '.', $rawEmail)));

        $request->merge([
            'email' => $cleanEmail,
            'otp' => trim((string) $request->input('otp')),
        ]);

        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|string|size:6',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $email = $cleanEmail;
        $otp = $request->input('otp');

        $user = User::where('email', $email)->first();

        $otpThrottleKey = 'otp_verify:'.Str::transliterate($email.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($otpThrottleKey, 5)) {
            $seconds = RateLimiter::availableIn($otpThrottleKey);

            return response()->json([
                'message' => "Too many invalid OTP attempts. Please try again in {$seconds} seconds or request a new code.",
            ], 429);
        }

        $didReset = DB::transaction(function () use ($email, $otp, $request, $user): bool {
            $record = DB::table('password_reset_tokens')
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            $isValidOtp = $record
                && ! Carbon::parse($record->created_at)->addMinutes(15)->isPast()
                && Hash::check($otp, $record->token);

            if (! $user || ! $isValidOtp) {
                return false;
            }

            $user->update([
                'password' => Hash::make($request->input('password')),
            ]);

            // Consume the OTP in the same transaction so it cannot reset twice.
            DB::table('password_reset_tokens')->where('email', $email)->delete();

            // Revoke active Sanctum tokens after a password reset.
            $user->tokens()->delete();

            return true;
        });

        if (! $didReset) {
            RateLimiter::hit($otpThrottleKey, 900);

            return response()->json([
                'message' => 'Invalid or expired OTP code. Please enter the 6-digit verification code sent to your email.',
            ], 400);
        }

        RateLimiter::clear($otpThrottleKey);

        return response()->json([
            'message' => 'Password has been reset successfully. You can now log in with your new password.',
        ]);
    }

    private function userPayload(User $user): array
    {
        return $user->only([
            'id',
            'name',
            'email',
            'role',
            'profile_picture',
        ]);
    }
}
