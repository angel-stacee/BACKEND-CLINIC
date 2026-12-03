<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class GoogleAuthController extends Controller
{
    private const STATE_TTL_MINUTES = 10;
    private const EXCHANGE_TTL_MINUTES = 5;

    /**
     * Verify a Google Identity Services ID token and sign in an existing clinic user.
     */
    public function credential(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'credential' => ['required', 'string', 'max:8192'],
        ]);

        $clientId = (string) config('services.google.client_id');
        if ($clientId === '') {
            return response()->json(['message' => 'Google Sign-In is not configured.'], 503);
        }

        $tokenInfoResponse = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', [
            'id_token' => $validated['credential'],
        ]);

        if (! $tokenInfoResponse->successful()) {
            return response()->json(['message' => 'Google could not verify this sign-in. Please try again.'], 401);
        }

        $payload = $tokenInfoResponse->json();
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $emailVerified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $audience = (string) ($payload['aud'] ?? '');
        $issuer = (string) ($payload['iss'] ?? '');
        $expiresAt = (int) ($payload['exp'] ?? 0);

        if (
            $email === ''
            || ! $emailVerified
            || $audience !== $clientId
            || ! in_array($issuer, ['https://accounts.google.com', 'accounts.google.com'], true)
            || $expiresAt <= time()
        ) {
            return response()->json(['message' => 'Google account verification failed.'], 401);
        }

        $allowedEmails = array_values(array_filter(array_map(
            static fn ($item) => strtolower(trim((string) $item)),
            (array) config('services.google.allowed_emails', [])
        )));

        if ($allowedEmails !== [] && ! in_array($email, $allowedEmails, true)) {
            return response()->json(['message' => 'This Google account is not authorized for TCC Clinic.'], 403);
        }

        try {
            $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
            if (! $user) {
                return response()->json(['message' => 'This Google account is not authorized for TCC Clinic.'], 403);
            }

            return response()->json([
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                    'profile_picture' => $user->profile_picture,
                ],
                'token' => $user->createToken('auth_token')->plainTextToken,
            ]);
        } catch (QueryException $exception) {
            Log::error('Google credential sign-in database operation failed.', [
                'exception' => $exception,
                'request_id' => $request->headers->get('X-Request-ID'),
            ]);

            return response()->json([
                'message' => 'Authentication is temporarily unavailable. Please try again later.',
            ], 503);
        }
    }

    /**
     * Redirect the user to Google's OAuth 2.0 consent screen.
     */
    public function redirect(Request $request): RedirectResponse
    {
        $clientId = (string) config('services.google.client_id');
        $redirectUri = $this->googleRedirectUri($request);

        if ($clientId === '' || $redirectUri === '') {
            return $this->redirectWithError('Google Sign-In is not configured.', $this->frontendLoginUrl($request));
        }

        $frontendUrl = $this->frontendLoginUrl($request);
        $state = $this->encodeSignedPayload([
            'frontend_url' => $frontendUrl,
            'nonce' => Str::random(24),
            'exp' => now()->addMinutes(self::STATE_TTL_MINUTES)->timestamp,
        ]);
        try {
            Cache::put($this->stateCacheKey($state), [
                'frontend_url' => $frontendUrl,
            ], now()->addMinutes(self::STATE_TTL_MINUTES));
        } catch (\Throwable) {
            // Signed state token still verifies CSRF and expiry even if cache is unavailable.
        }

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
        $state = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');
        $stateData = null;
        if ($state !== '') {
            try {
                $stateData = Cache::pull($this->stateCacheKey($state));
            } catch (\Throwable) {
                $stateData = null;
            }
            if (! is_array($stateData)) {
                $decoded = $this->decodeSignedPayload($state);
                if (is_array($decoded) && isset($decoded['frontend_url'])) {
                    $stateData = ['frontend_url' => (string) $decoded['frontend_url']];
                }
            }
        }
        $frontendLoginUrl = is_array($stateData)
            ? (string) ($stateData['frontend_url'] ?? $this->frontendLoginUrl())
            : $this->frontendLoginUrl();

        if ($request->filled('error')) {
            return $this->redirectWithError('Google Sign-In was cancelled or failed.', $frontendLoginUrl);
        }

        if (! is_array($stateData)) {
            return $this->redirectWithError('Invalid or expired Google Sign-In state.', $frontendLoginUrl);
        }

        if ($code === '') {
            return $this->redirectWithError('Missing Google authorization code.', $frontendLoginUrl);
        }

        $clientId = (string) config('services.google.client_id');
        $clientSecret = (string) config('services.google.client_secret');
        $redirectUri = $this->googleRedirectUri($request);

        $tokenResponse = Http::asForm()->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code',
        ]);

        if (! $tokenResponse->successful()) {
            $googleError = strtolower((string) $tokenResponse->json('error', ''));
            Log::warning('Google authorization code exchange failed.', [
                'status' => $tokenResponse->status(),
                'google_error' => $googleError,
            ]);

            $message = match ($googleError) {
                'invalid_client' => 'Google Sign-In credentials are invalid. Update GOOGLE_CLIENT_SECRET in Railway for the configured client ID.',
                'invalid_grant' => 'Google could not exchange this sign-in code. Restart sign-in and verify the authorized callback URL.',
                default => 'Google could not verify the authorization code. Check the backend logs and OAuth client settings.',
            };

            return $this->redirectWithError($message, $frontendLoginUrl);
        }

        $idToken = (string) $tokenResponse->json('id_token', '');
        if ($idToken === '') {
            return $this->redirectWithError('Google did not return an ID token.', $frontendLoginUrl);
        }

        $tokenInfoResponse = Http::get('https://oauth2.googleapis.com/tokeninfo', [
            'id_token' => $idToken,
        ]);

        if (! $tokenInfoResponse->successful()) {
            return $this->redirectWithError('Invalid Google ID token.', $frontendLoginUrl);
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
            return $this->redirectWithError('Google account verification failed.', $frontendLoginUrl);
        }

        $allowedEmails = array_values(array_filter(array_map(
            static fn ($item) => strtolower(trim((string) $item)),
            (array) config('services.google.allowed_emails', [])
        )));

        if ($allowedEmails !== [] && ! in_array($email, $allowedEmails, true)) {
            return $this->redirectWithError('This Google account is not authorized for TCC Clinic.', $frontendLoginUrl);
        }

        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user) {
            return $this->redirectWithError('This Google account is not authorized for TCC Clinic.', $frontendLoginUrl);
        }

        $exchangeCode = $this->encodeSignedPayload([
            'user_id' => $user->id,
            'nonce' => Str::random(24),
            'exp' => now()->addMinutes(self::EXCHANGE_TTL_MINUTES)->timestamp,
        ]);
        try {
            Cache::put($this->exchangeCacheKey($exchangeCode), $user->id, now()->addMinutes(self::EXCHANGE_TTL_MINUTES));
        } catch (\Throwable) {
            // Signed exchange token still verifies user_id and expiry even if cache is unavailable.
        }

        return redirect()->away($frontendLoginUrl . '#google_auth=' . rawurlencode($exchangeCode));
    }

    /**
     * Exchange a one-time Google auth code for a Sanctum API token.
     */
    public function exchange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $replayKey = 'google_oauth_used:' . hash('sha256', $validated['code']);
        $userId = null;
        try {
            $userId = Cache::pull($this->exchangeCacheKey($validated['code']));
        } catch (\Throwable) {
            $userId = null;
        }

        if ($userId) {
            try {
                Cache::put($replayKey, true, now()->addMinutes(self::EXCHANGE_TTL_MINUTES));
            } catch (\Throwable) {
                // Best-effort replay tracking.
            }
        } else {
            $decoded = $this->decodeSignedPayload($validated['code']);
            if (is_array($decoded) && ! empty($decoded['user_id'])) {
                try {
                    if (! Cache::add($replayKey, true, now()->addMinutes(self::EXCHANGE_TTL_MINUTES))) {
                        $decoded = null;
                    }
                } catch (\Throwable) {
                    // Proceed with short-lived signed payload if cache is unavailable.
                }
                if (is_array($decoded)) {
                    $userId = (int) $decoded['user_id'];
                }
            }
        }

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

    private function frontendLoginUrl(?Request $request = null): string
    {
        $configuredUrl = rtrim((string) config('services.frontend.url', 'http://localhost:5173'), '/');
        $origin = $request?->query('frontend_url') ?: $request?->headers->get('origin');

        if (is_string($origin) && $this->isAllowedFrontendOrigin($origin)) {
            return rtrim($origin, '/') . '/login';
        }

        return $configuredUrl . '/login';
    }

    private function isAllowedFrontendOrigin(string $origin): bool
    {
        $parts = parse_url($origin);
        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
            return false;
        }

        if (! empty($parts['user']) || ! empty($parts['pass']) || ! empty($parts['query']) || ! empty($parts['fragment'])) {
            return false;
        }

        $path = $parts['path'] ?? '';
        if ($path !== '' && $path !== '/') {
            return false;
        }

        $candidate = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);
        if (isset($parts['port'])) {
            $candidate .= ':' . $parts['port'];
        }

        $allowedOrigins = array_merge(
            (array) config('cors.allowed_origins', []),
            [(string) config('services.frontend.url', '')]
        );

        foreach ($allowedOrigins as $allowedOrigin) {
            if (rtrim(strtolower((string) $allowedOrigin), '/') === $candidate) {
                return true;
            }
        }

        foreach ((array) config('cors.allowed_origins_patterns', []) as $pattern) {
            if (@preg_match($pattern, $candidate) === 1) {
                return true;
            }
        }

        return false;
    }

    private function googleRedirectUri(?Request $request = null): string
    {
        $redirectUri = (string) config('services.google.redirect');
        $redirectHost = strtolower((string) parse_url($redirectUri, PHP_URL_HOST));
        $scheme = (string) parse_url($redirectUri, PHP_URL_SCHEME);

        // Always keep redirect and callback on the same backend host so state/cache/APP_KEY match.
        if ($request) {
            $requestHost = strtolower($request->getHost());
            if ($requestHost !== '' && ! in_array($requestHost, ['localhost', '127.0.0.1'], true)) {
                return 'https://' . $requestHost . '/api/auth/google/callback';
            }
        }

        // The configured Railway frontend host is not the Laravel callback host.
        // If OAuth is pointed at a configured frontend origin, use the backend URL.
        if ($redirectHost !== '' && ! in_array($redirectHost, ['localhost', '127.0.0.1'], true)) {
            if ($this->isAllowedFrontendOrigin($scheme . '://' . $redirectHost)) {
                $backendUrl = rtrim((string) config('services.google.backend_url'), '/');
                return $backendUrl . '/api/auth/google/callback';
            }
        }

        return $redirectUri;
    }

    private function redirectWithError(string $message, ?string $frontendLoginUrl = null): RedirectResponse
    {
        return redirect()->away(($frontendLoginUrl ?? $this->frontendLoginUrl()) . '#google_error=' . rawurlencode($message));
    }

    private function stateCacheKey(string $state): string
    {
        return 'google_oauth_state:' . hash('sha256', $state);
    }

    private function exchangeCacheKey(string $code): string
    {
        return 'google_oauth_exchange:' . hash('sha256', $code);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encodeSignedPayload(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $encoded = rtrim(strtr(base64_encode((string) $json), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $encoded, (string) config('app.key'));

        return $encoded . '.' . $sig;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeSignedPayload(string $token): ?array
    {
        $parts = explode('.', $token, 2);
        if (count($parts) !== 2) {
            return null;
        }

        [$encoded, $sig] = $parts;
        $expected = hash_hmac('sha256', $encoded, (string) config('app.key'));
        if (! hash_equals($expected, $sig)) {
            return null;
        }

        $json = base64_decode(strtr($encoded, '-_', '+/'), true);
        if ($json === false) {
            return null;
        }

        $data = json_decode($json, true);
        if (! is_array($data) || (int) ($data['exp'] ?? 0) <= time()) {
            return null;
        }

        return $data;
    }
}
