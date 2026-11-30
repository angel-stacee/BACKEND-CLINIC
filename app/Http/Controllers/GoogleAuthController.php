<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoogleAuthController extends Controller
{
    private const STATE_TTL_SECONDS = 600;
    private const EXCHANGE_TTL_SECONDS = 60;

    public function redirect(): RedirectResponse
    {
        $clientId = (string) config('services.google.client_id');
        $redirectUri = (string) config('services.google.redirect');

        if ($clientId === '' || $redirectUri === '') {
            return $this->redirectToFrontendError('Google sign-in is not configured.');
        }

        $state = Str::random(64);
        Cache::put($this->stateCacheKey($state), true, now()->addSeconds(self::STATE_TTL_SECONDS));

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986));
    }

    public function callback(Request $request): RedirectResponse
    {
        if ($request->filled('error')) {
            return $this->redirectToFrontendError('Google sign-in was cancelled or denied.');
        }

        $validated = $request->validate([
            'code' => ['required', 'string'],
            'state' => ['required', 'string', 'size:64'],
        ]);

        if (! Cache::pull($this->stateCacheKey($validated['state']))) {
            return $this->redirectToFrontendError('Google sign-in session expired. Please try again.');
        }

        $clientId = (string) config('services.google.client_id');
        $clientSecret = (string) config('services.google.client_secret');
        $redirectUri = (string) config('services.google.redirect');
        if ($clientId === '' || $clientSecret === '' || $redirectUri === '') {
            return $this->redirectToFrontendError('Google sign-in is not configured.');
        }

        try {
            $tokenResponse = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'code' => $validated['code'],
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'redirect_uri' => $redirectUri,
                'grant_type' => 'authorization_code',
            ]);

            if (! $tokenResponse->successful() || ! is_string($tokenResponse->json('id_token'))) {
                return $this->redirectToFrontendError('Google could not verify this sign-in.');
            }

            // Google validates the token signature at this endpoint. We still validate its audience,
            // issuer, verified-email flag, and user record below before granting a local token.
            $identityResponse = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', [
                'id_token' => $tokenResponse->json('id_token'),
            ]);
            $identity = $identityResponse->json();
        } catch (\Throwable) {
            return $this->redirectToFrontendError('Google sign-in is temporarily unavailable.');
        }

        $email = Str::lower(trim((string) ($identity['email'] ?? '')));
        $emailVerified = filter_var($identity['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $issuer = (string) ($identity['iss'] ?? '');
        $validIssuer = in_array($issuer, ['accounts.google.com', 'https://accounts.google.com'], true);

        if (! $identityResponse->successful() || ! $emailVerified || ! $validIssuer || ! hash_equals($clientId, (string) ($identity['aud'] ?? ''))) {
            return $this->redirectToFrontendError('Google could not verify this account.');
        }

        $allowedEmails = array_map(static fn (string $value) => Str::lower($value), config('services.google.allowed_emails', []));
        if (! in_array($email, $allowedEmails, true)) {
            return $this->redirectToFrontendError('This Google account is not authorized for TCC Clinic.');
        }

        // Never create users or derive a role from Google. Access is tied to an existing local account.
        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            return $this->redirectToFrontendError('This Google account is not authorized for TCC Clinic.');
        }

        $exchangeCode = Str::random(80);
        Cache::put($this->exchangeCacheKey($exchangeCode), $user->id, now()->addSeconds(self::EXCHANGE_TTL_SECONDS));
        AuditLogService::record('auth.google_login', "User {$user->email} completed Google sign-in", 'user', $user->id, [], $user, $request);

        // A URL fragment is intentionally used so that the one-time code is not sent in HTTP referrers.
        return redirect()->away($this->frontendLoginUrl() . '#google_auth=' . rawurlencode($exchangeCode));
    }

    public function exchange(Request $request)
    {
        $validated = $request->validate(['code' => ['required', 'string', 'size:80']]);
        $userId = Cache::pull($this->exchangeCacheKey($validated['code']));
        $user = $userId ? User::find($userId) : null;

        if (! $user) {
            return response()->json(['message' => 'Google sign-in has expired. Please try again.'], 401);
        }

        return response()->json([
            'message' => 'Google sign-in successful.',
            'token' => $user->createToken('clinic-system-google-token')->plainTextToken,
            'user' => $user->only(['id', 'name', 'email', 'role', 'profile_picture']),
        ]);
    }

    private function frontendLoginUrl(): string
    {
        return rtrim((string) config('services.frontend.url', 'http://localhost:5173'), '/') . '/login';
    }

    private function redirectToFrontendError(string $message): RedirectResponse
    {
        return redirect()->away($this->frontendLoginUrl() . '#google_error=' . rawurlencode($message));
    }

    private function stateCacheKey(string $state): string
    {
        return 'google_oauth_state:' . hash('sha256', $state);
    }

    private function exchangeCacheKey(string $code): string
    {
        return 'google_oauth_exchange:' . hash('sha256', $code);
    }
}
