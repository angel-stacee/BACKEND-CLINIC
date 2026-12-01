<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GoogleAuthController extends Controller
{
    private const STATE_TTL_MINUTES = 10;
    private const EXCHANGE_TTL_MINUTES = 5;

    /**
     * Redirect the user to Google's OAuth 2.0 consent screen.
     */
    public function redirect(): RedirectResponse
    {
        $clientId = (string) config('services.google.client_id');
        $redirectUri = (string) config('services.google.redirect');

        if ($clientId === '' || $redirectUri === '') {
            return $this->redirectWithError('Google Sign-In is not configured.');
        }

        $state = Str::random(40);
        Cache::put($this->stateCacheKey($state), true, now()->addMinutes(self::STATE_TTL_MINUTES));

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ]);

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?' . $query);
    }

    /**
     * Handle Google's OAuth 2.0 callback, verify the ID token, and issue a one-time exchange code.
     */
    public function callback(Request $request): RedirectResponse
    {
        if ($request->filled('error')) {
            return $this->redirectWithError('Google Sign-In was cancelled or failed.');
        }

        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        if ($state === '' || ! Cache::pull($this->stateCacheKey($state))) {
            return $this->redirectWithError('Invalid or expired Google Sign-In state.');
        }

        if ($code === '') {
            return $this->redirectWithError('Missing Google authorization code.');
        }

        $clientId = (string) config('services.google.client_id');
        $clientSecret = (string) config('services.google.client_secret');
        $redirectUri = (string) config('services.google.redirect');

        $tokenResponse = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code',
        ]);

        if (! $tokenResponse->successful()) {
            return $this->redirectWithError('Failed to verify Google authorization code.');
        }

        $idToken = (string) $tokenResponse->json('id_token', '');
        if ($idToken === '') {
            return $this->redirectWithError('Google did not return an ID token.');
        }

        $tokenInfoResponse = Http::get('https://oauth2.googleapis.com/tokeninfo', [
            'id_token' => $idToken,
        ]);

        if (! $tokenInfoResponse->successful()) {
            return $this->redirectWithError('Invalid Google ID token.');
        }

        $payload = $tokenInfoResponse->json();
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $emailVerified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $aud = (string) ($payload['aud'] ?? '');
        $iss = (string) ($payload['iss'] ?? '');
        $exp = (int) ($payload['exp'] ?? 0);

        $validIssuers = ['https://accounts.google.com', 'accounts.google.com'];

        if (
            $email === ''
            || ! $emailVerified
            || $aud !== $clientId
            || ! in_array($iss, $validIssuers, true)
            || $exp <= time()
        ) {
            return $this->redirectWithError('Google account verification failed.');
        }

        $allowedEmails = array_values(array_filter(array_map(
            static fn ($item) => strtolower(trim((string) $item)),
            (array) config('services.google.allowed_emails', [])
        )));

        if ($allowedEmails !== [] && ! in_array($email, $allowedEmails, true)) {
            return $this->redirectWithError('This Google account is not authorized for TCC Clinic.');
        }

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user) {
            return $this->redirectWithError('This Google account is not authorized for TCC Clinic.');
        }

        $exchangeCode = Str::random(48);
        Cache::put($this->exchangeCacheKey($exchangeCode), $user->id, now()->addMinutes(self::EXCHANGE_TTL_MINUTES));

        return redirect()->away($this->frontendLoginUrl() . '#google_auth=' . rawurlencode($exchangeCode));
    }

    /**
     * Exchange a one-time Google auth code for a Sanctum API token.
     */
    public function exchange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $userId = Cache::pull($this->exchangeCacheKey($validated['code']));

        if (! $userId) {
            return response()->json([
                'message' => 'Invalid or expired Google login code.',
            ], 401);
        }

        $user = User::find($userId);

        if (! $user) {
            return response()->json([
                'message' => 'User account not found.',
            ], 401);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'profile_picture' => $user->profile_picture,
            ],
            'token' => $token,
        ]);
    }

    private function frontendLoginUrl(): string
    {
        $frontendUrl = rtrim((string) config('services.frontend.url', 'http://localhost:5173'), '/');

        return $frontendUrl . '/login';
    }

    private function redirectWithError(string $message): RedirectResponse
    {
        return redirect()->away($this->frontendLoginUrl() . '#google_error=' . rawurlencode($message));
    }

    private function stateCacheKey(string $state): string
    {
        return 'google_oauth_state:' . $state;
    }

    private function exchangeCacheKey(string $code): string
    {
        return 'google_oauth_exchange:' . $code;
    }
}
